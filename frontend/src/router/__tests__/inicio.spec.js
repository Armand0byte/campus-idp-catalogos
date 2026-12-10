import { describe, expect, it } from "vitest";
import { createMemoryHistory, createRouter } from "vue-router";
import { rutaDeInicio } from "@/utils/inicio";

describe("rutaDeInicio", () => {
    it("manda a ADMIN a usuarios y a los demás a su perfil", () => {
        expect(rutaDeInicio(["ADMIN"])).toBe("/app/usuarios");
        expect(rutaDeInicio(["DOCENTE", "ADMIN"])).toBe("/app/usuarios");
        expect(rutaDeInicio(["ESTUDIANTE"])).toBe("/app/perfil");
        expect(rutaDeInicio([])).toBe("/app/perfil");
        expect(rutaDeInicio()).toBe("/app/perfil");
    });
});

// Reproduce el orden real de la app: la sesión se restaura en un guard global y recién entonces debe decidirse
// el destino de /app. Con `redirect` (función) se decidía antes de restaurar; con `beforeEnter` no.
describe("orden entre restaurar la sesión y decidir la pantalla de inicio", () => {
    const vacio = { render: () => null };

    function crearRouter(estrategia) {
        const sesion = { roles: [] }; // al recargar la página la sesión está vacía
        const hijoInicio =
            estrategia === "redirect"
                ? { path: "", redirect: () => rutaDeInicio(sesion.roles) }
                : { path: "", component: vacio, beforeEnter: () => rutaDeInicio(sesion.roles) };
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: "/app", component: vacio, children: [hijoInicio, { path: "usuarios", component: vacio }, { path: "perfil", component: vacio }] },
            ],
        });
        // Equivale a restaurarSesion(): tras el refresh el usuario resulta ser ADMIN.
        router.beforeEach(() => {
            sesion.roles = ["ADMIN"];
        });
        return router;
    }

    it("con beforeEnter, un admin que recarga en /app entra a usuarios", async () => {
        const router = crearRouter("beforeEnter");
        await router.push("/app");
        expect(router.currentRoute.value.path).toBe("/app/usuarios");
    });

    it("(contraste) con redirect decidía con la sesión vacía y lo mandaba al perfil", async () => {
        const router = crearRouter("redirect");
        await router.push("/app");
        expect(router.currentRoute.value.path).toBe("/app/perfil");
    });
});
