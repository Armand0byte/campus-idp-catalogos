<template>
    <div v-if="abierto" class="modal-backdrop" role="dialog" aria-modal="true">
        <div class="modal-card">
            <h3>{{ titulo }}</h3>
            <p class="muted">{{ mensaje }}</p>
            <!-- Contenido opcional, p. ej. un campo de motivo -->
            <slot />
            <div class="modal-actions">
                <button type="button" class="btn" @click="$emit('cancelar')" :disabled="cargando">
                    Cancelar
                </button>
                <button type="button" class="btn btn-danger" @click="$emit('confirmar')" :disabled="cargando">
                    {{ cargando ? "Procesando..." : textoConfirmar }}
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    abierto: { type: Boolean, default: false },
    titulo: { type: String, required: true },
    mensaje: { type: String, required: true },
    textoConfirmar: { type: String, default: "Confirmar" },
    cargando: { type: Boolean, default: false },
});
defineEmits(["confirmar", "cancelar"]);
</script>

<style scoped>
.modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    display: grid;
    place-items: center;
    z-index: 9000;
}

.modal-card {
    background: #fff;
    padding: 1.5rem;
    border-radius: 10px;
    max-width: 420px;
    width: 92%;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.75rem;
    margin-top: 1.25rem;
}
</style>
