import { httpClient } from "@/services/httpClient";
import { usuariosMock } from "@/services/mocks/usuariosMock";

const USE_MOCKS = import.meta.env.VITE_USE_MOCKS === "true";

/** Roles del IdP de mayor a menor privilegio (igual que Rol::JERARQUIA en el backend). */
export const ROLES = [
    { codigo: "ADMIN", nombre: "Administrador" },
    { codigo: "SOPORTE", nombre: "Soporte técnico" },
    { codigo: "DOCENTE", nombre: "Docente" },
    { codigo: "ESTUDIANTE", nombre: "Estudiante" },
];

/**
 * Errores por campo de una respuesta 422 (`detalle` del contrato) en el formato { campo: "mensaje" }.
 * Los errores de `roles.0`, `roles.1`... se agrupan en `roles`.
 */
export function erroresPorCampo(err) {
    const detalle = err?.response?.data?.detalle || {};
    const errores = {};
    for (const [campo, mensajes] of Object.entries(detalle)) {
        const clave = campo.split(".")[0];
        if (!errores[clave] && Array.isArray(mensajes) && mensajes.length) {
            errores[clave] = mensajes[0];
        }
    }
    return errores;
}

/**
 * Gestión de usuarios (Estudiante B). Contrato: docs/openapi.yaml, sección "Usuarios (B)".
 * Las respuestas de un usuario llegan sin envoltura `data` (UsuarioResumen).
 */
export const usuariosService = {
    /** GET /usuarios → { data: UsuarioResumen[], meta: { page, per_page, total, last_page } } */
    async listar({ buscar = "", rol = "", estado = "", page = 1, per_page = 10 } = {}) {
        if (USE_MOCKS) return usuariosMock.listar({ buscar, rol, estado, page, per_page });
        const params = { page, per_page };
        if (buscar.trim()) params.buscar = buscar.trim();
        if (rol) params.rol = rol;
        if (estado) params.estado = estado;
        const { data } = await httpClient.get("/usuarios", { params });
        return data;
    },

    /** GET /usuarios/{id} → UsuarioResumen */
    async obtener(id) {
        if (USE_MOCKS) return usuariosMock.obtener(id);
        const { data } = await httpClient.get(`/usuarios/${encodeURIComponent(id)}`);
        return data;
    },

    /**
     * CU-04. POST /usuarios { codigo, nombres, apellidos, correo, roles[], unidad_id? } → 201 UsuarioResumen.
     * Si el correo de activación no salió, la respuesta trae además `aviso` (la cuenta sí se creó).
     */
    async crear({ codigo, nombres, apellidos, correo, roles, unidad_id = null }) {
        const payload = { codigo, nombres, apellidos, correo, roles, unidad_id: unidad_id || null };
        if (USE_MOCKS) return usuariosMock.crear(payload);
        const { data } = await httpClient.post("/usuarios", payload);
        return data;
    },

    /** CU-07. PATCH /usuarios/{id}/roles { roles[] } → UsuarioResumen */
    async actualizarRoles(id, roles) {
        if (USE_MOCKS) return usuariosMock.actualizarRoles(id, roles);
        const { data } = await httpClient.patch(`/usuarios/${encodeURIComponent(id)}/roles`, { roles });
        return data;
    },

    /** CU-06. POST /usuarios/{id}/baja { motivo? } → UsuarioResumen (INACTIVO) */
    async darDeBaja(id, motivo = "") {
        const cuerpo = motivo.trim() ? { motivo: motivo.trim() } : {};
        if (USE_MOCKS) return usuariosMock.darDeBaja(id, cuerpo.motivo);
        const { data } = await httpClient.post(`/usuarios/${encodeURIComponent(id)}/baja`, cuerpo);
        return data;
    },

    /** CU-04. POST /usuarios/{id}/activacion → UsuarioResumen + mensaje (solo cuentas PENDIENTE) */
    async reenviarActivacion(id) {
        if (USE_MOCKS) return usuariosMock.reenviarActivacion(id);
        const { data } = await httpClient.post(`/usuarios/${encodeURIComponent(id)}/activacion`);
        return data;
    },

    /** INT-04. GET /usuarios/unidades → [{ id, codigo, nombre }] (facultades activas) */
    async unidades() {
        if (USE_MOCKS) return usuariosMock.unidades();
        const { data } = await httpClient.get("/usuarios/unidades");
        return data.data || [];
    },

    /**
     * CU-04 masivo. POST /usuarios/importaciones (multipart, campo `archivo`)
     * → { total_filas, creados, fallidos, correos_encolados, errores[], avisos[] }
     */
    async importarCsv(archivo) {
        if (USE_MOCKS) return usuariosMock.importarCsv(archivo);
        const formData = new FormData();
        formData.append("archivo", archivo);
        const { data } = await httpClient.post("/usuarios/importaciones", formData, {
            timeout: 300000, // una carga grande se procesa fila por fila en la misma petición
        });
        return data;
    },
};
