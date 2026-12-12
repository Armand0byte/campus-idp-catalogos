#!/usr/bin/env node
// Comando único de pruebas: corre TODAS las suites del proyecto y resume el resultado.
//
//   npm run test:all                  # las cuatro suites
//   npm run test:all -- --detener     # se detiene en la primera que falle
//   npm run test:all -- --sin-api     # omite la prueba contra la API real
//   npm run test:all -- --solo=php,pwa
//
// Suites (ids para --solo):
//   php    API Laravel ................. composer test
//   front  Frontend (Vitest) ........... npm test            (en frontend/)
//   pwa    Build y offline mínimo ...... npm run verify:pwa  (en frontend/)
//   api    Frontend ↔ API real ......... npm run test:api    (en frontend/)
//
// La suite `api` necesita una API en marcha. Este script la levanta solo, aislada de tu entorno de desarrollo:
// BD SQLite temporal, llaves OIDC temporales, CACHE_STORE=array (sin límites de peticiones), cola síncrona y
// correo por log. No toca tu base de datos, Redis ni storage/oidc, y todo se borra al terminar.

import { spawn, spawnSync } from "node:child_process";
import { generateKeyPairSync } from "node:crypto";
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import net from "node:net";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

const RAIZ = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const FRONT = path.join(RAIZ, "frontend");

const color = process.stdout.isTTY && !process.env.NO_COLOR;
const pintar = (codigo) => (texto) => (color ? `\x1b[${codigo}m${texto}\x1b[0m` : texto);
const verde = pintar("32");
const rojo = pintar("31");
const gris = pintar("90");
const negrita = pintar("1");

// ---------------------------------------------------------------------------------------------------------------
// Argumentos
// ---------------------------------------------------------------------------------------------------------------

const IDS = ["php", "front", "pwa", "api"];
const args = process.argv.slice(2);

if (args.includes("--ayuda") || args.includes("-h") || args.includes("--help")) {
    console.log(`Uso: npm run test:all [-- opciones]

  --detener          se detiene en la primera suite que falle (por defecto corre todas)
  --sin-api          omite la suite "api" (frontend contra la API real)
  --solo=php,front   corre solo las suites indicadas (${IDS.join(", ")})
  --ayuda            muestra esta ayuda`);
    process.exit(0);
}

const detener = args.includes("--detener");
const sinApi = args.includes("--sin-api");
const soloArg = args.find((a) => a.startsWith("--solo="));
let seleccion = soloArg ? soloArg.slice("--solo=".length).split(",").map((s) => s.trim()).filter(Boolean) : [...IDS];

const desconocidas = seleccion.filter((id) => !IDS.includes(id));
if (desconocidas.length > 0) {
    console.error(rojo(`Suite desconocida: ${desconocidas.join(", ")}. Válidas: ${IDS.join(", ")}.`));
    process.exit(2);
}
if (sinApi) seleccion = seleccion.filter((id) => id !== "api");
if (seleccion.length === 0) {
    console.error(rojo("No hay suites que correr con esas opciones."));
    process.exit(2);
}

// ---------------------------------------------------------------------------------------------------------------
// Utilidades
// ---------------------------------------------------------------------------------------------------------------

/** Corre un comando heredando la salida de la terminal. Devuelve el código de salida. */
function ejecutar(comando, { cwd = RAIZ, env = {} } = {}) {
    return new Promise((resolve) => {
        const hijo = spawn(comando, { cwd, env: { ...process.env, ...env }, stdio: "inherit", shell: true });
        hijo.on("error", (err) => {
            console.error(rojo(`No se pudo ejecutar «${comando}»: ${err.message}`));
            resolve(1);
        });
        hijo.on("close", (codigo) => resolve(codigo ?? 1));
    });
}

/** Corre un comando y devuelve su salida estándar (la de error pasa a la terminal). */
function capturar(comando, { cwd = RAIZ, env = {} } = {}) {
    const r = spawnSync(comando, {
        cwd,
        env: { ...process.env, ...env },
        shell: true,
        encoding: "utf8",
        stdio: ["ignore", "pipe", "inherit"],
        maxBuffer: 16 * 1024 * 1024,
    });
    return { codigo: r.status ?? 1, salida: r.stdout ?? "" };
}

function existeComando(nombre) {
    return spawnSync(`${nombre} --version`, { shell: true, stdio: "ignore" }).status === 0;
}

function puertoLibre() {
    return new Promise((resolve, reject) => {
        const s = net.createServer();
        s.on("error", reject);
        s.listen(0, "127.0.0.1", () => {
            const { port } = s.address();
            s.close(() => resolve(port));
        });
    });
}

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

