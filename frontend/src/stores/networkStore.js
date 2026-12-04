import { defineStore } from "pinia";
import { ref } from "vue";
import { useAuthStore } from "@/stores/authStore";

let listenersRegistrados = false;

export const useNetworkStore = defineStore("network", () => {
    const isOnline = ref(navigator.onLine);

    if (!listenersRegistrados && typeof window !== "undefined") {
        listenersRegistrados = true;

        window.addEventListener("online", () => {
            isOnline.value = true;
            useAuthStore().sincronizarLogoutPendiente();
        });

        window.addEventListener("offline", () => {
            isOnline.value = false;
        });
    }

    return { isOnline };
});
