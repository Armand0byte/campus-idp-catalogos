import { httpClient } from "@/services/httpClient";
import { guardarCatalogoOffline, leerCatalogoOfflineConFecha } from "@/offline/cacheDb";
import { esErrorDeRed } from "@/utils/errores";

/** Catálogos que muestra la PWA (CU-09, solo lectura): ruta de la API y columnas de la tabla. */
export const CATALOGOS = {
    facultades: { titulo: "Facultades", columnas: [["codigo", "Código"], ["nombre", "Nombre"]] },
    escuelas: { titulo: "Escuelas", columnas: [["codigo", "Código"], ["nombre", "Nombre"], ["facultad", "Facultad"]] },
    unidades: { titulo: "Unidades", columnas: [["codigo", "Código"], ["nombre", "Nombre"], ["tipo", "Tipo"]] },
    carreras: { titulo: "Carreras", columnas: [["codigo", "Código"], ["nombre", "Nombre"]] },
};

const claveCache = (tipo, pagina) => `catalogo:${tipo}:p${pagina}`;

/**
 * Una página de un catálogo. Con red la guarda para uso sin conexión (se borra al cerrar sesión, caduca a las
 * 24 h); sin red devuelve la última copia con `sinConexion: true` y la fecha en que se guardó. Otros errores
 * (401, 403, 503…) se propagan: no se esconden detrás de datos viejos.
 * @returns {{data: object[], meta: object, sinConexion: boolean, guardadoEn: Date|null}}
 */
export async function consultarCatalogo(tipo, { pagina = 1, porPagina = 25 } = {}) {
    if (!CATALOGOS[tipo]) throw new Error(`Catálogo desconocido: ${tipo}`);
    try {
        const { data } = await httpClient.get(`/catalogos/${tipo}`, { params: { pagina, por_pagina: porPagina } });
        // Guardar es un extra: si IndexedDB falla no debe impedir mostrar lo que ya llegó.
        guardarCatalogoOffline(claveCache(tipo, pagina), { data: data.data, meta: data.meta }).catch(() => {});
        return { data: data.data, meta: data.meta, sinConexion: false, guardadoEn: null };
    } catch (err) {
        if (!esErrorDeRed(err)) throw err;
        const copia = await leerCatalogoOfflineConFecha(claveCache(tipo, pagina)).catch(() => null);
        if (!copia) throw err;
        return { data: copia.items.data, meta: copia.items.meta, sinConexion: true, guardadoEn: copia.guardadoEn };
    }
}
