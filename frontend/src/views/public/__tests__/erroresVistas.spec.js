// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";

const iniciarSesion = vi.hoisted(() => vi.fn());
const solicitarRecuperacion = vi.hoisted(() => vi.fn());

vi.mock("vue-router", async (importOriginal) => ({
    ...(await importOriginal()),
    useRoute: () => ({ query: {} }),
    useRouter: () => ({ replace: vi.fn() }),
}));
vi.mock("@/services/authService", () => ({ iniciarSesion }));
vi.mock("@/services/cuentaService", () => ({ cuentaService: { solicitarRecuperacion } }));

import LoginView from "@/views/public/LoginView.vue";
import RecuperarClaveView from "@/views/public/RecuperarClaveView.vue";

const conRespuesta = (status, data) => Object.assign(new Error(`Request failed with status code ${status}`), { response: { status, data } });
const montar = (vista) => mount(vista, { global: { stubs: { RouterLink: true } } });

async function entrar(wrapper) {
    await wrapper.find("#correo").setValue("a@campus.test");
    await wrapper.find("#password").setValue("Algo#2026");
    await wrapper.find("form").trigger("submit");
    await flushPromises();
}

describe("LoginView muestra errores legibles", () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        iniciarSesion.mockReset();
    });

    it("sin respuesta del servidor habla de la conexión, no del texto técnico de axios", async () => {
        iniciarSesion.mockRejectedValue(new Error("Network Error"));
        const w = montar(LoginView);
        await entrar(w);
        expect(w.find("[role=alert]").text()).toMatch(/Sin conexión/);
        expect(w.text()).not.toMatch(/Network Error/);
    });

    it("401: usa el mensaje de la API", async () => {
        iniciarSesion.mockRejectedValue(conRespuesta(401, { error_code: "ERR_CREDENCIALES_INVALIDAS", mensaje: "Correo o contraseña incorrectos." }));
        const w = montar(LoginView);
        await entrar(w);
        expect(w.find("[role=alert]").text()).toBe("Correo o contraseña incorrectos.");
    });

    it("429 con el formato por defecto de Laravel (sin error_code) sigue mostrando un aviso útil", async () => {
        iniciarSesion.mockRejectedValue(conRespuesta(429, { message: "Too Many Attempts." }));
        const w = montar(LoginView);
        await entrar(w);
        expect(w.find("[role=alert]").text()).toMatch(/Demasiados intentos/);
        expect(w.text()).not.toMatch(/Too Many Attempts/);
    });

    it("503: aviso de servicio no disponible, sin mostrar el cuerpo del servidor", async () => {
        iniciarSesion.mockRejectedValue(conRespuesta(503, "<html>Service Unavailable</html>"));
        const w = montar(LoginView);
        await entrar(w);
        expect(w.find("[role=alert]").text()).toMatch(/no está disponible/);
    });
});

describe("RecuperarClaveView muestra errores legibles", () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        solicitarRecuperacion.mockReset();
    });

    async function pedir(wrapper) {
        await wrapper.find("#correo").setValue("a@campus.test");
        await wrapper.find("form").trigger("submit");
        await flushPromises();
    }

    it("caída de red", async () => {
        solicitarRecuperacion.mockRejectedValue(new Error("Network Error"));
        const w = montar(RecuperarClaveView);
        await pedir(w);
        expect(w.find("[role=alert]").text()).toMatch(/Sin conexión/);
    });

    it("429", async () => {
        solicitarRecuperacion.mockRejectedValue(conRespuesta(429, { message: "Too Many Attempts." }));
        const w = montar(RecuperarClaveView);
        await pedir(w);
        expect(w.find("[role=alert]").text()).toMatch(/Demasiados intentos/);
    });

    it("500 genérico no filtra el texto interno", async () => {
        solicitarRecuperacion.mockRejectedValue(conRespuesta(500, { error_code: "ERR_X", mensaje: "SQLSTATE[08006] connection refused" }));
        const w = montar(RecuperarClaveView);
        await pedir(w);
        expect(w.text()).not.toMatch(/SQLSTATE/);
        expect(w.find("[role=alert]").text()).toMatch(/error interno/);
    });
});
