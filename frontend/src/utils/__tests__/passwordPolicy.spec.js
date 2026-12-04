import { describe, it, expect } from "vitest";
import { evaluarPoliticaClave } from "../passwordPolicy";

describe("evaluarPoliticaClave", () => {
    it("acepta una contraseña que cumple las 5 reglas", () => {
        const res = evaluarPoliticaClave("CampusSegura#2026");
        expect(res.valida).toBe(true);
    });

    it("rechaza contraseñas menores a 12 caracteres", () => {
        const res = evaluarPoliticaClave("Abcdef#1234");
        expect(res.reglas.longitud).toBe(false);
        expect(res.valida).toBe(false);
    });

    it("rechaza contraseñas sin símbolo", () => {
        const res = evaluarPoliticaClave("CampusSegura2026");
        expect(res.reglas.simbolo).toBe(false);
        expect(res.valida).toBe(false);
    });
});
