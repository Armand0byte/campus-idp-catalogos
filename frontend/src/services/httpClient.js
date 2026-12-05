import axios from "axios";
import { getRuntimeConfig } from "@/config/runtimeConfig";
import { useAuthStore } from "@/stores/authStore";
import { useToastStore } from "@/stores/toastStore";
import router from "@/router";

export const httpClient = axios.create({
    timeout: 15000,
    headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
    },
});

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
        const esLogout = error.config?.url?.includes("/auth/logout");

        if (!error.response) {
            toast.warning(
                "Sin conexión con el servidor. Verifica tu red e intenta nuevamente.",
            );
            return Promise.reject(error);
        }

        if (status === 401 && !esLogout) {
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
        } else if (status >= 500) {
            toast.error(
                "Error interno del servidor. Intenta nuevamente más tarde.",
            );
        }

        return Promise.reject(error);
    },
);

export default httpClient;
