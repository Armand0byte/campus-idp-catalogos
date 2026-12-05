<template>
    <RouterView />

    <!-- Componentes globales montados una sola vez -->
    <ToastContainer />
    <PwaUpdatePrompt />
</template>

<script setup>
import { RouterView } from "vue-router";
import { useNetworkStore } from "@/stores/networkStore";
import ToastContainer from "@/components/ToastContainer.vue";
import PwaUpdatePrompt from "@/components/PwaUpdatePrompt.vue";

// Activa los listeners globales online/offline al arrancar
useNetworkStore();
</script>

<style>
:root {
    --color-primary: #1e3a8a;
    --color-primary-hover: #1d4ed8;
    --color-bg: #f1f5f9;
    --color-surface: #ffffff;
    --color-text: #0f172a;
    --color-muted: #475569;
    --color-border: #cbd5e1;
    --color-error-bg: #fef2f2;
    --color-error-text: #b91c1c;
    --color-success-bg: #f0fdf4;
    --color-success-text: #15803d;
    --color-warn-bg: #fffbeb;
    --color-warn-text: #b45309;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family:
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        "Segoe UI",
        Roboto,
        sans-serif;
    background-color: var(--color-bg);
    color: var(--color-text);
    line-height: 1.5;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    margin-bottom: 1rem;
}

.form-group label {
    font-size: 0.9rem;
    font-weight: 600;
}

.form-group input {
    width: 100%;
    padding: 0.65rem 0.8rem;
    border: 1px solid var(--color-border);
    border-radius: 0.5rem;
    font-size: 0.95rem;
}

.form-group input:focus {
    outline: 2px solid var(--color-primary);
    border-color: transparent;
}

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    width: 100%;
    padding: 0.7rem 1rem;
    border: none;
    border-radius: 0.5rem;
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    background-color: #e2e8f0;
    color: var(--color-text);
}

.btn:hover:not(:disabled) {
    background-color: #cbd5e1;
}

.btn-auto {
    width: auto;
}

.btn-primary {
    background-color: var(--color-primary);
    color: #ffffff;
}

.btn-primary:hover:not(:disabled) {
    background-color: var(--color-primary-hover);
}

.btn-danger {
    background-color: #b91c1c;
    color: #ffffff;
}

.btn-danger:hover:not(:disabled) {
    background-color: #991b1b;
}

.btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.alert {
    padding: 0.75rem 0.9rem;
    border-radius: 0.5rem;
    font-size: 0.9rem;
    margin-bottom: 1rem;
}

.alert-error {
    background-color: var(--color-error-bg);
    color: var(--color-error-text);
    border: 1px solid #fecaca;
}

.alert-success {
    background-color: var(--color-success-bg);
    color: var(--color-success-text);
    border: 1px solid #bbf7d0;
}

.alert-warn {
    background-color: var(--color-warn-bg);
    color: var(--color-warn-text);
    border: 1px solid #fde68a;
}

.policy-list {
    list-style: none;
    font-size: 0.85rem;
    margin: 0.25rem 0 1rem;
    display: grid;
    gap: 0.25rem;
}

.policy-list li {
    color: var(--color-muted);
}

.policy-list li.ok {
    color: var(--color-success-text);
    font-weight: 600;
}

.muted {
    color: var(--color-muted);
    font-size: 0.9rem;
}

.link {
    color: var(--color-primary);
    text-decoration: none;
    font-weight: 600;
}

.link:hover {
    text-decoration: underline;
}

.form-footer {
    margin-top: 1.25rem;
    text-align: center;
    font-size: 0.9rem;
}
</style>