async function esperarServidor(url, hijo, limiteMs = 30000) {
    const fin = Date.now() + limiteMs;
    while (Date.now() < fin) {
        if (hijo.exitCode !== null) return false;
        try {
            await fetch(`${url}/up`, { signal: AbortSignal.timeout(2000) });
            return true; // cualquier respuesta HTTP indica que el servidor ya atiende
        } catch {
            await dormir(300);
        }
    }
    return false;
}

const segundos = (ms) => `${(ms / 1000).toFixed(1)} s`;

// ---------------------------------------------------------------------------------------------------------------
// Comprobaciones previas
// ---------------------------------------------------------------------------------------------------------------

function comprobarEntorno() {
    const problemas = [];
    const usa = (...ids) => ids.some((id) => seleccion.includes(id));

    if (usa("php", "api")) {
        if (!existeComando("php")) problemas.push("No se encuentra `php` en el PATH.");
        if (!existsSync(path.join(RAIZ, "vendor", "autoload.php"))) problemas.push("Faltan las dependencias de PHP: ejecuta `composer install`.");
        const envRuta = path.join(RAIZ, ".env");
        if (!existsSync(envRuta)) {
            problemas.push("Falta el archivo .env: copia .env.example a .env y ejecuta `php artisan key:generate`.");
        } else if (/^APP_KEY=\s*$/m.test(readFileSync(envRuta, "utf8"))) {
            problemas.push("APP_KEY está vacía en .env: ejecuta `php artisan key:generate`.");
        }
    }
    if (seleccion.includes("php") && !existeComando("composer")) problemas.push("No se encuentra `composer` en el PATH.");
    if (usa("front", "pwa", "api")) {
        if (!existeComando("npm")) problemas.push("No se encuentra `npm` en el PATH.");
        if (!existsSync(path.join(FRONT, "node_modules"))) problemas.push("Faltan las dependencias del frontend: ejecuta `npm --prefix frontend ci`.");
    }
    return problemas;
}

// ---------------------------------------------------------------------------------------------------------------
// Suite "api": frontend contra una API real levantada por este script
// ---------------------------------------------------------------------------------------------------------------

