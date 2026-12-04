<template>
    <section>
        <header class="page-header">
            <div>
                <h1>Usuarios institucionales</h1>
                <p class="muted">
                    Administra cuentas, roles y estados de acceso.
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
                @input="cargarUsuarios(1)" />

            <select v-model="filtros.rol" @change="cargarUsuarios(1)">
                <option value="">Todos los roles</option>
                <option value="ADMIN">ADMIN</option>
                <option value="DOCENTE">DOCENTE</option>
                <option value="ESTUDIANTE">ESTUDIANTE</option>
            </select>

            <select v-model="filtros.estado" @change="cargarUsuarios(1)">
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
                        <th>Rol</th>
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
                            <span class="badge badge-rol">{{ u.rol }}</span>
                        </td>
                        <td>
                            <span class="badge" :class="claseEstado(u.estado)">{{ u.estado }}</span>
                        </td>
                        <td class="col-actions">
                            <RouterLink :to="{
                                name: 'usuarios-editar',
                                params: { id: u.id },
                            }" class="action-link">
                                Editar
                            </RouterLink>
                            <button v-if="u.estado !== 'PENDIENTE'" type="button" class="action-btn" :disabled="!network.isOnline || procesandoId === u.id
                                " @click="alternarEstado(u)">
                                {{
                                    u.estado === "ACTIVO"
                                        ? "Desactivar"
                                        : "Activar"
                                }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <footer v-if="meta.last_page > 1" class="pagination">
                <span class="muted">
                    Página {{ meta.page }} de {{ meta.last_page }} ({{
                        meta.total
                    }}
                    registros)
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
    </section>
</template>

<script setup>
import { onMounted, reactive, ref } from "vue";
import { usuariosService } from "@/services/usuariosService";
import { useNetworkStore } from "@/stores/networkStore";

const network = useNetworkStore();

const usuarios = ref([]);
const meta = ref({ total: 0, page: 1, per_page: 10, last_page: 1 });
const cargando = ref(false);
const procesandoId = ref(null);
const error = ref("");
const aviso = ref("");

const filtros = reactive({
    buscar: "",
    rol: "",
    estado: "",
});

async function cargarUsuarios(page = 1) {
    cargando.value = true;
    error.value = "";
    try {
        const res = await usuariosService.listar({
            buscar: filtros.buscar,
            rol: filtros.rol,
            estado: filtros.estado,
            page,
            per_page: 10,
        });
        usuarios.value = res.data || [];
        meta.value = res.meta || {
            total: usuarios.value.length,
            page: 1,
            per_page: 10,
            last_page: 1,
        };
    } catch (err) {
        error.value =
            err.response?.data?.mensaje ||
            "No se pudo cargar la lista de usuarios.";
    } finally {
        cargando.value = false;
    }
}

async function alternarEstado(usuario) {
    const nuevoEstado = usuario.estado === "ACTIVO" ? "INACTIVO" : "ACTIVO";
    procesandoId.value = usuario.id;
    error.value = "";
    aviso.value = "";

    try {
        const res = await usuariosService.cambiarEstado(
            usuario.id,
            nuevoEstado,
        );
        usuario.estado = nuevoEstado;
        aviso.value = res.mensaje || `Usuario actualizado a ${nuevoEstado}.`;
    } catch (err) {
        error.value =
            err.response?.data?.mensaje ||
            "No se pudo cambiar el estado del usuario.";
    } finally {
        procesandoId.value = null;
    }
}

function claseEstado(estado) {
    if (estado === "ACTIVO") return "badge-activo";
    if (estado === "PENDIENTE") return "badge-pendiente";
    return "badge-inactivo";
}

onMounted(() => cargarUsuarios(1));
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

@media (max-width: 720px) {
    .filters-bar {
        grid-template-columns: 1fr;
    }
}
</style>
