import { defineStore } from "pinia";
import { ref, computed } from "vue";
import { purgarTodoLocal } from "@/offline/cacheDb";
import { httpClient } from "@/services/httpClient";

const LOGOUT_PENDING_KEY = "campus_logout_pending";

export const useAuthStore = defineStore("auth", () => {
    // SOLO en memoria RAM (nunca localStorage ni sessionStorage)
    const accessToken = ref(null);
    const usuario = ref(null);

    const isAuthenticated = computed(() => Boolean(accessToken.value));

    const roles = computed(() => {
        if (Array.isArray(usuario.value?.roles)) {
            return usuario.value.roles.map((r) => String(r).toUpperCase());
        }
        if (usuario.value?.rol) {
            return [String(usuario.value.rol).toUpperCase()];
        }
        return [];
    });

    function setSession(token, userData) {
        accessToken.value = token;
        usuario.value = userData;
        localStorage.removeItem(LOGOUT_PENDING_KEY);
    }

    function clearMemorySession() {
        accessToken.value = null;
        usuario.value = null;
    }

    async function clearLocalSession() {
        clearMemorySession();
        try {
            await purgarTodoLocal();
        } catch (err) {
            // Si IndexedDB falla (modo privado, cuota), el cierre de sesión debe seguir: lo importante es
            // que el servidor revoque la sesión.
            console.warn("No se pudo limpiar el almacenamiento local.", err);
        }
    }

    async function logout() {
        const tokenActual = accessToken.value;
        await clearLocalSession();

        if (!navigator.onLine) {
            // Garantiza revocación en cuanto vuelva la red
            localStorage.setItem(LOGOUT_PENDING_KEY, "1");
            return;
        }

        if (tokenActual) {
            try {
                await httpClient.post(
                    "/auth/logout",
                    {},
                    {
                        headers: { Authorization: `Bearer ${tokenActual}` },
                    },
                );
            } catch {
                // La sesión local ya fue purgada
            }
        }
    }

    async function sincronizarLogoutPendiente() {
        if (
            navigator.onLine &&
            localStorage.getItem(LOGOUT_PENDING_KEY) === "1"
        ) {
            try {
                await httpClient.post("/auth/logout");
            } finally {
                localStorage.removeItem(LOGOUT_PENDING_KEY);
            }
        }
    }

    return {
        accessToken,
        usuario,
        isAuthenticated,
        roles,
        setSession,
        clearMemorySession,
        clearLocalSession,
        logout,
        sincronizarLogoutPendiente,
    };
});
