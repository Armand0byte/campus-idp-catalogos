<template>
    <section>
        <header class="page-header">
            <div>
                <h1>Usuarios institucionales</h1>
                <p class="muted">
                    Administra cuentas, roles y bajas.
                </p>
            </div>
            <div class="header-actions">
                <RouterLink to="/app/usuarios/importar" class="btn-secondary" :class="{ disabled: !network.isOnline }">
                    Importar CSV
                </RouterLink>
                <RouterLink to="/app/usuarios/nuevo" class="btn-inline-primary"
                    :class="{ disabled: !network.isOnline }">
                    + Nuevo usuario
                </RouterLink>
            </div>
        </header>

        <div class="card filters-bar">
            <input v-model="filtros.buscar" type="search" placeholder="Buscar por nombre, correo o código..."
                aria-label="Buscar usuarios" maxlength="100" />

            <select v-model="filtros.rol" aria-label="Filtrar por rol" @change="cargarUsuarios(1)">
                <option value="">Todos los roles</option>
                <optgroup v-for="g in gruposRoles" :key="g.ambito" :label="g.titulo">
                    <option v-for="r in g.roles" :key="r.codigo" :value="r.codigo">{{ r.nombre }}</option>
                </optgroup>
            </select>

            <select v-model="filtros.estado" aria-label="Filtrar por estado" @change="cargarUsuarios(1)">
                <option value="">Todos los estados</option>
                <option value="ACTIVO">ACTIVO</option>
                <option value="PENDIENTE">PENDIENTE</option>
                <option value="INACTIVO">INACTIVO</option>
            </select>
        </div>

        <div v-if="error" class="alert alert-error" role="alert">
            {{ error }}
        </div>
        <div v-if="aviso" class="alert alert-success" role="status">
            {{ aviso }}
        </div>

        <div class="card table-wrapper">
            <p v-if="cargando" class="empty-state">Cargando usuarios...</p>
            <p v-else-if="usuarios.length === 0" class="empty-state">
                No se encontraron usuarios con los filtros actuales.
            </p>

            <table v-else class="data-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Usuario</th>
                        <th>Roles</th>
                        <th>Estado</th>
                        <th class="col-actions">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in usuarios" :key="u.id">
                        <td>
                            <code>{{ u.codigo }}</code>
                        </td>
                        <td>
                            <div class="cell-user">
                                <strong>{{ u.nombres }} {{ u.apellidos }}</strong>
                                <span class="muted">{{ u.correo }}</span>
                            </div>
                        </td>
                        <td>
                            <span v-for="rol in u.roles" :key="rol" class="badge badge-rol">{{ rol }}</span>
                        </td>
                        <td>
                            <span class="badge" :class="claseEstado(u.estado)"
                                :title="u.estado === 'INACTIVO' && u.motivo_baja ? `Motivo: ${u.motivo_baja}` : null">
                                {{ u.estado }}
                            </span>
                        </td>
                        <td class="col-actions">
                            <template v-if="u.estado !== 'INACTIVO'">
                                <RouterLink :to="{ name: 'usuarios-editar', params: { id: u.id } }"
                                    class="action-link">
                                    Roles
                                </RouterLink>
                                <button v-if="u.estado === 'PENDIENTE'" type="button" class="action-btn action-reenviar"
                                    :disabled="!network.isOnline || reenviandoId === u.id" @click="reenviar(u)">
                                    {{ reenviandoId === u.id ? "Enviando..." : "Reenviar activación" }}
                                </button>
                                <button v-if="u.id !== usuarioActualId" type="button" class="action-btn action-danger"
                                    :disabled="!network.isOnline" @click="abrirBaja(u)">
                                    Dar de baja
                                </button>
                            </template>
                            <span v-else class="muted">Dado de baja</span>
                        </td>
                    </tr>
                </tbody>
            </table>

            <footer v-if="meta.last_page > 1" class="pagination">
                <span class="muted">
                    Página {{ meta.page }} de {{ meta.last_page }} ({{ meta.total }} registros)
                </span>
                <div class="pagination-btns">
                    <button type="button" class="btn-secondary" :disabled="meta.page <= 1"
                        @click="cargarUsuarios(meta.page - 1)">
                        Anterior
                    </button>
                    <button type="button" class="btn-secondary" :disabled="meta.page >= meta.last_page"
                        @click="cargarUsuarios(meta.page + 1)">
                        Siguiente
                    </button>
                </div>
            </footer>
        </div>

        <!-- CU-06: confirmación de baja con motivo opcional -->
        <ConfirmModal :abierto="Boolean(enBaja)" titulo="Dar de baja"
            :mensaje="enBaja ? `La cuenta de ${enBaja.nombres} ${enBaja.apellidos} pasará a INACTIVO y se cerrarán sus sesiones. Esta acción no se puede deshacer desde aquí.` : ''"
            texto-confirmar="Dar de baja" :cargando="procesando" @cancelar="cerrarBaja" @confirmar="confirmarBaja">
            <label class="motivo-label" for="motivo-baja">Motivo (opcional)</label>
            <textarea id="motivo-baja" v-model="motivoBaja" rows="3" maxlength="500"
                placeholder="Ej. Egresado, retiro voluntario..." :disabled="procesando"></textarea>
        </ConfirmModal>
    </section>
