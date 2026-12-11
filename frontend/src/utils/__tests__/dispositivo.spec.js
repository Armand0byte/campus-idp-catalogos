import { describe, expect, it } from "vitest";
import { describirDispositivo } from "../dispositivo";

describe("describirDispositivo", () => {
    it.each([
        ["Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0", "Firefox en Linux"],
        ["Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36", "Chrome en Windows"],
        ["Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/128.0 Safari/537.36 Edg/128.0", "Edge en Windows"],
        ["Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/128.0 Mobile Safari/537.36", "Chrome en Android"],
        ["Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Version/17.5 Mobile/15E148 Safari/604.1", "Safari en iOS"],
        ["Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/17.5 Safari/605.1.15", "Safari en macOS"],
    ])("%s", (ua, esperado) => {
        expect(describirDispositivo(ua)).toBe(esperado);
    });

    it("sin dato o con un agente desconocido no inventa nada", () => {
        expect(describirDispositivo("")).toBe("Dispositivo desconocido");
        expect(describirDispositivo(null)).toBe("Dispositivo desconocido");
        expect(describirDispositivo("curl/8.5.0")).toBe("curl/8.5.0");
    });
});
