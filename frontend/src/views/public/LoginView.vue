<script setup>
import { ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useAuthStore } from "@/stores/authStore";
import { iniciarSesion } from "@/services/authService";
import { destinoSeguro } from "@/utils/redirect";

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const correo = ref("");
const password = ref("");
const cargando = ref(false);
const error = ref("");

const usandoMocks = import.meta.env.VITE_USE_MOCKS === "true";

function abrirSesion(accessToken, u) {
    // Firma exacta: dos argumentos separados. El token solo vive en memoria (Pinia).
    auth.setSession(accessToken, {
        id: u.id,
        nombres: u.nombres,
        apellidos: u.apellidos,
        correo: u.correo,
        rol: u.rol, // rol principal (el de mayor prioridad); la lista completa va en u.roles
        roles: u.roles,
    });
    return router.replace(destinoSeguro(route.query.redirect));
}

async function enviar() {
    if (cargando.value) return;
    error.value = "";
    cargando.value = true;
    try {
        const data = await iniciarSesion(correo.value.trim(), password.value);
        password.value = "";
        await abrirSesion(data.access_token, data.usuario);
    } catch (e) {
        const status = e?.response?.status;
        if (!e.response) error.value = "Sin conexión con el servidor. Verifica tu red.";
        else if (status === 429) error.value = "Demasiados intentos. Espera un minuto e intenta de nuevo.";
        else error.value = e.response.data?.mensaje || "No se pudo iniciar sesión.";
    } finally {
        cargando.value = false;
    }
}

// Solo con VITE_USE_MOCKS=true (modo demo de C); no se usa contra la API real.
function entrarDemo(rol) {
    abrirSesion("mock-access-token", {
        id: rol === "ADMIN" ? "u-001" : "u-002",
        nombres: rol === "ADMIN" ? "Laura" : "Carlos",
        apellidos: rol === "ADMIN" ? "Mendoza" : "Pérez",
        correo: rol === "ADMIN" ? "laura.mendoza@campus.edu" : "carlos.perez@campus.edu",
        rol,
    });
}
</script>

<template>
    <div class="auth-card-body">
        <h2>Iniciar sesión</h2>

        <form style="display: grid; gap: 0.75rem" novalidate @submit.prevent="enviar">
            <label for="correo">Correo institucional</label>
            <input id="correo" v-model="correo" type="email" autocomplete="username" required autofocus />

            <label for="password">Contraseña</label>
            <input id="password" v-model="password" type="password" autocomplete="current-password" required />

            <p v-if="error" role="alert" style="color: #b00020; margin: 0">{{ error }}</p>

            <button class="btn btn-primary" type="submit" :disabled="cargando || !correo || !password">
                {{ cargando ? "Entrando…" : "Entrar" }}
            </button>
        </form>

        <div v-if="usandoMocks" style="display: grid; gap: 0.5rem; margin-top: 1rem">
            <button class="btn btn-primary" type="button" @click="entrarDemo('ADMIN')">
                Entrar como Admin (Demo Mock)
            </button>
            <button class="btn" type="button" @click="entrarDemo('ESTUDIANTE')">
                Entrar como Estudiante (Probar 403)
            </button>
        </div>

        <p style="margin-top: 1rem">
            <router-link to="/recuperar" class="link">¿Olvidaste tu contraseña?</router-link>
        </p>
    </div>
</template>
