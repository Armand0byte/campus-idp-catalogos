// Mensajes seguros para el usuario. Nunca se muestran trazas, SQL ni el texto técnico de axios.
// La API responde { error_code, mensaje, detalle }; ese `mensaje` ya viene redactado para personas.

const MENSAJE_RED =
    "Sin conexión con el servidor. Verifica tu red e intenta nuevamente.";
const MENSAJE_503 =
    "El servicio no está disponible temporalmente. Intenta de nuevo en unos minutos.";
const MENSAJE_500 =
    "Ocurrió un error interno. Intenta nuevamente más tarde.";

function esMensajeDeApi(err) {
    const data = err?.response?.data;
    return (
        data &&
        typeof data === "object" &&
        typeof data.error_code === "string" &&
        typeof data.mensaje === "string" &&
        data.mensaje.trim() !== ""
    );
}

/** true si la petición no llegó al servidor (sin red, timeout, CORS). */
export function esErrorDeRed(err) {
    return Boolean(err) && !err.response;
}

/**
 * Convierte cualquier error de axios en un texto para mostrar.
 * 401/403/409/422/429 y 503 usan el mensaje de la API cuando existe; cualquier otro 5xx es genérico.
 */
export function mensajeDeError(err, porDefecto = "No se pudo completar la operación.") {
    if (esErrorDeRed(err)) return MENSAJE_RED;

    const status = err.response.status;
    const apiOk = esMensajeDeApi(err);

    if (status === 503) return apiOk ? err.response.data.mensaje : MENSAJE_503;
    if (status >= 500) return MENSAJE_500;
    if (status === 429) {
        return apiOk
            ? err.response.data.mensaje
            : "Demasiados intentos. Espera un momento e intenta de nuevo.";
    }
    if (apiOk) return err.response.data.mensaje;
    if (status === 401) return "Tu sesión no es válida. Inicia sesión nuevamente.";
    if (status === 403) return "No tienes permiso para realizar esta acción.";
    if (status === 409) return "La operación entra en conflicto con el estado actual. Actualiza e intenta de nuevo.";
    if (status === 422) return "Revisa los datos ingresados.";
    return porDefecto;
}

/** Primer mensaje por campo de un 422: { campo: "mensaje" }. Vacío si no hay detalle. */
export function erroresDeCampo(err) {
    const detalle = err?.response?.data?.detalle;
    if (!detalle || typeof detalle !== "object" || Array.isArray(detalle)) return {};
    const salida = {};
    for (const [campo, mensajes] of Object.entries(detalle)) {
        const primero = Array.isArray(mensajes) ? mensajes[0] : mensajes;
        if (typeof primero === "string") salida[campo] = primero;
    }
    return salida;
}

export function codigoDeError(err) {
    return err?.response?.data?.error_code ?? null;
}
