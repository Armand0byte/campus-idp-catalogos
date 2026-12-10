<template>
    <section>
        <header class="page-header">
            <h1>Cambiar contraseña</h1>
            <p class="muted">
                Al confirmar, se cerrarán tus sesiones en otros dispositivos y esta seguirá abierta.
            </p>
        </header>

        <div v-if="!network.isOnline" class="alert alert-warn" role="status">
            Sin conexión: cambiar la contraseña requiere red y está deshabilitado.
        </div>
        <div v-if="exito" class="alert alert-success" role="status">{{ exito }}</div>
        <div v-if="errorGeneral" class="alert alert-error" role="alert">{{ errorGeneral }}</div>

        <form class="card" novalidate @submit.prevent="enviar">
            <div class="form-group">
                <label for="password_actual">Contraseña actual</label>
                <input id="password_actual" v-model="passwordActual" type="password" autocomplete="current-password"
                    required :disabled="bloqueado" />
                <small v-if="errorActual" class="campo-error" role="alert">{{ errorActual }}</small>
            </div>

            <div class="form-group">
                <label for="password_nueva">Nueva contraseña</label>
                <input id="password_nueva" v-model="passwordNueva" type="password" autocomplete="new-password"
                    required :disabled="bloqueado" />
            </div>

            <ul class="policy-list" aria-label="Requisitos de contraseña">
                <li :class="{ ok: politica.reglas.longitud }">
                    {{ politica.reglas.longitud ? "✓" : "•" }} Mínimo 12 caracteres
                </li>
                <li :class="{ ok: politica.reglas.mayuscula }">
                    {{ politica.reglas.mayuscula ? "✓" : "•" }} Al menos una mayúscula (A-Z)
                </li>
                <li :class="{ ok: politica.reglas.minuscula }">
                    {{ politica.reglas.minuscula ? "✓" : "•" }} Al menos una minúscula (a-z)
                </li>
                <li :class="{ ok: politica.reglas.numero }">
                    {{ politica.reglas.numero ? "✓" : "•" }} Al menos un número (0-9)
                </li>
                <li :class="{ ok: politica.reglas.simbolo }">
                    {{ politica.reglas.simbolo ? "✓" : "•" }} Al menos un símbolo (!@#$...)
                </li>
                <li :class="{ ok: esDistinta }">
                    {{ esDistinta ? "✓" : "•" }} Distinta de la contraseña actual
                </li>
            </ul>

            <div class="form-group">
                <label for="password_confirmacion">Confirmar nueva contraseña</label>
                <input id="password_confirmacion" v-model="passwordConfirmacion" type="password"
                    autocomplete="new-password" required :disabled="bloqueado" />
                <small v-if="passwordConfirmacion && !coinciden" class="campo-error">
                    Las contraseñas no coinciden.
                </small>
            </div>

            <button type="submit" class="btn btn-primary btn-auto" :disabled="!puedeEnviar || bloqueado">
                {{ cargando ? "Guardando..." : "Cambiar contraseña" }}
            </button>
        </form>
    </section>
</template>

<script setup>
import { computed, ref } from "vue";
import { cambiarClave } from "@/services/authService";
import { useNetworkStore } from "@/stores/networkStore";
import { evaluarPoliticaClave } from "@/utils/passwordPolicy";
import { codigoDeError, mensajeDeError } from "@/utils/errores";

const network = useNetworkStore();

const passwordActual = ref("");
const passwordNueva = ref("");
const passwordConfirmacion = ref("");
const cargando = ref(false);
const exito = ref("");
const errorGeneral = ref("");
const errorActual = ref("");

const politica = computed(() => evaluarPoliticaClave(passwordNueva.value));
const coinciden = computed(
    () => passwordConfirmacion.value.length > 0 && passwordNueva.value === passwordConfirmacion.value,
);
const esDistinta = computed(
    () => passwordNueva.value.length > 0 && passwordNueva.value !== passwordActual.value,
);
const bloqueado = computed(() => cargando.value || !network.isOnline);
const puedeEnviar = computed(
    () => passwordActual.value.length > 0 && politica.value.valida && esDistinta.value && coinciden.value,
);

async function enviar() {
    if (!puedeEnviar.value || bloqueado.value) return;

    cargando.value = true;
    exito.value = "";
    errorGeneral.value = "";
    errorActual.value = "";

    try {
        const res = await cambiarClave({
            passwordActual: passwordActual.value,
            passwordNueva: passwordNueva.value,
            passwordConfirmacion: passwordConfirmacion.value,
        });
        exito.value = res.mensaje || "Contraseña actualizada.";
        passwordActual.value = "";
        passwordNueva.value = "";
        passwordConfirmacion.value = "";
    } catch (err) {
        // El backend responde 422 (no 401) cuando la actual es incorrecta, para no cerrar la sesión.
        if (codigoDeError(err) === "ERR_CLAVE_ACTUAL_INCORRECTA") {
            errorActual.value = mensajeDeError(err);
            passwordActual.value = "";
        } else if (err.response?.status !== 401) {
            errorGeneral.value = mensajeDeError(err, "No se pudo cambiar la contraseña.");
        }
        // Tras un error se limpian las claves nuevas: no se dejan en pantalla.
        passwordNueva.value = "";
        passwordConfirmacion.value = "";
    } finally {
        cargando.value = false;
    }
}
</script>

<style scoped>
.page-header {
    margin-bottom: 1.25rem;
}

.card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: 0.6rem;
    padding: 1.25rem 1.5rem;
    max-width: 520px;
}

.campo-error {
    color: var(--color-error-text);
}
</style>
