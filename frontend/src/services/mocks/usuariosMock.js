// Datos ficticios con el mismo contrato que la API real (docs/openapi.yaml → Usuarios (B)).
const delay = (ms = 300) => new Promise((r) => setTimeout(r, ms));

// Igual que la migración 2026_12_09_000001_actualizar_catalogo_roles.php y GET /usuarios/roles.
const rolesDb = [
    ["ADMIN", "Administrador del IdP", "INSTITUCIONAL"],
    ["VICEDECANO", "Vicedecano", "INSTITUCIONAL"],
    ["DIRECTOR_ESCUELA", "Director de escuela", "INSTITUCIONAL"],
    ["JEFE_DEPARTAMENTO", "Jefe de departamento", "INSTITUCIONAL"],
    ["DOCENTE", "Docente", "INSTITUCIONAL"],
    ["EMPLEADO", "Empleado", "INSTITUCIONAL"],
    ["EGRESADO", "Egresado", "INSTITUCIONAL"],
    ["ESTUDIANTE", "Estudiante", "INSTITUCIONAL"],
    ["G02_ADMIN", "Administrador", "G02"],
    ["G02_ENCARGADO", "Encargado", "G02"],
    ["G04_DIRECTOR_BIBLIOTECA", "Director de biblioteca", "G04"],
    ["G04_BIBLIOTECARIO", "Bibliotecario", "G04"],
    ["G05_COLECTOR_GENERAL", "Colector general", "G05"],
    ["G05_COLECTOR", "Colector", "G05"],
    ["G06_ADMIN", "Administrador", "G06"],
    ["G06_COORDINADOR_TG", "Coordinador de trabajo de grado", "G06"],
    ["G07_ADMIN_MENSAJERIA", "Administrador de mensajería", "G07"],
    ["G08_ADMIN_SISTEMA", "Administrador del sistema", "G08"],
].map(([codigo, nombre, ambito]) => ({ codigo, nombre, ambito, descripcion: null }));

const ROLES_VALIDOS = rolesDb.map((r) => r.codigo);

const unidadesDb = [
    { id: "6f1c2a10-1111-4c1e-9a10-000000000001", codigo: "FIA", nombre: "Facultad de Ingeniería y Arquitectura" },
    { id: "6f1c2a10-1111-4c1e-9a10-000000000002", codigo: "FMA", nombre: "Facultad de Medicina" },
];

function usuario(id, codigo, nombres, apellidos, correo, roles, estado, creado_en, extra = {}) {
    return {
        id, codigo, correo, nombres, apellidos, estado, roles,
        unidad_id: null, origen: "MANUAL", creado_en,
        activado_en: estado === "ACTIVO" ? creado_en : null,
        dado_baja_en: null, motivo_baja: null,
        ...extra,
    };
}

let usuariosDb = [
    usuario("u-001", "ADM-001", "Laura", "Mendoza", "laura.mendoza@campus.edu", ["ADMIN"], "ACTIVO", "2026-01-10T09:15:00Z"),
    usuario("u-002", "DOC-104", "Carlos", "Rivas", "carlos.rivas@campus.edu", ["DOCENTE", "ESTUDIANTE"], "ACTIVO", "2026-01-14T11:30:00Z",
        { unidad_id: unidadesDb[0].id }),
    usuario("u-003", "EST-2026001", "Ana Sofía", "Hernández", "ana.hernandez@campus.edu", ["ESTUDIANTE"], "PENDIENTE", "2026-02-01T14:20:00Z",
        { origen: "REGISTRO" }),
    usuario("u-004", "EST-2026002", "Diego", "Castillo", "diego.castillo@campus.edu", ["ESTUDIANTE"], "INACTIVO", "2026-02-03T16:05:00Z",
        { dado_baja_en: "2026-03-01T10:00:00Z", motivo_baja: "Retiro voluntario" }),
];

function errorApi(status, error_code, mensaje, detalle = {}) {
    const err = new Error(mensaje);
    err.response = { status, data: { error_code, mensaje, detalle } };
    return err;
}

const normalizarRoles = (roles) => [...new Set(roles.map((r) => String(r).trim().toUpperCase()).filter(Boolean))].sort();

function buscar(id) {
    const u = usuariosDb.find((x) => x.id === id);
    if (!u) throw errorApi(404, "ERR_USUARIO_NO_ENCONTRADO", "El usuario solicitado no existe.");
    return u;
}

function validarRoles(roles) {
    const normalizados = normalizarRoles(roles || []);
    if (!normalizados.length) {
        throw errorApi(422, "ERR_VALIDACION", "El usuario debe tener al menos un rol.", { roles: ["Selecciona al menos un rol."] });
    }
    const inexistentes = normalizados.filter((r) => !ROLES_VALIDOS.includes(r));
    if (inexistentes.length) {
        throw errorApi(422, "ERR_ROL_INEXISTENTE", "Uno o más roles no existen.", { roles: [`Roles no reconocidos: ${inexistentes.join(", ")}.`] });
    }
    return normalizados;
}

function alta({ codigo, nombres, apellidos, correo, roles, unidad_id = null }, origen) {
    const correoNorm = String(correo).trim().toLowerCase();
    const codigoNorm = String(codigo).trim().toUpperCase();
    const rolesValidos = validarRoles(roles);
    if (usuariosDb.some((u) => u.correo === correoNorm)) {
        throw errorApi(409, "ERR_CORREO_DUPLICADO", "Ya existe una cuenta registrada con ese correo.", { correo: ["El correo ya está en uso."] });
    }
    if (usuariosDb.some((u) => u.codigo === codigoNorm)) {
        throw errorApi(409, "ERR_CODIGO_DUPLICADO", "Ya existe una cuenta registrada con ese código.", { codigo: ["El código ya está en uso."] });
    }
    if (unidad_id && !unidadesDb.some((f) => f.id === unidad_id)) {
        throw errorApi(422, "ERR_UNIDAD_INEXISTENTE", "La unidad académica no existe o no está activa en Catálogos.");
    }
    const nuevo = usuario(`u-${Date.now()}-${Math.floor(Math.random() * 1000)}`, codigoNorm, String(nombres).trim(),
        String(apellidos).trim(), correoNorm, rolesValidos, "PENDIENTE", new Date().toISOString(), { unidad_id, origen });
    usuariosDb.unshift(nuevo);
    return nuevo;
}

