import { httpClient } from "./httpClient";
import { cuentaMock } from "./mocks/cuentaMock";

const useCuentaMocks =
    import.meta.env.VITE_USE_CUENTA_MOCKS !== undefined
        ? import.meta.env.VITE_USE_CUENTA_MOCKS === "true"
        : import.meta.env.VITE_USE_MOCKS === "true";

export const cuentaService = {
    validarToken(token, tipo) {
        if (useCuentaMocks) {
            return Promise.resolve({ valido: true });
        }
        return httpClient
            .get("/cuenta/validar-token", { params: { token, tipo } })
            .then((r) => r.data);
    },

    activarCuenta(payload) {
        if (useCuentaMocks) return cuentaMock.activarCuenta(payload);
        return httpClient.post("/cuenta/activar", payload).then((r) => r.data);
    },

    solicitarRecuperacion(correo) {
        if (useCuentaMocks) return cuentaMock.solicitarRecuperacion(correo);
        return httpClient
            .post("/cuenta/recuperar", { correo })
            .then((r) => r.data);
    },

    restablecerClave(payload) {
        if (useCuentaMocks) return cuentaMock.restablecerClave(payload);
        return httpClient
            .post("/cuenta/restablecer", payload)
            .then((r) => r.data);
    },
};
