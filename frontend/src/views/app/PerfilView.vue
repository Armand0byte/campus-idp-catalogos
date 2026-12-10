<template>
    <section>
        <header class="page-header">
            <h1>Mi perfil</h1>
            <p class="muted">Datos de tu cuenta institucional.</p>
        </header>

        <div v-if="!network.isOnline" class="alert alert-warn" role="status">
            Sin conexión: se muestran los datos de tu sesión actual y pueden no estar al día.
        </div>
        <div v-if="error" class="alert alert-error" role="alert">{{ error }}</div>

        <div v-if="perfil" class="card">
            <dl class="datos">
                <div>
                    <dt>Nombre</dt>
                    <dd>{{ perfil.nombres }} {{ perfil.apellidos }}</dd>
                </div>
                <div>
                    <dt>Correo institucional</dt>
                    <dd>{{ perfil.correo }}</dd>
                </div>
                <div>
                    <dt>Código</dt>
                    <dd>{{ perfil.codigo }}</dd>
                </div>
                <div>
                    <dt>Estado de la cuenta</dt>
                    <dd>{{ perfil.estado }}</dd>
                </div>
                <div>
                    <dt>Roles</dt>
                    <dd>
                        <span v-for="rol in roles" :key="rol" class="pill">{{ rol }}</span>
                        <span v-if="!roles.length" class="muted">Sin roles asignados</span>
                    </dd>
                </div>
            </dl>

            <RouterLink to="/app/seguridad/contrasena" class="link">Cambiar mi contraseña</RouterLink>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import { obtenerPerfil } from "@/services/authService";
import { useAuthStore } from "@/stores/authStore";
import { useNetworkStore } from "@/stores/networkStore";
import { mensajeDeError } from "@/utils/errores";

const auth = useAuthStore();
const network = useNetworkStore();

// Se muestra de inmediato lo que ya hay en la sesión y se refresca con GET /auth/me.
const perfil = ref(auth.usuario ? { ...auth.usuario } : null);
const error = ref("");

const roles = computed(() => {
    const u = perfil.value;
    if (Array.isArray(u?.roles)) return u.roles;
    return u?.rol ? [u.rol] : [];
});

onMounted(async () => {
    if (!network.isOnline) return;
    try {
        perfil.value = await obtenerPerfil();
    } catch (err) {
        // Un 401 ya lo gestiona el interceptor (renueva o cierra sesión).
        if (err.response?.status !== 401) {
            error.value = mensajeDeError(err, "No se pudo actualizar tu perfil.");
        }
    }
});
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
    max-width: 640px;
    display: grid;
    gap: 1.25rem;
}

.datos {
    display: grid;
    gap: 0.85rem;
}

dt {
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--color-muted);
}

dd {
    font-weight: 600;
}

.pill {
    display: inline-block;
    margin-right: 0.4rem;
    padding: 0.1rem 0.55rem;
    border-radius: 999px;
    background: #e0e7ff;
    color: #3730a3;
    font-size: 0.8rem;
}
</style>