</template>

<script setup>
import { mensajeDeError } from "@/utils/errores";
import { computed, onMounted, reactive, ref, watch } from "vue";
import ConfirmModal from "@/components/ConfirmModal.vue";
import { agruparRoles, usuariosService } from "@/services/usuariosService";
import { useAuthStore } from "@/stores/authStore";
import { useNetworkStore } from "@/stores/networkStore";

const network = useNetworkStore();
const auth = useAuthStore();
const usuarioActualId = computed(() => auth.usuario?.id ?? null);

const usuarios = ref([]);
const meta = ref({ total: 0, page: 1, per_page: 10, last_page: 1 });
const cargando = ref(false);
const error = ref("");
const aviso = ref("");
const gruposRoles = ref([]);

const filtros = reactive({
    buscar: "",
    rol: "",
    estado: "",
});

let ultimaConsulta = 0;

async function cargarUsuarios(page = 1) {
    const consulta = ++ultimaConsulta;
    cargando.value = true;
    error.value = "";
    try {
        const res = await usuariosService.listar({ ...filtros, page, per_page: 10 });
        if (consulta !== ultimaConsulta) return; // llegó una respuesta más nueva
        usuarios.value = res.data || [];
        meta.value = res.meta || { total: usuarios.value.length, page: 1, per_page: 10, last_page: 1 };
    } catch (err) {
        if (consulta !== ultimaConsulta) return;
        error.value = mensajeDeError(err, "No se pudo cargar la lista de usuarios.");
    } finally {
        if (consulta === ultimaConsulta) cargando.value = false;
    }
}

// La búsqueda espera a que el usuario deje de escribir para no consultar en cada tecla.
let temporizador = null;
watch(() => filtros.buscar, () => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => cargarUsuarios(1), 350);
});

// ---------- CU-04 Reenviar activación ----------
const reenviandoId = ref(null);

async function reenviar(usuario) {
    reenviandoId.value = usuario.id;
    error.value = "";
    aviso.value = "";
    try {
        const res = await usuariosService.reenviarActivacion(usuario.id);
        aviso.value = `${res.mensaje || "Se envió un nuevo enlace de activación."} (${usuario.correo})`;
    } catch (err) {
        error.value = mensajeDeError(err, "No se pudo reenviar la activación.");
    } finally {
        reenviandoId.value = null;
    }
}

// ---------- CU-06 Baja ----------
const enBaja = ref(null);
const motivoBaja = ref("");
const procesando = ref(false);

function abrirBaja(usuario) {
    enBaja.value = usuario;
    motivoBaja.value = "";
    aviso.value = "";
    error.value = "";
}

function cerrarBaja() {
    if (!procesando.value) enBaja.value = null;
}

