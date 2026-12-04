<template>
    <section class="form-container">
        <header class="page-header">
            <div>
                <h1>{{ esEdicion ? "Editar usuario" : "Nuevo usuario" }}</h1>
                <p class="muted">
                    {{
                        esEdicion
                            ? "Actualiza la información básica o el rol asignado."
                            : "Al registrar el usuario, la cuenta estara en estado PENDIENTE y se encolará su correo"
                    }}
                </p>
            </div>
            <RouterLink to="/app/usuarios" class="link">← Volver al listado</RouterLink>
        </header>

        <div class="card">
            <div v-if="error" class="alert alert-error" role="alert">
                {{ error }}
            </div>
            <div v-if="exito" class="alert alert-success" role="status">
                {{ exito }}
            </div>

            <p v-if="cargandoDatos" class="muted">
                Cargando datos del usuario...
            </p>

            <form v-else @submit.prevent="guardar" novalidate>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="codigo">Código / Carnet institucional</label>
                        <input id="codigo" v-model.trim="form.codigo" type="text" placeholder="Ej. EST-2026045" required
                            :disabled="guardando || !network.isOnline" />
                    </div>

                    <div class="form-group">
                        <label for="rol">Rol</label>
                        <select id="rol" v-model="form.rol" required :disabled="guardando || !network.isOnline">
                            <option value="ESTUDIANTE">Estudiante</option>
                            <option value="DOCENTE">Docente</option>
                            <option value="ADMIN">Administrador</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="nombres">Nombres</label>
                        <input id="nombres" v-model.trim="form.nombres" type="text" required
                            :disabled="guardando || !network.isOnline" />
                    </div>

                    <div class="form-group">
                        <label for="apellidos">Apellidos</label>
                        <input id="apellidos" v-model.trim="form.apellidos" type="text" required
                            :disabled="guardando || !network.isOnline" />
                    </div>
                </div>

                <div class="form-group">
                    <label for="correo">Correo institucional</label>
                    <input id="correo" v-model.trim="form.correo" type="email" placeholder="usuario@campus.edu" required
                        :disabled="guardando || !network.isOnline" />
                </div>

                <div class="form-actions">
                    <RouterLink to="/app/usuarios" class="btn-cancel">Cancelar</RouterLink>
                    <button type="submit" class="btn btn-primary" style="width: auto; padding-inline: 1.5rem" :disabled="!formularioValido || guardando || !network.isOnline
                        ">
                        {{
                            guardando
                                ? "Guardando..."
                                : esEdicion
                                    ? "Guardar cambios"
                                    : "Crear y enviar activación"
                        }}
                    </button>
                </div>
            </form>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { usuariosService } from "@/services/usuariosService";
import { useNetworkStore } from "@/stores/networkStore";

const route = useRoute();
const router = useRouter();
const network = useNetworkStore();

const esEdicion = computed(() => Boolean(route.params.id));
const cargandoDatos = ref(false);
const guardando = ref(false);
const error = ref("");
const exito = ref("");

const form = reactive({
    codigo: "",
    nombres: "",
    apellidos: "",
    correo: "",
    rol: "ESTUDIANTE",
});

const formularioValido = computed(() => {
    return (
        form.codigo.length >= 3 &&
        form.nombres.length >= 2 &&
        form.apellidos.length >= 2 &&
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.correo) &&
        Boolean(form.rol)
    );
});

onMounted(async () => {
    if (!esEdicion.value) return;
    cargandoDatos.value = true;
    try {
        const res = await usuariosService.obtener(route.params.id);
        const u = res.data || res;
        form.codigo = u.codigo || "";
        form.nombres = u.nombres || "";
        form.apellidos = u.apellidos || "";
        form.correo = u.correo || "";
        form.rol = u.rol || "ESTUDIANTE";
    } catch (err) {
        error.value =
            err.response?.data?.mensaje || "No se pudo cargar el usuario.";
    } finally {
        cargandoDatos.value = false;
    }
});

async function guardar() {
    if (!formularioValido.value) return;

    guardando.value = true;
    error.value = "";
    exito.value = "";

    try {
        if (esEdicion.value) {
            const res = await usuariosService.actualizar(route.params.id, {
                ...form,
            });
            exito.value = res.mensaje || "Usuario actualizado.";
        } else {
            const res = await usuariosService.crear({ ...form });
            exito.value = res.mensaje || "Usuario creado correctamente.";
            setTimeout(() => router.push({ name: "usuarios-lista" }), 900);
        }
    } catch (err) {
        error.value =
            err.response?.data?.mensaje ||
            "Ocurrió un error al guardar el usuario.";
    } finally {
        guardando.value = false;
    }
}
</script>

<style scoped>
.form-container {
    max-width: 720px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 1.25rem;
}

.card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: 0.75rem;
    padding: 1.5rem;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
}

.form-group select {
    width: 100%;
    padding: 0.65rem 0.8rem;
    border: 1px solid var(--color-border);
    border-radius: 0.5rem;
    font-size: 0.95rem;
    background: #ffffff;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 0.75rem;
    margin-top: 1.25rem;
}

.btn-cancel {
    padding: 0.65rem 1rem;
    border-radius: 0.5rem;
    border: 1px solid var(--color-border);
    color: var(--color-text);
    text-decoration: none;
    font-weight: 600;
    font-size: 0.92rem;
}

@media (max-width: 640px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
}
</style>
