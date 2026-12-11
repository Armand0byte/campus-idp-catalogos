// Comprobación del "offline mínimo" de la PWA sobre el build (dist/). Uso: npm run verify:pwa
// Revisa: manifest instalable, service worker con app shell sin red, y que nada de la API se guarda en caché.
import { existsSync, readFileSync } from "node:fs";
import { join } from "node:path";

const dist = new URL("../dist/", import.meta.url).pathname;
const resultados = [];
const comprobar = (nombre, ok, detalle = "") => resultados.push({ nombre, ok, detalle });

const leer = (archivo) => (existsSync(join(dist, archivo)) ? readFileSync(join(dist, archivo), "utf8") : null);

// 1. Manifest
const crudo = leer("manifest.webmanifest");
comprobar("existe manifest.webmanifest", crudo !== null);
if (crudo) {
    const m = JSON.parse(crudo);
    comprobar("manifest: nombre, nombre corto y start_url", Boolean(m.name && m.short_name && m.start_url));
    comprobar("manifest: display standalone", m.display === "standalone", String(m.display));
    for (const tam of ["192x192", "512x512"]) {
        const icono = (m.icons || []).find((i) => i.sizes === tam && i.purpose !== "maskable");
        const existe = icono && existsSync(join(dist, icono.src.replace(/^\//, "")));
        comprobar(`manifest: icono ${tam} declarado y presente en dist/`, Boolean(existe), icono ? icono.src : "no declarado");
    }
    const maskable = (m.icons || []).find((i) => i.purpose === "maskable");
    comprobar("manifest: icono maskable declarado y presente en dist/", Boolean(maskable && existsSync(join(dist, maskable.src.replace(/^\//, "")))),
        maskable ? maskable.src : "no declarado");
    comprobar("existen favicon.ico y apple-touch-icon.png en dist/", existsSync(join(dist, "favicon.ico")) && existsSync(join(dist, "apple-touch-icon.png")));
}

// 2. Service worker
const sw = leer("sw.js");
comprobar("existe sw.js", sw !== null);
if (sw) {
    comprobar("precarga index.html (la app abre sin red)", /url:"index\.html"/.test(sw));
    comprobar("las navegaciones sin red caen en index.html", /createHandlerBoundToURL\("index\.html"\)/.test(sw));
    comprobar("las rutas /api/ no se sirven desde el shell", /denylist:\[[^\]]*\\\/api\\\//.test(sw));
    comprobar("config.json no se precarga ni se cachea", !/url:"config\.json"/.test(sw));
    const cacheaDatos = /(CacheFirst|StaleWhileRevalidate|NetworkFirst)/.test(sw);
    comprobar("ninguna respuesta de la API se guarda en Cache Storage", !cacheaDatos,
        cacheaDatos ? "hay estrategias de caché de runtime" : "");
}

let fallos = 0;
for (const r of resultados) {
    if (!r.ok) fallos++;
    console.log(`${r.ok ? "✓" : "✗"} ${r.nombre}${r.detalle && !r.ok ? `  (${r.detalle})` : ""}`);
}
console.log(fallos ? `\n${fallos} comprobación(es) fallida(s).` : "\nPWA: todo en orden.");
process.exit(fallos ? 1 : 0);
