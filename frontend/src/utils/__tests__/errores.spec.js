import { describe, it, expect } from "vitest";
import { mensajeDeError, erroresDeCampo, esErrorDeRed, codigoDeError } from "../errores";

const conRespuesta = (status, data) => ({ response: { status, data } });

describe("mensajeDeError", () => {
    it("sin respuesta del servidor habla de la red y no del error técnico", () => {
        const err = new Error("Network Error");
        expect(esErrorDeRed(err)).toBe(true);
        expect(mensajeDeError(err)).toMatch(/Sin conexión/);
        expect(mensajeDeError(err)).not.toMatch(/Network Error/);
    });

    it("usa el mensaje de la API en 401, 403, 409 y 422", () => {
        for (const status of [401, 403, 409, 422]) {
            const err = conRespuesta(status, { error_code: "ERR_X", mensaje: `msg ${status}`, detalle: {} });
            expect(mensajeDeError(err)).toBe(`msg ${status}`);
        }
    });

    it("da un texto propio en 401, 403, 409 y 422 si la API no envía mensaje", () => {
        expect(mensajeDeError(conRespuesta(401, ""))).toMatch(/sesión/i);
        expect(mensajeDeError(conRespuesta(403, ""))).toMatch(/permiso/i);
        expect(mensajeDeError(conRespuesta(409, ""))).toMatch(/conflicto/i);
        expect(mensajeDeError(conRespuesta(422, ""))).toMatch(/Revisa/);
    });

    it("503 es un aviso de servicio no disponible, con o sin cuerpo JSON", () => {
        expect(mensajeDeError(conRespuesta(503, "<html>Service Unavailable</html>"))).toMatch(/no está disponible/);
        const api = conRespuesta(503, { error_code: "ERR_CATALOGOS_NO_DISPONIBLE", mensaje: "Catálogos no responde.", detalle: {} });
        expect(mensajeDeError(api)).toBe("Catálogos no responde.");
    });

    it("un 500 nunca expone el texto del servidor", () => {
        const err = conRespuesta(500, { error_code: "ERR_X", mensaje: "SQLSTATE[42P01]: relation no existe" });
        expect(mensajeDeError(err)).not.toMatch(/SQLSTATE/);
    });

    it("429 usa el mensaje de la API o uno propio", () => {
        expect(mensajeDeError(conRespuesta(429, { message: "Too Many Attempts." }))).toMatch(/Demasiados intentos/);
    });
});

describe("erroresDeCampo y codigoDeError", () => {
    it("toma el primer mensaje de cada campo del detalle", () => {
        const err = conRespuesta(422, { error_code: "ERR_POLITICA_CLAVE", detalle: { password_nueva: ["muy corta", "sin símbolo"], x: "ok" } });
        expect(erroresDeCampo(err)).toEqual({ password_nueva: "muy corta", x: "ok" });
        expect(codigoDeError(err)).toBe("ERR_POLITICA_CLAVE");
    });

    it("devuelve vacío si no hay detalle utilizable", () => {
        expect(erroresDeCampo(conRespuesta(422, { detalle: [] }))).toEqual({});
        expect(erroresDeCampo(new Error("x"))).toEqual({});
    });
});