async function pruebaApiReal() {
    const tmp = mkdtempSync(path.join(os.tmpdir(), "campus-api-real-"));
    let servidor = null;
    const registro = []; // últimas líneas del servidor, por si hay que diagnosticar un fallo

    try {
        const puerto = await puertoLibre();
        const base = `http://127.0.0.1:${puerto}`;

        // Llaves OIDC temporales (RS256); así no depende de storage/oidc ni se escribe fuera de /tmp.
        const { privateKey, publicKey } = generateKeyPairSync("rsa", {
            modulusLength: 2048,
            publicKeyEncoding: { type: "spki", format: "pem" },
            privateKeyEncoding: { type: "pkcs8", format: "pem" },
        });
        const rutaPrivada = path.join(tmp, "private.pem");
        const rutaPublica = path.join(tmp, "public.pem");
        writeFileSync(rutaPrivada, privateKey);
        writeFileSync(rutaPublica, publicKey);

        const rutaBd = path.join(tmp, "api-real.sqlite");
        writeFileSync(rutaBd, "");

        // Las variables del proceso tienen prioridad sobre .env, así que esto aísla la API de tu entorno local.
        const envApi = {
            APP_ENV: "local",
            APP_URL: base,
            DB_CONNECTION: "sqlite",
            DB_DATABASE: rutaBd,
            DB_URL: "",
            CACHE_STORE: "array",
            SESSION_DRIVER: "array",
            QUEUE_CONNECTION: "sync",
            MAIL_MAILER: "log",
            NOTIFICADOR_CORREO_DRIVER: "SMTP_LOCAL",
            USUARIOS_CATALOGOS_DRIVER: "LOCAL",
            OIDC_ISSUER: base,
            OIDC_PRIVATE_KEY_PATH: rutaPrivada,
            OIDC_PUBLIC_KEY_PATH: rutaPublica,
        };

        console.log(gris("› Preparando BD temporal y datos de prueba…"));
        if ((await ejecutar("php artisan config:clear --ansi", { env: envApi })) !== 0) return 1;
        if ((await ejecutar("php artisan migrate --force --ansi", { env: envApi })) !== 0) return 1;

        const fx = capturar("php tests/Support/fixtures-api-real.php", { env: envApi });
        if (fx.codigo !== 0) {
            console.error(rojo("No se pudieron crear los datos de prueba (tests/Support/fixtures-api-real.php)."));
            return 1;
        }
        let fixtures;
        try {
            const texto = fx.salida;
            fixtures = JSON.parse(texto.slice(texto.indexOf("{"), texto.lastIndexOf("}") + 1));
        } catch {
            console.error(rojo("La salida de fixtures-api-real.php no es JSON válido:"));
            console.error(fx.salida);
            return 1;
        }
        const rutaFixtures = path.join(tmp, "fixtures.json");
        writeFileSync(rutaFixtures, JSON.stringify(fixtures));

        console.log(gris(`› Levantando la API en ${base} …`));
        servidor = spawn("php", ["-S", `127.0.0.1:${puerto}`, "-t", "public", "tests/Support/servidor-api.php"], {
            cwd: RAIZ,
            env: { ...process.env, ...envApi },
            stdio: ["ignore", "pipe", "pipe"],
        });
        const guardar = (trozo) => {
            registro.push(...trozo.toString().split(/\r?\n/).filter(Boolean));
            if (registro.length > 40) registro.splice(0, registro.length - 40);
        };
        servidor.stdout.on("data", guardar);
        servidor.stderr.on("data", guardar);
        servidor.on("error", (err) => registro.push(`Error al lanzar php: ${err.message}`));

        if (!(await esperarServidor(base, servidor))) {
            console.error(rojo("La API no respondió a tiempo. Últimas líneas del servidor:"));
            console.error(registro.join("\n"));
            return 1;
        }

        console.log(gris("› Ejecutando npm run test:api …"));
        const codigo = await ejecutar("npm run test:api", {
            cwd: FRONT,
            env: { API_REAL_URL: `${base}/api/v1`, API_REAL_FIXTURES: rutaFixtures },
        });
        if (codigo !== 0 && registro.length > 0) {
            console.error(gris("\nÚltimas líneas del servidor de la API:"));
            console.error(gris(registro.slice(-15).join("\n")));
        }
        return codigo;
    } finally {
        if (servidor && servidor.exitCode === null) servidor.kill();
        try {
            rmSync(tmp, { recursive: true, force: true });
        } catch {
            // en Windows el archivo SQLite puede tardar en liberarse; el sistema limpia /tmp después
        }
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Suites
// ---------------------------------------------------------------------------------------------------------------

const SUITES = [
    { id: "php", nombre: "API Laravel", comando: "composer test", correr: () => ejecutar("composer test") },
    { id: "front", nombre: "Frontend (Vitest)", comando: "npm test", correr: () => ejecutar("npm test", { cwd: FRONT }) },
    { id: "pwa", nombre: "PWA (build + offline mínimo)", comando: "npm run verify:pwa", correr: () => ejecutar("npm run verify:pwa", { cwd: FRONT }) },
    { id: "api", nombre: "Frontend ↔ API real", comando: "npm run test:api", correr: pruebaApiReal },
];

// ---------------------------------------------------------------------------------------------------------------
// Ejecución
// ---------------------------------------------------------------------------------------------------------------

const problemas = comprobarEntorno();
if (problemas.length > 0) {
    console.error(rojo("No se puede correr todo todavía:"));
    for (const p of problemas) console.error(`  - ${p}`);
    process.exit(2);
}

const resultados = [];
const inicioTotal = Date.now();
const aCorrer = SUITES.filter((s) => seleccion.includes(s.id));

for (const [i, suite] of aCorrer.entries()) {
    console.log(`\n${negrita(`━━ [${i + 1}/${aCorrer.length}] ${suite.nombre}`)} ${gris(`(${suite.comando})`)}\n`);
    const inicio = Date.now();
    const codigo = await suite.correr();
    resultados.push({ suite, codigo, ms: Date.now() - inicio });
    if (codigo !== 0 && detener) break;
}

const omitidas = aCorrer.filter((s) => !resultados.some((r) => r.suite.id === s.id));

console.log(`\n${negrita("━━ Resumen")}`);
for (const { suite, codigo, ms } of resultados) {
    const marca = codigo === 0 ? verde("✔ OK    ") : rojo("✖ FALLÓ ");
    console.log(`  ${marca} ${suite.nombre.padEnd(30)} ${gris(`${suite.comando.padEnd(20)} ${segundos(ms)}`)}`);
}
for (const suite of omitidas) console.log(`  ${gris(`– omitida ${suite.nombre} (--detener)`)}`);

const fallidas = resultados.filter((r) => r.codigo !== 0);
console.log(`\n  Total: ${segundos(Date.now() - inicioTotal)}\n`);

if (fallidas.length > 0 || omitidas.length > 0) {
    console.log(rojo(`✖ ${fallidas.length} suite(s) con fallos.`));
    process.exit(1);
}
console.log(verde("✔ Todas las suites pasaron."));
