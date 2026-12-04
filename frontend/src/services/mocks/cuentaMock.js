const delay = (ms = 400) => new Promise((resolve) => setTimeout(resolve, ms));

export const cuentaMock = {
    async activarCuenta({ token, password_nueva }) {
        await delay();
        if (!token || token === "expirado") {
            const err = new Error("Token expirado");
            err.response = {
                status: 400,
                data: {
                    error_code: "ERR_TOKEN_EXPIRADO",
                    mensaje: "El enlace de activación expiró.",
                },
            };
            throw err;
        }
        if ((password_nueva || "").length < 12) {
            const err = new Error("Validación");
            err.response = {
                status: 422,
                data: {
                    error_code: "ERR_VALIDACION",
                    mensaje: "La contraseña debe tener al menos 12 caracteres.",
                },
            };
            throw err;
        }
        return { mensaje: "Cuenta activada correctamente (modo simulado)." };
    },

    async solicitarRecuperacion() {
        await delay();
        return {
            mensaje:
                "Si el correo existe y está activo, recibirás instrucciones en unos minutos.",
        };
    },

    async restablecerClave({ token }) {
        await delay();
        if (!token || token === "invalido") {
            const err = new Error("Token inválido");
            err.response = {
                status: 400,
                data: {
                    error_code: "ERR_TOKEN_INVALIDO",
                    mensaje: "El enlace no es válido o ya fue usado.",
                },
            };
            throw err;
        }
        return {
            mensaje: "Contraseña actualizada correctamente (modo simulado).",
        };
    },
};
