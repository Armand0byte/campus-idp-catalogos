<template>
    <section class="forbidden-box">
        <h1>403 — Acceso denegado</h1>
        <p class="muted">
            Tu rol actual no tiene permisos para acceder a esta sección.
        </p>
        <div class="actions">
            <RouterLink to="/" class="btn btn-primary">Volver al inicio</RouterLink>
            <button type="button" class="btn" @click="cerrarSesion">
                Cambiar de cuenta
            </button>
        </div>
    </section>
</template>

<script setup>
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/authStore";

const router = useRouter();
const authStore = useAuthStore();

async function cerrarSesion() {
    await authStore.logout();
    router.replace("/login");
}
</script>
