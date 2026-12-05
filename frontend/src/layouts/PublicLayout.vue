<template>
    <div class="public-shell">
        <main class="auth-card">
            <header class="auth-header">
                <span class="brand-badge">{{ config.appName }}</span>
                <span v-if="usandoMocks" class="env-pill">MODO SIMULADO</span>
            </header>

            <div v-if="!network.isOnline" class="alert alert-warn" role="status">
                Sin conexión a internet. Las operaciones de cuenta requieren red
                para completarse.
            </div>

            <RouterView />
        </main>
    </div>
</template>

<script setup>
import { getRuntimeConfig } from "@/config/runtimeConfig";
import { useNetworkStore } from "@/stores/networkStore";

const config = getRuntimeConfig();
const network = useNetworkStore();
const usandoMocks = import.meta.env.VITE_USE_MOCKS === "true";
</script>

<style scoped>
.public-shell {
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 1.5rem;
}

.auth-card {
    width: 100%;
    max-width: 440px;
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: 0.85rem;
    padding: 2rem;
    box-shadow: 0 10px 25px rgba(15, 23, 42, 0.06);
}

.auth-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    padding-bottom: 0.85rem;
    border-bottom: 1px solid #e2e8f0;
}

.brand-badge {
    font-weight: 700;
    font-size: 1.05rem;
    color: var(--color-primary);
}

.env-pill {
    font-size: 0.72rem;
    font-weight: 700;
    background: #e0e7ff;
    color: #3730a3;
    padding: 0.2rem 0.5rem;
    border-radius: 999px;
}
</style>