export const usuariosMock = {
    async listar({ buscar: texto = "", rol = "", estado = "", page = 1, per_page = 10 } = {}) {
        await delay();
        const q = texto.trim().toLowerCase();
        const filtrados = usuariosDb.filter((u) =>
            (!q || [u.nombres, u.apellidos, u.correo, u.codigo].some((v) => v.toLowerCase().includes(q))) &&
            (!rol || u.roles.includes(rol.toUpperCase())) &&
            (!estado || u.estado === estado),
        );
        const total = filtrados.length;
        const last_page = Math.max(1, Math.ceil(total / per_page));
        const pagina = Math.min(Math.max(1, page), last_page);
        const inicio = (pagina - 1) * per_page;
        return { data: filtrados.slice(inicio, inicio + per_page), meta: { page: pagina, per_page, total, last_page } };
    },

    async obtener(id) {
        await delay(200);
        return { ...buscar(id) };
    },

    async crear(payload) {
        await delay(350);
        return { ...alta(payload, "MANUAL") };
    },

    async actualizarRoles(id, roles) {
        await delay(300);
        const u = buscar(id);
        const nuevos = validarRoles(roles);
        const adminsActivos = usuariosDb.filter((x) => x.estado === "ACTIVO" && x.roles.includes("ADMIN"));
        if (u.roles.includes("ADMIN") && !nuevos.includes("ADMIN") && u.estado === "ACTIVO" && adminsActivos.length <= 1) {
            throw errorApi(409, "ERR_ULTIMO_ADMIN", "Debe quedar al menos un administrador activo en el sistema.");
        }
        u.roles = nuevos;
        return { ...u };
    },

    async darDeBaja(id, motivo) {
        await delay(250);
        const u = buscar(id);
        if (u.estado === "INACTIVO") throw errorApi(409, "ERR_USUARIO_INACTIVO", "El usuario ya se encuentra dado de baja.");
        Object.assign(u, { estado: "INACTIVO", dado_baja_en: new Date().toISOString(), motivo_baja: motivo || null });
        return { ...u };
    },

    async reenviarActivacion(id) {
        await delay(250);
        const u = buscar(id);
        if (u.estado !== "PENDIENTE") {
            throw errorApi(409, "ERR_USUARIO_NO_PENDIENTE", "Solo se puede reenviar la activación a cuentas en estado PENDIENTE.");
        }
        return { ...u, mensaje: "Se envió un nuevo enlace de activación; el anterior dejó de ser válido." };
    },

    async roles() {
        await delay(150);
        return rolesDb.map((r) => ({ ...r }));
    },

    async unidades() {
        await delay(150);
        return unidadesDb.map((f) => ({ ...f }));
    },

    async importarCsv(archivo) {
        await delay(500);
        const lineas = (await archivo.text()).replace(/^﻿/, "").split(/\r?\n/);
        const separador = (lineas[0].match(/;/g) || []).length > (lineas[0].match(/,/g) || []).length ? ";" : ",";
        const encabezado = lineas[0].split(separador).map((c) => c.trim().toLowerCase());
        const filas = lineas.slice(1).map((l, i) => ({ numero: i + 2, celdas: l.split(separador).map((c) => c.trim()) }))
            .filter((f) => f.celdas.join("") !== "");

        const columnaRoles = encabezado.includes("roles") ? "roles" : "rol";
        const faltantes = ["codigo", "nombres", "apellidos", "correo"].filter((c) => !encabezado.includes(c));
        if (faltantes.length || !encabezado.includes(columnaRoles) || !filas.length) {
            throw errorApi(400, "ERR_CSV_ESTRUCTURA", "El encabezado debe ser: codigo,nombres,apellidos,correo,roles y, opcionalmente, unidad_id.",
                faltantes.length ? { faltantes } : {});
        }
        const inyeccion = filas.filter((f) => f.celdas.some((c) => /^[=+\-@]/.test(c))).map((f) => f.numero);
        if (inyeccion.length) {
            throw errorApi(400, "ERR_CSV_INYECCION", "El archivo contiene celdas que empiezan con =, +, -, @ o caracteres de control. Corrígelas y vuelve a cargarlo.",
                { filas: inyeccion });
        }

        const errores = [];
        let creados = 0;
        for (const { numero, celdas } of filas) {
            const fila = Object.fromEntries(encabezado.map((c, i) => [c, celdas[i] ?? ""]));
            try {
                if (celdas.length !== encabezado.length) throw new Error(`La fila tiene ${celdas.length} columnas y el encabezado ${encabezado.length}.`);
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fila.correo)) throw new Error("El correo no tiene un formato válido.");
                alta({ ...fila, roles: fila[columnaRoles].split("|"), unidad_id: fila.unidad_id || null }, "CSV");
                creados++;
            } catch (e) {
                errores.push({ fila: numero, correo: fila.correo || "-", motivo: e.response?.data?.mensaje || e.message });
            }
        }
        return { total_filas: filas.length, creados, fallidos: errores.length, correos_encolados: creados, errores, avisos: [] };
    },
};
