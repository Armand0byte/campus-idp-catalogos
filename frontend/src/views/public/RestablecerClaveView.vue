<template>
    <section>
        <h1 class="view-title">Restablecer contraseña</h1>
        <p class="muted view-subtitle">
            Crea una nueva contraseña segura. Al confirmar, se cerrarán tus
            sesiones activas en otros dispositivos.
        </p>

        <div v-if="!token" class="alert alert-error" role="alert">
            No se encontró el token de recuperación en la dirección.
            <div style="margin-top: 0.75rem">
                <RouterLink to="/recuperar" class="link">Solicitar un nuevo enlace</RouterLink>
            </div>
        </div>

        <div v-else-if="exito" class="alert alert-success" role="status">
            <p>{{ mensajeExito }}</p>
            <RouterLink to="/login" class="btn btn-primary" style="margin-top: 1rem">
                Iniciar sesión con tu nueva clave
            </RouterLink>
        </div>

        <form v-else @submit.prevent="enviar" novalidate>
            <div v-if="errorMensaje" class="alert alert-error" role="alert">
                <p>{{ errorMensaje }}</p>
                <p v-if="esErrorDeToken" style="margin-top: 0.5rem">
                    <RouterLink to="/recuperar" class="link">Solicitar un nuevo enlace de recuperación</RouterLink>
                </p>
            </div>

            <div class="form-group">
                <label for="password_nueva">Nueva contraseña</label>
                <input id="password_nueva" v-model="passwordNueva" type="password" autocomplete="new-password" required
                    :disabled="cargando || !network.isOnline" />
            </div>

            <ul class="policy-list" aria-label="Requisitos de contraseña">
                <li :class="{ ok: reglas.longitud }">
                    {{ reglas.longitud ? "✓" : "•" }} Mínimo 12 caracteres
                </li>
                <li :class="{ ok: reglas.mayuscula }">
                    {{ reglas.mayuscula ? "✓" : "•" }} Al menos una mayúscula
                    (A-Z)
                </li>
                <li :class="{ ok: reglas.minuscula }">
                    {{ reglas.minuscula ? "✓" : "•" }} Al menos una minúscula
                    (a-z)
                </li>
                <li :class="{ ok: reglas.numero }">
                    {{ reglas.numero ? "✓" : "•" }} Al menos un número (0-9)
                </li>
                <li :class="{ ok: reglas.simbolo }">
                    {{ reglas.simbolo ? "✓" : "•" }} Al menos un símbolo
                    (!@#$...)
                </li>
            </ul>

            <div class="form-group">
                <label for="password_confirmacion">Confirmar nueva contraseña</label>
                <input id="password_confirmacion" v-model="passwordConfirmacion" type="password"
                    autocomplete="new-password" required :disabled="cargando || !network.isOnline" />
                <small v-if="passwordConfirmacion && !coinciden" style="color: var(--color-error-text)">
                    Las contraseñas no coinciden.
                </small>
            </div>

            <button type="submit" class="btn btn-primary" :disabled="!puedeEnviar || cargando || !network.isOnline">
                {{ cargando ? "Guardando..." : "Guardar nueva contraseña" }}
            </button>
        </form>

        <div class="form-footer">
            <RouterLink to="/login" class="link">Volver al inicio de sesión</RouterLink>
        </div>
    </section>
</template>

<script setup>
import { mensajeDeError } from "@/utils/errores";
import { computed, ref } from "vue";
import { useRoute } from "vue-router";
import { cuentaService } from "@/services/cuentaService";
import { useNetworkStore } from "@/stores/networkStore";

const route = useRoute();
const network = useNetworkStore();

const token = computed(() => String(route.query.token || "").trim());
const passwordNueva = ref("");
const passwordConfirmacion = ref("");
const cargando = ref(false);
const exito = ref(false);
const mensajeExito = ref("");
const errorMensaje = ref("");
const esErrorDeToken = ref(false);

const reglas = computed(() => {
    const val = passwordNueva.value;
    return {
        longitud: val.length >= 12,
        mayuscula: /[A-Z]/.test(val),
        minuscula: /[a-z]/.test(val),
        numero: /\d/.test(val),
        simbolo: /[^A-Za-z0-9]/.test(val),
    };
});

const politicaCumplida = computed(() =>
    Object.values(reglas.value).every(Boolean),
);
const coinciden = computed(
    () =>
        passwordNueva.value === passwordConfirmacion.value &&
        passwordConfirmacion.value.length > 0,
);
const puedeEnviar = computed(
    () => Boolean(token.value) && politicaCumplida.value && coinciden.value,
);

async function enviar() {
    if (!puedeEnviar.value) return;

    cargando.value = true;
    errorMensaje.value = "";
    esErrorDeToken.value = false;

    try {
        const res = await cuentaService.restablecerClave({
            token: token.value,
            password_nueva: passwordNueva.value,
            password_confirmacion: passwordConfirmacion.value,
        });
        mensajeExito.value =
            res.mensaje || "Contraseña restablecida correctamente.";
        exito.value = true;
        passwordNueva.value = "";
        passwordConfirmacion.value = "";
    } catch (err) {
        const code = err.response?.data?.error_code;
        esErrorDeToken.value = [
            "ERR_TOKEN_INVALIDO",
            "ERR_TOKEN_EXPIRADO",
            "ERR_TOKEN_USADO",
        ].includes(code);
        errorMensaje.value = mensajeDeError(
            err,
            "No se pudo restablecer la contraseña. Intenta solicitar un nuevo enlace.",
        );
    } finally {
        cargando.value = false;
    }
}
</script>

<style scoped>
.view-title {
    font-size: 1.35rem;
    margin-bottom: 0.35rem;
}

.view-subtitle {
    margin-bottom: 1.25rem;
}
</style>
