// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";

const listarSesiones = vi.hoisted(() => vi.fn());
const cerrarTodasLasSesiones = vi.hoisted(() => vi.fn());
const consultarCatalogo = vi.hoisted(() => vi.fn());
const replace = vi.hoisted(() => vi.fn());

vi.mock("vue-router", async (importOriginal) => ({ ...(await importOriginal()), useRouter: () => ({ replace }) }));
vi.mock("@/services/authService", () => ({ listarSesiones, cerrarTodasLasSesiones }));
vi.mock("@/services/catalogosService", async (importOriginal) => ({ ...(await importOriginal()), consultarCatalogo }));

import CatalogosView from "@/views/app/CatalogosView.vue";
import SesionesView from "@/views/app/SesionesView.vue";
import { useToastStore } from "@/stores/toastStore";

const conRespuesta = (status, data) => Object.assign(new Error(`status ${status}`), { response: { status, data } });
const montar = (vista) => mount(vista, { global: { stubs: { RouterLink: true } } });

describe("SesionesView", () => {
    const sesiones = [
        { id: "a", iniciada_en: "2026-12-10T10:00:00Z", ultimo_uso_en: "2026-12-10T12:00:00Z", ip: "10.0.0.5", dispositivo: "Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0", actual: true },
        { id: "b", iniciada_en: "2026-12-09T08:00:00Z", ultimo_uso_en: "2026-12-09T09:00:00Z", ip: null, dispositivo: "curl/8.5.0", actual: false },
    ];

    beforeEach(() => {
        setActivePinia(createPinia());
        listarSesiones.mockReset().mockResolvedValue(sesiones);
        cerrarTodasLasSesiones.mockReset().mockResolvedValue();
        replace.mockReset();
    });

    it("lista las sesiones con el dispositivo legible y marca la de este navegador", async () => {
        const w = montar(SesionesView);
        await flushPromises();

        const items = w.findAll("ul.sesiones li");
        expect(items).toHaveLength(2);
        expect(items[0].text()).toContain("Firefox en Linux");
        expect(items[0].text()).toContain("Esta sesión");
        expect(items[0].text()).toContain("10.0.0.5");
        expect(items[1].text()).toContain("curl/8.5.0");
        expect(items[1].text()).not.toContain("Esta sesión");
        expect(items[1].text()).toContain("—"); // sin IP
    });

    it("cerrar todas pide confirmación antes de hacer nada", async () => {
        const w = montar(SesionesView);
        await flushPromises();

        await w.findAll("button").find((b) => b.text() === "Cerrar todas las sesiones").trigger("click");
        expect(w.find("[role=alertdialog]").exists()).toBe(true);
        expect(cerrarTodasLasSesiones).not.toHaveBeenCalled();

        await w.findAll("button").find((b) => b.text() === "Cancelar").trigger("click");
        expect(w.find("[role=alertdialog]").exists()).toBe(false);
        expect(cerrarTodasLasSesiones).not.toHaveBeenCalled();
    });

    it("al confirmar cierra todas, avisa y manda al login", async () => {
        const w = montar(SesionesView);
        await flushPromises();
        await w.findAll("button").find((b) => b.text() === "Cerrar todas las sesiones").trigger("click");
        await w.findAll("button").find((b) => b.text() === "Sí, cerrar todas").trigger("click");
        await flushPromises();

        expect(cerrarTodasLasSesiones).toHaveBeenCalledTimes(1);
        expect(replace).toHaveBeenCalledWith("/login");
        expect(useToastStore().items[0].mensaje).toMatch(/Cerraste todas/);
    });

    it("si falla el cierre muestra el error y no navega", async () => {
        cerrarTodasLasSesiones.mockRejectedValue(conRespuesta(503, "<html>"));
        const w = montar(SesionesView);
        await flushPromises();
        await w.findAll("button").find((b) => b.text() === "Cerrar todas las sesiones").trigger("click");
        await w.findAll("button").find((b) => b.text() === "Sí, cerrar todas").trigger("click");
        await flushPromises();

        expect(w.find("[role=alert]").text()).toMatch(/no está disponible/);
        expect(replace).not.toHaveBeenCalled();
    });

    it("si no se pueden consultar las sesiones lo dice sin mostrar trazas", async () => {
        listarSesiones.mockRejectedValue(conRespuesta(500, { error_code: "ERR_X", mensaje: "SQLSTATE[HY000]" }));
        const w = montar(SesionesView);
        await flushPromises();

        expect(w.find("[role=alert]").text()).not.toMatch(/SQLSTATE/);
    });
});

