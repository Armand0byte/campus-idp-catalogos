import { openDB } from "idb";
import { clearOfflineDb } from "@/services/offlineDb";

const DB_NAME = "campus-idp-offline";
const DB_VERSION = 1;

export async function getOfflineDb() {
    return openDB(DB_NAME, DB_VERSION, {
        upgrade(db) {
            if (!db.objectStoreNames.contains("catalogos")) {
                db.createObjectStore("catalogos", { keyPath: "clave" });
            }
            if (!db.objectStoreNames.contains("meta")) {
                db.createObjectStore("meta", { keyPath: "clave" });
            }
        },
    });
}

export async function guardarCatalogoOffline(clave, items, ttlHoras = 24) {
    const db = await getOfflineDb();
    const ahora = Date.now();
    await db.put("catalogos", {
        clave,
        items,
        cached_at: ahora,
        offline_expires_at: ahora + ttlHoras * 3600 * 1000,
    });
}

export async function leerCatalogoOffline(clave) {
    const db = await getOfflineDb();
    const registro = await db.get("catalogos", clave);
    if (!registro || Date.now() > registro.offline_expires_at) {
        return null;
    }
    return registro.items;
}

/** Como leerCatalogoOffline, pero también devuelve cuándo se guardó, para avisar la antigüedad de los datos. */
export async function leerCatalogoOfflineConFecha(clave) {
    const db = await getOfflineDb();
    const registro = await db.get("catalogos", clave);
    if (!registro || Date.now() > registro.offline_expires_at) {
        return null;
    }
    return { items: registro.items, guardadoEn: new Date(registro.cached_at) };
}

export async function purgarTodoLocal() {
    const db = await getOfflineDb();
    await db.clear("catalogos");
    await db.clear("meta");
    // Segundo almacén (instantáneas de services/offlineDb.js): también debe quedar vacío al cerrar sesión.
    await clearOfflineDb();
}
