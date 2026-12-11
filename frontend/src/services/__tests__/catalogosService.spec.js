import "fake-indexeddb/auto";
import { beforeEach, describe, expect, it, vi } from "vitest";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/services/httpClient", () => ({ httpClient: { get } }));

import { purgarTodoLocal } from "@/offline/cacheDb";
import { consultarCatalogo } from "@/services/catalogosService";

const pagina = { data: [{ id: "1", codigo: "F01", nombre: "Ingeniería" }], meta: { pagina: 1, por_pagina: 25, ultima_pagina: 1, total: 1 } };
const sinRed = () => Object.assign(new Error("Network Error"), { response: undefined });
const conEstado = (status, data = {}) => Object.assign(new Error(`status ${status}`), { response: { status, data } });
const esperarGuardado = () => new Promise((r) => setTimeout(r, 20)); // el guardado offline no se espera

describe("consultarCatalogo", () => {
    beforeEach(async () => {
        get.mockReset();
        await purgarTodoLocal();
    });

    it("con red devuelve la página y pide la ruta y los parámetros correctos", async () => {
        get.mockResolvedValue({ data: pagina });
        const r = await consultarCatalogo("facultades", { pagina: 2, porPagina: 10 });

        expect(get).toHaveBeenCalledWith("/catalogos/facultades", { params: { pagina: 2, por_pagina: 10 } });
        expect(r).toMatchObject({ data: pagina.data, meta: pagina.meta, sinConexion: false, guardadoEn: null });
    });

    it("sin red devuelve la última copia guardada, avisando la fecha", async () => {
        get.mockResolvedValueOnce({ data: pagina });
        await consultarCatalogo("facultades");
        await esperarGuardado();

        get.mockRejectedValueOnce(sinRed());
        const r = await consultarCatalogo("facultades");

        expect(r.sinConexion).toBe(true);
        expect(r.data).toEqual(pagina.data);
        expect(r.meta).toEqual(pagina.meta);
        expect(r.guardadoEn).toBeInstanceOf(Date);
    });

    it("sin red y sin copia propaga el error", async () => {
        get.mockRejectedValue(sinRed());
        await expect(consultarCatalogo("carreras")).rejects.toThrow("Network Error");
    });

    it("la copia es por catálogo y por página: no mezcla datos", async () => {
        get.mockResolvedValueOnce({ data: pagina });
        await consultarCatalogo("facultades", { pagina: 1 });
        await esperarGuardado();

        get.mockRejectedValue(sinRed());
        await expect(consultarCatalogo("escuelas", { pagina: 1 })).rejects.toThrow();
        await expect(consultarCatalogo("facultades", { pagina: 2 })).rejects.toThrow();
    });

    it("un 503, un 403 o un 401 no se esconden detrás de datos viejos", async () => {
        get.mockResolvedValueOnce({ data: pagina });
        await consultarCatalogo("facultades");
        await esperarGuardado();

        for (const status of [401, 403, 503]) {
            get.mockRejectedValueOnce(conEstado(status));
            await expect(consultarCatalogo("facultades")).rejects.toMatchObject({ response: { status } });
        }
    });

    it("al cerrar sesión se purga la copia: ya no hay nada que mostrar sin red", async () => {
        get.mockResolvedValueOnce({ data: pagina });
        await consultarCatalogo("facultades");
        await esperarGuardado();

        await purgarTodoLocal();

        get.mockRejectedValueOnce(sinRed());
        await expect(consultarCatalogo("facultades")).rejects.toThrow();
    });

    it("rechaza un catálogo que no existe", async () => {
        await expect(consultarCatalogo("nada")).rejects.toThrow(/desconocido/);
        expect(get).not.toHaveBeenCalled();
    });
});
