import { httpClient, refrescarSesion } from "@/services/httpClient";
import { useAuthStore } from "@/stores/authStore";

/** CU-01. Devuelve { access_token, usuario }. El refresh_token queda en cookie HttpOnly. */
export async function iniciarSesion(correo, password) {
    const { data } = await httpClient.post("/auth/login", { correo, password });
    return data;
}

/** CU-02. El backend cierra las demás sesiones y devuelve una sesión nueva para este dispositivo. */
export async function cambiarClave({ passwordActual, passwordNueva, passwordConfirmacion }) {
    const { data } = await httpClient.post("/auth/cambiar-clave", {
        password_actual: passwordActual,
        password_nueva: passwordNueva,
        password_confirmacion: passwordConfirmacion,
    });
    useAuthStore().setSession(data.access_token, data.usuario);
    return data;
}

/** Datos vigentes de la cuenta autenticada (GET /auth/me). */
export async function obtenerPerfil() {
    const { data } = await httpClient.get("/auth/me");
    return data.usuario;
}

/** RF-12. Sesiones (una por dispositivo) abiertas del titular; `actual` marca la de este navegador. */
export async function listarSesiones() {
    const { data } = await httpClient.get("/auth/sesiones");
    return data.data;
}

/**
 * RF-12. Cierre global: revoca todas las sesiones (también los accesos de otras aplicaciones del campus).
 * La de este navegador deja de valer, así que se limpia el estado local; no hace falta llamar a /auth/logout.
 */
export async function cerrarTodasLasSesiones() {
    await httpClient.post("/auth/logout-all");
    await useAuthStore().clearLocalSession();
}

/** Al recargar la PWA el token (solo en RAM) se pierde: se recupera con la cookie. Silencioso. */
export async function restaurarSesion() {
    try {
        await refrescarSesion();
        return true;
    } catch {
        return false;
    }
}