describe("CatalogosView", () => {
    const pagina = (filas, extra = {}) => ({
        data: filas, sinConexion: false, guardadoEn: null,
        meta: { pagina: 1, por_pagina: 25, ultima_pagina: 1, total: filas.length }, ...extra,
    });

    beforeEach(() => {
        setActivePinia(createPinia());
        consultarCatalogo.mockReset().mockResolvedValue(pagina([
            { id: "1", codigo: "F01", nombre: "Ingeniería y Arquitectura" },
            { id: "2", codigo: "F02", nombre: "Ciencias Naturales" },
        ]));
    });

    it("muestra facultades al abrir y filtra la página por texto", async () => {
        const w = montar(CatalogosView);
        await flushPromises();

        expect(consultarCatalogo).toHaveBeenCalledWith("facultades", { pagina: 1 });
        expect(w.findAll("tbody tr")).toHaveLength(2);
        expect(w.find("thead").text()).toContain("Código");

        await w.find("#filtro").setValue("natur");
        expect(w.findAll("tbody tr")).toHaveLength(1);
        expect(w.find("tbody").text()).toContain("Ciencias Naturales");

        await w.find("#filtro").setValue("zzz");
        expect(w.text()).toContain("Ningún registro de esta página coincide");
    });

    it("cambiar de pestaña pide ese catálogo desde la página 1 y limpia el filtro", async () => {
        const w = montar(CatalogosView);
        await flushPromises();
        await w.find("#filtro").setValue("algo");

        consultarCatalogo.mockResolvedValue(pagina([{ codigo: "E01", nombre: "Escuela de Sistemas", facultad: "Ingeniería" }]));
        await w.findAll("[role=tab]").find((t) => t.text() === "Escuelas").trigger("click");
        await flushPromises();

        expect(consultarCatalogo).toHaveBeenLastCalledWith("escuelas", { pagina: 1 });
        expect(w.find("#filtro").element.value).toBe("");
        expect(w.find("thead").text()).toContain("Facultad");
        expect(w.find("tbody").text()).toContain("Escuela de Sistemas");
    });

    it("pagina: «Siguiente» pide la página 2", async () => {
        consultarCatalogo.mockResolvedValue(pagina([{ id: "1", codigo: "F01", nombre: "A" }], { meta: { pagina: 1, por_pagina: 1, ultima_pagina: 3, total: 3 } }));
        const w = montar(CatalogosView);
        await flushPromises();

        expect(w.text()).toContain("Página 1 de 3");
        await w.findAll("button").find((b) => b.text() === "Siguiente").trigger("click");
        await flushPromises();
        expect(consultarCatalogo).toHaveBeenLastCalledWith("facultades", { pagina: 2 });
    });

    it("sin conexión avisa que son datos guardados y la fecha", async () => {
        consultarCatalogo.mockResolvedValue(pagina([{ id: "1", codigo: "F01", nombre: "A" }], { sinConexion: true, guardadoEn: new Date("2026-12-10T15:30:00Z") }));
        const w = montar(CatalogosView);
        await flushPromises();

        expect(w.find("[role=status]").text()).toMatch(/Sin conexión: se muestran los datos guardados el/);
        expect(w.findAll("tbody tr")).toHaveLength(1);
    });

    it("un 503 o un 403 se muestran como error, sin tabla ni trazas", async () => {
        consultarCatalogo.mockRejectedValue(conRespuesta(503, { error_code: "ERR_CATALOGOS_NO_DISPONIBLE", mensaje: "El servicio de catálogos no responde." }));
        const w = montar(CatalogosView);
        await flushPromises();

        expect(w.find("[role=alert]").text()).toBe("El servicio de catálogos no responde.");
        expect(w.find("table").exists()).toBe(false);
    });
});