async function confirmarBaja() {
    const usuario = enBaja.value;
    procesando.value = true;
    try {
        const actualizado = await usuariosService.darDeBaja(usuario.id, motivoBaja.value);
        Object.assign(usuario, actualizado);
        aviso.value = `${usuario.nombres} ${usuario.apellidos} fue dado de baja.`;
        enBaja.value = null;
    } catch (err) {
        error.value = mensajeDeError(err, "No se pudo dar de baja al usuario.");
        enBaja.value = null;
    } finally {
        procesando.value = false;
    }
}

function claseEstado(estado) {
    if (estado === "ACTIVO") return "badge-activo";
    if (estado === "PENDIENTE") return "badge-pendiente";
    return "badge-inactivo";
}

onMounted(() => {
    cargarUsuarios(1);
    // Si falla, el filtro queda solo con "Todos los roles"; la lista funciona igual.
    usuariosService.roles().then((roles) => (gruposRoles.value = agruparRoles(roles))).catch(() => {});
});
</script>

<style scoped>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 1.25rem;
    flex-wrap: wrap;
}

.header-actions {
    display: flex;
    gap: 0.65rem;
}

.card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: 0.75rem;
    padding: 1rem 1.25rem;
    margin-bottom: 1rem;
}

.filters-bar {
    display: grid;
    grid-template-columns: 1fr 180px 180px;
    gap: 0.75rem;
}

.filters-bar input,
.filters-bar select {
    padding: 0.55rem 0.75rem;
    border: 1px solid var(--color-border);
    border-radius: 0.45rem;
    font-size: 0.9rem;
    background: #ffffff;
}

.table-wrapper {
    padding: 0;
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.92rem;
}

.data-table th,
.data-table td {
    text-align: left;
    padding: 0.85rem 1rem;
    border-bottom: 1px solid #e2e8f0;
}

.data-table th {
    background: #f8fafc;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-muted);
}

.cell-user {
    display: flex;
    flex-direction: column;
}

.col-actions {
    text-align: right;
    white-space: nowrap;
}

.action-link {
    color: var(--color-primary);
    text-decoration: none;
    font-weight: 600;
    margin-right: 0.85rem;
}

.action-btn {
    background: none;
    border: none;
    color: var(--color-muted);
    font-weight: 600;
    cursor: pointer;
}

.action-btn:hover:not(:disabled) {
    color: var(--color-text);
    text-decoration: underline;
}

.action-danger:hover:not(:disabled) {
    color: #b91c1c;
}

.action-reenviar {
    margin-right: 0.85rem;
}

.action-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.badge {
    display: inline-block;
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
}

.badge-rol {
    background: #e0e7ff;
    color: #3730a3;
    margin: 0 0.25rem 0.25rem 0;
}

.badge-activo {
    background: var(--color-success-bg);
    color: var(--color-success-text);
}

.badge-pendiente {
    background: var(--color-warn-bg);
    color: var(--color-warn-text);
}

.badge-inactivo {
    background: #f1f5f9;
    color: #475569;
}

.btn-inline-primary,
.btn-secondary {
    display: inline-flex;
    align-items: center;
    padding: 0.55rem 0.95rem;
    border-radius: 0.45rem;
    font-size: 0.9rem;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.btn-inline-primary {
    background: var(--color-primary);
    color: #ffffff;
    border: none;
}

.btn-secondary {
    background: #ffffff;
    color: var(--color-text);
    border: 1px solid var(--color-border);
}

.disabled {
    pointer-events: none;
    opacity: 0.55;
}

.empty-state {
    padding: 2rem;
    text-align: center;
    color: var(--color-muted);
}

.pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.85rem 1rem;
}

.pagination-btns {
    display: flex;
    gap: 0.5rem;
}

.motivo-label {
    display: block;
    font-size: 0.85rem;
    font-weight: 600;
    margin-top: 0.75rem;
}

textarea {
    width: 100%;
    margin-top: 0.35rem;
    padding: 0.55rem 0.7rem;
    border: 1px solid var(--color-border);
    border-radius: 0.45rem;
    font: inherit;
    resize: vertical;
}

@media (max-width: 720px) {
    .filters-bar {
        grid-template-columns: 1fr;
    }
}
</style>
