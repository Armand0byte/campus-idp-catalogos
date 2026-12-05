const delay = (ms = 300) => new Promise((r) => setTimeout(r, ms));

let usuariosDb = [
    {
        id: "u-001",
        codigo: "ADM-001",
        nombres: "Laura",
        apellidos: "Mendoza",
        correo: "laura.mendoza@campus.edu",
        rol: "ADMIN",
        estado: "ACTIVO",
        creado_en: "2026-01-10T09:15:00Z",
    },
    {
        id: "u-002",
        codigo: "DOC-104",
        nombres: "Carlos",
        apellidos: "Rivas",
        correo: "carlos.rivas@campus.edu",
        rol: "DOCENTE",
        estado: "ACTIVO",
        creado_en: "2026-01-14T11:30:00Z",
    },
    {
        id: "u-003",
        codigo: "EST-2026001",
        nombres: "Ana Sofía",
        apellidos: "Hernández",
        correo: "ana.hernandez@campus.edu",
        rol: "ESTUDIANTE",
        estado: "PENDIENTE",
        creado_en: "2026-02-01T14:20:00Z",
    },
    {
        id: "u-004",
        codigo: "EST-2026002",
        nombres: "Diego",
        apellidos: "Castillo",
        correo: "diego.castillo@campus.edu",
        rol: "ESTUDIANTE",
        estado: "INACTIVO",
        creado_en: "2026-02-03T16:05:00Z",
    },
];

function errorApi(status, errorCode, mensaje, detalle = {}) {
    const err = new Error(mensaje);
    err.response = {
        status,
        data: { error_code: errorCode, mensaje, detalle },
    };
    return err;
}

