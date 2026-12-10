import "fake-indexeddb/auto";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";

const post = vi.hoisted(() => vi.fn());
const estado = vi.hoisted(() => ({ fallarPurga: false }));

vi.mock("@/services/httpClient", () => ({ httpClient: { post } }));
vi.mock("@/offline/cacheDb", async (importOriginal) => {
    const original = await importOriginal();
    return {
        ...original,
        purgarTodoLocal: () =>
            estado.fallarPurga ? Promise.reject(new Error("IndexedDB no disponible")) : original.purgarTodoLocal(),
    };
});

import { guardarCatalogoOffline, getOfflineDb } from "@/offline/cacheDb";
import { readSnapshot, saveSnapshot } from "@/services/offlineDb";
import { useAuthStore } from "@/stores/authStore";

const FLAG = "campus_logout_pending";

function fingirNavegador(online) {
    const memoria = new Map();
    vi.stubGlobal("localStorage", {
        getItem: (k) => memoria.get(k) ?? null,
        setItem: (k, v) => memoria.set(k, String(v)),
        removeItem: (k) => memoria.delete(k),
    });
    vi.stubGlobal("navigator", { onLine: online });
    return memoria;
}

async function sembrarDatosLocales() {
    await guardarCatalogoOffline("facultades", [{ id: 1 }]);
    await (await getOfflineDb()).put("meta", { clave: "sync", valor: 1 });
    await saveSnapshot("usuarios", { total: 3 });
}

async function hayDatosLocales() {
    const db = await getOfflineDb();
    return (
        (await db.count("catalogos")) > 0 ||
        (await db.count("meta")) > 0 ||
        (await readSnapshot("usuarios")) !== null
    );
}

describe("cerrar sesión borra token y datos locales", () => {
    let auth;

    beforeEach(async () => {
        post.mockReset().mockResolvedValue({});
        estado.fallarPurga = false;
        setActivePinia(createPinia());
        auth = useAuthStore();
    });

    it("con red: limpia memoria y los dos almacenes IndexedDB y revoca en el servidor", async () => {
        fingirNavegador(true);
        auth.setSession("token-secreto", { correo: "a@campus.test", roles: ["ADMIN"] });
        await sembrarDatosLocales();
        expect(await hayDatosLocales()).toBe(true);

        await auth.logout();

        expect(auth.accessToken).toBeNull();
        expect(auth.usuario).toBeNull();
        expect(auth.isAuthenticated).toBe(false);
        expect(await hayDatosLocales()).toBe(false);
        expect(post).toHaveBeenCalledTimes(1);
        expect(post).toHaveBeenCalledWith("/auth/logout", {}, { headers: { Authorization: "Bearer token-secreto" } });
    });

    it("sin red: limpia todo de inmediato y deja pendiente la revocación hasta que vuelva la conexión", async () => {
        const memoria = fingirNavegador(false);
        auth.setSession("token-secreto", { correo: "a@campus.test" });
        await sembrarDatosLocales();

        await auth.logout();

        expect(auth.accessToken).toBeNull();
        expect(await hayDatosLocales()).toBe(false);
        expect(post).not.toHaveBeenCalled();
        expect(memoria.get(FLAG)).toBe("1");

        vi.stubGlobal("navigator", { onLine: true });
        await auth.sincronizarLogoutPendiente();
        expect(post).toHaveBeenCalledWith("/auth/logout");
        expect(memoria.has(FLAG)).toBe(false);
    });

    it("si falla la limpieza de IndexedDB el cierre de sesión sigue y el servidor se entera", async () => {
        fingirNavegador(true);
        vi.spyOn(console, "warn").mockImplementation(() => {});
        auth.setSession("token-secreto", { correo: "a@campus.test" });
        estado.fallarPurga = true;

        await expect(auth.logout()).resolves.toBeUndefined();

        expect(auth.accessToken).toBeNull();
        expect(post).toHaveBeenCalledTimes(1);
    });

    it("el token nunca se escribe en localStorage", () => {
        const memoria = fingirNavegador(true);
        auth.setSession("token-secreto", { correo: "a@campus.test" });
        expect([...memoria.values()]).not.toContain("token-secreto");
        expect([...memoria.keys()]).toEqual([]);
    });
});
