<template>
    <div class="toast-stack" aria-live="polite" aria-atomic="true">
        <div v-for="item in toast.items" :key="item.id" class="toast" :class="`toast-${item.tipo}`" role="status">
            <span>{{ item.mensaje }}</span>
            <button type="button" class="toast-close" @click="toast.remove(item.id)">
                ×
            </button>
        </div>
    </div>
</template>

<script setup>
import { useToastStore } from "@/stores/toastStore";
const toast = useToastStore();
</script>

<style scoped>
.toast-stack {
    position: fixed;
    right: 1rem;
    bottom: 1rem;
    z-index: 9999;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    max-width: 360px;
}

.toast {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border-radius: 8px;
    color: #fff;
    box-shadow: 0 8px 20px rgba(15, 23, 42, 0.2);
}

.toast-info {
    background: #1e3a8a;
}

.toast-success {
    background: #166534;
}

.toast-warning {
    background: #b45309;
}

.toast-error {
    background: #991b1b;
}

.toast-close {
    background: transparent;
    border: none;
    color: inherit;
    font-size: 1.15rem;
    cursor: pointer;
}
</style>
