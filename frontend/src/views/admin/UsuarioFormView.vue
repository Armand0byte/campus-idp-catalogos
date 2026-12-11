<template>
    <section class="form-container">
        <header class="page-header">
            <div>
                <h1>{{ esEdicion ? "Roles del usuario" : "Nuevo usuario" }}</h1>
                <p class="muted">
                    {{
                        esEdicion
                            ? "Un usuario puede tener varios roles. Al cambiarlos se cierran sus sesiones activas."
                            : "La cuenta se crea en estado PENDIENTE y se envía el correo de activación."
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
            <div v-if="avisoAlta" class="alert alert-warn" role="status">
                {{ avisoAlta }}
                <RouterLink to="/app/usuarios" class="link">Ir al listado</RouterLink>
            </div>

            <p v-if="cargandoDatos" class="muted">
                Cargando datos del usuario...
            </p>

            <form v-else @submit.prevent="guardar" novalidate>
                <!-- Edición (CU-07): solo los roles son modificables -->
                <dl v-if="esEdicion && usuario" class="ficha">
                    <div><dt>Código</dt><dd><code>{{ usuario.codigo }}</code></dd></div>
                    <div><dt>Estado</dt><dd>{{ usuario.estado }}</dd></div>
                    <div><dt>Nombre</dt><dd>{{ usuario.nombres }} {{ usuario.apellidos }}</dd></div>
                    <div><dt>Correo</dt><dd>{{ usuario.correo }}</dd></div>
                </dl>

                <template v-else-if="!esEdicion">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="codigo">Código / Carnet institucional</label>
                            <input id="codigo" v-model.trim="form.codigo" type="text" placeholder="Ej. EST-2026045"
                                maxlength="50" required :aria-invalid="Boolean(errores.codigo)"
                                :disabled="guardando || !network.isOnline" />
                            <small v-if="errores.codigo" class="field-error">{{ errores.codigo }}</small>
                        </div>

                        <div class="form-group">
                            <label for="unidad">Facultad (opcional)</label>
                            <select id="unidad" v-model="form.unidad_id" :disabled="guardando || !network.isOnline">
                                <option value="">Sin facultad</option>
                                <option v-for="f in unidades" :key="f.id" :value="f.id">{{ f.nombre }}</option>
                            </select>
                            <small v-if="errores.unidad_id" class="field-error">{{ errores.unidad_id }}</small>
                            <small v-else-if="avisoUnidades" class="muted">{{ avisoUnidades }}</small>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nombres">Nombres</label>
                            <input id="nombres" v-model.trim="form.nombres" type="text" maxlength="120" required
                                :aria-invalid="Boolean(errores.nombres)" :disabled="guardando || !network.isOnline" />
                            <small v-if="errores.nombres" class="field-error">{{ errores.nombres }}</small>
                        </div>

                        <div class="form-group">
                            <label for="apellidos">Apellidos</label>
                            <input id="apellidos" v-model.trim="form.apellidos" type="text" maxlength="120" required
                                :aria-invalid="Boolean(errores.apellidos)" :disabled="guardando || !network.isOnline" />
                            <small v-if="errores.apellidos" class="field-error">{{ errores.apellidos }}</small>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="correo">Correo institucional</label>
                        <input id="correo" v-model.trim="form.correo" type="email" placeholder="usuario@campus.edu"
                            maxlength="180" required :aria-invalid="Boolean(errores.correo)"
                            :disabled="guardando || !network.isOnline" />
                        <small v-if="errores.correo" class="field-error">{{ errores.correo }}</small>
                    </div>
                </template>

                <fieldset v-if="!esEdicion || usuario" class="roles-group" :disabled="guardando || !network.isOnline">
                    <legend>Roles</legend>
                    <p v-if="errorRoles" class="field-error">{{ errorRoles }}</p>
                    <p v-else-if="!gruposRoles.length" class="muted">Cargando roles...</p>
                    <div v-for="g in gruposRoles" :key="g.ambito" class="roles-ambito">
                        <span class="ambito-titulo">{{ g.titulo }}</span>
                        <div class="roles-opciones">
                            <label v-for="r in g.roles" :key="r.codigo" class="rol-opcion"
                                :title="r.descripcion || r.codigo">
                                <input v-model="form.roles" type="checkbox" :value="r.codigo" />
                                {{ r.nombre }}
                            </label>
                        </div>
                    </div>
                    <small v-if="errores.roles" class="field-error">{{ errores.roles }}</small>
                    <small v-else-if="esUsuarioActual" class="muted">
                        No puedes quitarte tu propio rol de administrador.
                    </small>
                </fieldset>

                <div class="form-actions">
                    <RouterLink to="/app/usuarios" class="btn-cancel">Cancelar</RouterLink>
                    <button type="submit" class="btn btn-primary" style="width: auto; padding-inline: 1.5rem"
                        :disabled="!formularioValido || guardando || !network.isOnline">
                        {{
                            guardando
                                ? "Guardando..."
                                : esEdicion
                                    ? "Guardar roles"
                                    : "Crear y enviar activación"
                        }}
                    </button>
                </div>
            </form>
        </div>
    </section>
</template>

<script setup>
import { mensajeDeError } from "@/utils/errores";
import { computed, onMounted, reactive, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { agruparRoles, erroresPorCampo, usuariosService } from "@/services/usuariosService";
import { useAuthStore } from "@/stores/authStore";
import { useNetworkStore } from "@/stores/networkStore";

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const network = useNetworkStore();

const esEdicion = computed(() => Boolean(route.params.id));
const esUsuarioActual = computed(() => esEdicion.value && auth.usuario?.id === route.params.id);
const cargandoDatos = ref(false);
const guardando = ref(false);
const error = ref("");
const exito = ref("");
const avisoAlta = ref("");
const errores = ref({});
const usuario = ref(null);
const unidades = ref([]);
const avisoUnidades = ref("");
const gruposRoles = ref([]);
const errorRoles = ref("");

const form = reactive({
    codigo: "",
    nombres: "",
    apellidos: "",
    correo: "",
    unidad_id: "",
    roles: ["ESTUDIANTE"],
});

const formularioValido = computed(() => {
    if (form.roles.length === 0) return false;
    if (esEdicion.value) return Boolean(usuario.value);
    return (
        /^[A-Za-z0-9][A-Za-z0-9._-]{2,49}$/.test(form.codigo) &&
        form.nombres.length >= 2 &&
        form.apellidos.length >= 2 &&
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.correo)
    );
});

async function cargarUnidades() {
    try {
        unidades.value = await usuariosService.unidades();
        if (!unidades.value.length) avisoUnidades.value = "Catálogos no tiene facultades activas.";
    } catch {
        avisoUnidades.value = "No se pudo cargar la lista de facultades; puedes crear el usuario sin facultad.";
    }
}

async function cargarUsuario() {
    cargandoDatos.value = true;
    try {
        usuario.value = await usuariosService.obtener(route.params.id);
        form.roles = [...(usuario.value.roles || [])];
    } catch (err) {
        error.value = mensajeDeError(err, "No se pudo cargar el usuario.");
    } finally {
        cargandoDatos.value = false;
    }
}

async function cargarRoles() {
    try {
        gruposRoles.value = agruparRoles(await usuariosService.roles());
    } catch {
        errorRoles.value = "No se pudo cargar la lista de roles. Recarga la página para intentarlo de nuevo.";
    }
}

onMounted(() => {
    cargarRoles();
    esEdicion.value ? cargarUsuario() : cargarUnidades();
});

async function guardar() {
    if (!formularioValido.value) return;

    guardando.value = true;
    error.value = "";
    exito.value = "";
    avisoAlta.value = "";
    errores.value = {};

    try {
        if (esEdicion.value) {
            usuario.value = await usuariosService.actualizarRoles(route.params.id, form.roles);
            form.roles = [...usuario.value.roles];
            exito.value = "Roles actualizados. Las sesiones del usuario se cerraron para aplicar el cambio.";
        } else {
            const creado = await usuariosService.crear({ ...form });
            if (creado.aviso) {
                // La cuenta existe pero el correo no salió: se queda en la pantalla para que el aviso se lea.
                avisoAlta.value = creado.aviso;
            } else {
                exito.value = `Usuario ${creado.codigo} creado en estado PENDIENTE. Se envió el correo de activación a ${creado.correo}.`;
                setTimeout(() => router.push({ name: "usuarios-lista" }), 1200);
            }
        }
    } catch (err) {
        errores.value = erroresPorCampo(err);
        error.value = mensajeDeError(err, "Ocurrió un error al guardar.");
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

.alert-warn {
    background: var(--color-warn-bg);
    color: var(--color-warn-text);
}

.alert-warn .link {
    margin-left: 0.5rem;
    font-weight: 600;
}

.field-error {
    display: block;
    margin-top: 0.3rem;
    color: #b91c1c;
    font-size: 0.82rem;
}

.ficha {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem 1rem;
    margin: 0 0 1.25rem;
}

.ficha dt {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-muted);
}

.ficha dd {
    margin: 0.15rem 0 0;
    font-weight: 600;
}

.roles-group {
    border: 1px solid var(--color-border);
    border-radius: 0.5rem;
    padding: 0.75rem 1rem;
    margin: 0.5rem 0 0;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.roles-ambito + .roles-ambito {
    border-top: 1px solid var(--color-border);
    padding-top: 0.6rem;
}

.ambito-titulo {
    display: block;
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-muted);
    margin-bottom: 0.35rem;
}

.roles-opciones {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem 1.25rem;
}

.roles-group legend {
    font-weight: 600;
    font-size: 0.9rem;
    padding: 0 0.35rem;
}

.roles-group small {
    flex-basis: 100%;
}

.rol-opcion {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.92rem;
    cursor: pointer;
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
    .form-grid,
    .ficha {
        grid-template-columns: 1fr;
    }
}
</style>
