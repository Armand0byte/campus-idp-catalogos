<template>
    <section>
        <h1 class="view-title">Recuperar contraseña</h1>
        <p class="muted view-subtitle">
            Ingresa tu correo institucional y te enviaremos un enlace de un solo
            uso para restablecer tu clave.
        </p>

        <div v-if="enviado" class="alert alert-success" role="status">
            <p>{{ mensajeRespuesta }}</p>
        </div>

        <form v-else @submit.prevent="enviar" novalidate>
            <div v-if="errorMensaje" class="alert alert-error" role="alert">
                {{ errorMensaje }}
            </div>

            <div class="form-group">
                <label for="correo">Correo institucional</label>
                <input id="correo" v-model.trim="correo" type="email" placeholder="usuario@campus.edu"
                    autocomplete="email" required :disabled="cargando || !network.isOnline" />
            </div>

            <button type="submit" class="btn btn-primary" :disabled="!correoValido || cargando || !network.isOnline">
                {{ cargando ? "Enviando..." : "Enviar enlace de recuperación" }}
            </button>
        </form>

        <div class="form-footer">
            <RouterLink to="/login" class="link">Volver al inicio de sesión</RouterLink>
        </div>
    </section>
</template>

<script setup>
import { computed, ref } from "vue";
import { cuentaService } from "@/services/cuentaService";
import { useNetworkStore } from "@/stores/networkStore";

const network = useNetworkStore();

const correo = ref("");
const cargando = ref(false);
const enviado = ref(false);
const mensajeRespuesta = ref("");
const errorMensaje = ref("");

const correoValido = computed(() =>
    /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo.value),
);

async function enviar() {
    if (!correoValido.value) return;

    cargando.value = true;
    errorMensaje.value = "";

    try {
        const res = await cuentaService.solicitarRecuperacion(correo.value);
        mensajeRespuesta.value =
            res.mensaje ||
            "Si el correo existe y está activo, recibirás instrucciones en unos minutos.";
        enviado.value = true;
    } catch (err) {
        if (err.response?.status === 429) {
            errorMensaje.value =
                "Has realizado demasiados intentos. Espera unos minutos antes de volver a intentarlo.";
        } else {
            errorMensaje.value =
                err.response?.data?.mensaje ||
                "No se pudo procesar la solicitud. Intenta nuevamente.";
        }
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