export const usuariosMock = {
    async listar({
        buscar = "",
        rol = "",
        estado = "",
        page = 1,
        per_page = 10,
    } = {}) {
        await delay();
        const q = buscar.trim().toLowerCase();

        const filtrados = usuariosDb.filter((u) => {
            const coincideTexto =
                !q ||
                u.nombres.toLowerCase().includes(q) ||
                u.apellidos.toLowerCase().includes(q) ||
                u.correo.toLowerCase().includes(q) ||
                u.codigo.toLowerCase().includes(q);

            const coincideRol = !rol || u.rol === rol;
            const coincideEstado = !estado || u.estado === estado;
            return coincideTexto && coincideRol && coincideEstado;
        });

        const total = filtrados.length;
        const last_page = Math.max(1, Math.ceil(total / per_page));
        const paginaActual = Math.min(Math.max(1, page), last_page);
        const inicio = (paginaActual - 1) * per_page;

        return {
            data: filtrados.slice(inicio, inicio + per_page),
            meta: { total, page: paginaActual, per_page, last_page },
        };
    },

    async obtener(id) {
        await delay(200);
        const usuario = usuariosDb.find((u) => u.id === id);
        if (!usuario) {
            throw errorApi(
                404,
                "ERR_USUARIO_NO_ENCONTRADO",
                "El usuario solicitado no existe.",
            );
        }
        return { data: { ...usuario } };
    },

    async crear(payload) {
        await delay(350);
        const correoNorm = payload.correo.trim().toLowerCase();
        const existe = usuariosDb.some(
            (u) => u.correo.toLowerCase() === correoNorm,
        );

        if (existe) {
            throw errorApi(
                422,
                "ERR_CORREO_DUPLICADO",
                "Ya existe una cuenta registrada con ese correo.",
                {
                    correo: ["El correo ya está en uso."],
                },
            );
        }

        const nuevo = {
            id: `u-${Date.now()}`,
            codigo: payload.codigo.trim().toUpperCase(),
            nombres: payload.nombres.trim(),
            apellidos: payload.apellidos.trim(),
            correo: correoNorm,
            rol: payload.rol,
            estado: "PENDIENTE",
            creado_en: new Date().toISOString(),
        };

        usuariosDb.unshift(nuevo);

        return {
            data: nuevo,
            mensaje:
                "Usuario creado en estado PENDIENTE. Se encoló el correo de activación.",
        };
    },

    async actualizar(id, payload) {
        await delay(300);
        const idx = usuariosDb.findIndex((u) => u.id === id);
        if (idx === -1) {
            throw errorApi(
                404,
                "ERR_USUARIO_NO_ENCONTRADO",
                "Usuario no encontrado.",
            );
        }

        const correoNorm = payload.correo.trim().toLowerCase();
        const duplicado = usuariosDb.some(
            (u) => u.id !== id && u.correo.toLowerCase() === correoNorm,
        );
        if (duplicado) {
            throw errorApi(
                422,
                "ERR_CORREO_DUPLICADO",
                "Otro usuario ya utiliza ese correo.",
            );
        }

        usuariosDb[idx] = {
            ...usuariosDb[idx],
            codigo: payload.codigo.trim().toUpperCase(),
            nombres: payload.nombres.trim(),
            apellidos: payload.apellidos.trim(),
            correo: correoNorm,
            rol: payload.rol,
        };

        return {
            data: usuariosDb[idx],
            mensaje: "Datos del usuario actualizados correctamente.",
        };
    },

    async cambiarEstado(id, nuevoEstado) {
        await delay(250);
        const usuario = usuariosDb.find((u) => u.id === id);
        if (!usuario) {
            throw errorApi(
                404,
                "ERR_USUARIO_NO_ENCONTRADO",
                "Usuario no encontrado.",
            );
        }
        usuario.estado = nuevoEstado;
        return {
            data: { ...usuario },
            mensaje: `Estado actualizado a ${nuevoEstado}.`,
        };
    },

    async importarCsv(archivo) {
        await delay(500);
        const texto = await archivo.text();
        const lineas = texto
            .split(/\r?\n/)
            .map((l) => l.trim())
            .filter(Boolean);

        if (lineas.length < 2) {
            throw errorApi(
                422,
                "ERR_CSV_VACIO",
                "El archivo CSV debe incluir encabezados y al menos una fila de datos.",
            );
        }

        const rolesValidos = new Set(["ADMIN", "DOCENTE", "ESTUDIANTE"]);
        const errores = [];
        let creados = 0;

        // Formato esperado: codigo,nombres,apellidos,correo,rol
        for (let i = 1; i < lineas.length; i++) {
            const filaNum = i + 1;
            const cols = lineas[i].split(",").map((c) => c.trim());

            if (cols.length < 5) {
                errores.push({
                    fila: filaNum,
                    correo: cols[3] || "-",
                    motivo: "Columnas incompletas (se esperan 5).",
                });
                continue;
            }

            const [codigo, nombres, apellidos, correoRaw, rolRaw] = cols;
            const correo = correoRaw.toLowerCase();
            const rol = rolRaw.toUpperCase();

            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
                errores.push({
                    fila: filaNum,
                    correo: correoRaw,
                    motivo: "Correo con formato inválido.",
                });
                continue;
            }

            if (!rolesValidos.has(rol)) {
                errores.push({
                    fila: filaNum,
                    correo,
                    motivo: `Rol no permitido: ${rolRaw}.`,
                });
                continue;
            }

            if (usuariosDb.some((u) => u.correo.toLowerCase() === correo)) {
                errores.push({
                    fila: filaNum,
                    correo,
                    motivo: "El correo ya existe en el sistema.",
                });
                continue;
            }

            usuariosDb.unshift({
                id: `u-csv-${Date.now()}-${i}`,
                codigo: codigo.toUpperCase(),
                nombres,
                apellidos,
                correo,
                rol,
                estado: "PENDIENTE",
                creado_en: new Date().toISOString(),
            });
            creados++;
        }

        return {
            procesados: lineas.length - 1,
            creados,
            fallidos: errores.length,
            errores,
            mensaje: `Importación finalizada: ${creados} creados y encolados para activación.`,
        };
    },
};
