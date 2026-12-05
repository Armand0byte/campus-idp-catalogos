<template>
    <div v-if="needRefresh" class="pwa-banner" role="alert">
        <span>Hay una nueva versión disponible de Campus IdP.</span>
        <div class="pwa-actions">
            <button type="button" class="btn btn-primary" @click="updateServiceWorker(true)">
                Actualizar
            </button>
            <button type="button" class="btn" @click="needRefresh = false">
                Después
            </button>
        </div>
    </div>
</template>

<script setup>
import { useRegisterSW } from "virtual:pwa-register/vue";

const { needRefresh, updateServiceWorker } = useRegisterSW();
</script>

<style scoped>
.pwa-banner {
    position: fixed;
    left: 1rem;
    bottom: 1rem;
    z-index: 9998;
    background: #0f172a;
    color: #fff;
    padding: 0.85rem 1rem;
    border-radius: 10px;
    display: flex;
    align-items: center;
    gap: 1rem;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.25);
}

.pwa-actions {
    display: flex;
    gap: 0.5rem;
}
</style>
