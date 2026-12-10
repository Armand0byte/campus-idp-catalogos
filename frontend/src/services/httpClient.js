import axios from "axios";
import { getRuntimeConfig } from "@/config/runtimeConfig";
import { useAuthStore } from "@/stores/authStore";
import { useToastStore } from "@/stores/toastStore";
import router from "@/router";

export const httpClient = axios.create({
    timeout: 15000,
    // Necesario para que viaje la cookie HttpOnly del refresh_token (requiere CORS con credenciales)
    withCredentials: true,
    headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
    },
});

// Cliente "limpio" (sin interceptores) para /auth/refresh: evita bucles y avisos al restaurar sesión.
const refreshClient = axios.create({
    timeout: 15000,
    withCredentials: true,
    headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest", // el backend lo exige como defensa CSRF
    },
});

let refrescando = null; // single-flight: el refresh rota, no pueden ir dos a la vez
export function refrescarSesion() {
    refrescando ??= (async () => {
        const runtime = getRuntimeConfig();
        const { data } = await refreshClient.post("/auth/refresh", null, {
            baseURL: runtime?.apiBaseUrl,
        });
        useAuthStore().setSession(data.access_token, data.usuario);
        return data.access_token;
    })().finally(() => {
        refrescando = null;
    });
    return refrescando;
}

httpClient.interceptors.request.use((config) => {
    const runtime = getRuntimeConfig();
    if (runtime?.apiBaseUrl) {
        config.baseURL = runtime.apiBaseUrl;
    }

    if (config.data instanceof FormData) {
        delete config.headers["Content-Type"];
    }

    const authStore = useAuthStore();
    if (!config.headers.Authorization && authStore.accessToken) {
        config.headers.Authorization = `Bearer ${authStore.accessToken}`;
    }

    return config;
});

httpClient.interceptors.response.use(
    (response) => response,
    async (error) => {
        const toast = useToastStore();
        const status = error.response?.status;
        const mensajeApi = error.response?.data?.mensaje;
        const url = error.config?.url ?? "";
        const esLogout = url.includes("/auth/logout");
        const esLogin = url.includes("/auth/login");

        if (!error.response) {
            toast.warning(
                "Sin conexión con el servidor. Verifica tu red e intenta nuevamente.",
            );
            return Promise.reject(error);
        }

        // 401 con sesión: se intenta renovar el access_token UNA vez y se repite la petición.
        if (
            status === 401 &&
            !esLogout &&
            !esLogin &&
            !error.config._retry &&
            useAuthStore().accessToken
        ) {
            error.config._retry = true;
            try {
                const nuevoToken = await refrescarSesion();
                error.config.headers.Authorization = `Bearer ${nuevoToken}`;
                return httpClient(error.config);
            } catch {
                // sin refresh válido: continúa con el manejo normal de sesión expirada
            }
        }

        // Un 401 en el propio login (credenciales malas) NO debe purgar la sesión ni el caché offline.
        if (status === 401 && !esLogout && !esLogin) {
            const authStore = useAuthStore();
            const enLogin = router.currentRoute.value.path === "/login";

            if (authStore.clearLocalSession) {
                await authStore.clearLocalSession();
            } else {
                authStore.clearMemorySession?.();
            }

            if (!enLogin) {
                toast.warning("Tu sesión expiró. Inicia sesión nuevamente.");
                router.replace({
                    path: "/login",
                    query: { redirect: router.currentRoute.value.fullPath },
                });
            }
        } else if (status === 403) {
            toast.error(
                mensajeApi || "No tienes permisos para realizar esta acción.",
            );
        } else if (status === 429) {
            toast.warning(
                mensajeApi ||
                "Demasiadas solicitudes. Espera un momento e intenta de nuevo.",
            );
        } else if (status === 503) {
            toast.error(
                mensajeApi ||
                    "El servicio no está disponible temporalmente. Intenta de nuevo en unos minutos.",
            );
        } else if (status >= 500) {
            toast.error(
                "Error interno del servidor. Intenta nuevamente más tarde.",
            );
        }

        return Promise.reject(error);
    },
);

export default httpClient;