import { createApp } from "vue";
import { createPinia } from "pinia";
import App from "./App.vue";
import router from "./router";
import { loadRuntimeConfig } from "@/config/runtimeConfig";
import { useAuthStore } from "@/stores/authStore";

async function bootstrap() {
    try {
        await loadRuntimeConfig();
    } catch (error) {
        console.error("Error cargando runtimeConfig:", error);
    }

    const app = createApp(App);
    const pinia = createPinia();
    app.use(pinia);
    app.use(router);

    const authStore = useAuthStore(pinia);
    window.addEventListener("online", () => {
        authStore.sincronizarLogoutPendiente();
    });

    app.mount("#app");
}

bootstrap();
