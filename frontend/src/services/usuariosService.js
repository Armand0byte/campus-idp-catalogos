import { httpClient } from "@/services/httpClient";
import { usuariosMock } from "@/services/mocks/usuariosMock";

const USE_MOCKS = import.meta.env.VITE_USE_MOCKS === "true";

export const usuariosService = {
    async listar(params = {}) {
        if (USE_MOCKS) return usuariosMock.listar(params);
        const { data } = await httpClient.get("/usuarios", { params });
        return data;
    },

    async obtener(id) {
        if (USE_MOCKS) return usuariosMock.obtener(id);
        const { data } = await httpClient.get(`/usuarios/${id}`);
        return data;
    },

    async crear(payload) {
        if (USE_MOCKS) return usuariosMock.crear(payload);
        const { data } = await httpClient.post("/usuarios", payload);
        return data;
    },

    async actualizar(id, payload) {
        if (USE_MOCKS) return usuariosMock.actualizar(id, payload);
        const { data } = await httpClient.put(`/usuarios/${id}`, payload);
        return data;
    },

    async cambiarEstado(id, estado) {
        if (USE_MOCKS) return usuariosMock.cambiarEstado(id, estado);
        const { data } = await httpClient.patch(`/usuarios/${id}/estado`, {
            estado,
        });
        return data;
    },

    async importarCsv(archivo) {
        if (USE_MOCKS) return usuariosMock.importarCsv(archivo);
        const formData = new FormData();
        formData.append("archivo", archivo);
        const { data } = await httpClient.post(
            "/usuarios/importar-csv",
            formData,
            {
                headers: { "Content-Type": "multipart/form-data" },
            },
        );
        return data;
    },
};
