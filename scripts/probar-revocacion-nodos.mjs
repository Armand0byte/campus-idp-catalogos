// Comprueba que restablecer o cambiar la contraseña revoca las sesiones en TODOS los nodos (PNF-06).
// Usa solo HTTP; sirve para dos servidores locales que comparten BD y Redis o para el clúster de deploy/cluster.
//
//   php tests/Support/fixtures-api-real.php > /tmp/fixtures.json        (en la BD de los nodos)
//   node scripts/probar-revocacion-nodos.mjs --nodos=http://127.0.0.1:8011,http://127.0.0.1:8012 --fixtures=/tmp/fixtures.json
//
// Con el gateway del clúster pasa la misma URL varias veces (--nodos=https://host,https://host,https://host);
// el balanceador reparte y el script informa qué nodos respondieron (cabecera X-Campus-Node, si existe).
// Para un gateway con certificado propio exporta NODE_EXTRA_CA_CERTS con la CA.
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const arg = (nombre) => process.argv.find((a) => a.startsWith(`--${nombre}=`))?.split("=").slice(1).join("=");
const nodos = (arg("nodos") ?? "").split(",").filter(Boolean).map((u) => u.replace(/\/$/, ""));
const rutaFixtures = arg("fixtures");
if (nodos.length < 2 || !rutaFixtures) {
    console.error("Uso: node scripts/probar-revocacion-nodos.mjs --nodos=<url1>,<url2>[,...] --fixtures=<archivo.json>");
    process.exit(2);
}
const fx = JSON.parse(readFileSync(rutaFixtures, "utf8"));
const vistos = new Set();
let n = 0;
const siguiente = () => nodos[n++ % nodos.length];

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

/** Si el límite de peticiones responde 429 espera el Retry-After y reintenta (hasta 2 veces). */
async function api(ruta, opciones = {}) {
    for (let intento = 0; ; intento++) {
        const r = await solicitar(ruta, opciones);
        if (r.status !== 429 || intento >= 2) return r;
        console.log(`  … límite de peticiones (429): espero ${Math.min(r.espera, 70)} s y reintento`);
        await esperar(Math.min(r.espera, 70) * 1000 + 500);
    }
}

async function solicitar(ruta, { metodo = "GET", cuerpo, token, nodo } = {}) {
    const base = nodo ?? siguiente();
    const res = await fetch(`${base}/api/v1${ruta}`, {
        method: metodo,
        headers: { Accept: "application/json", ...(cuerpo && { "Content-Type": "application/json" }), ...(token && { Authorization: `Bearer ${token}` }) },
        body: cuerpo ? JSON.stringify(cuerpo) : undefined,
    });
    const id = res.headers.get("x-campus-node");
    if (id) vistos.add(id);
    const texto = await res.text();
    let json = null;
    try { json = JSON.parse(texto); } catch { /* sin cuerpo JSON */ }
    return { status: res.status, json, espera: Number(res.headers.get("retry-after")) || 60 };
}

const login = async (correo, clave, nodo) => {
    const r = await api("/auth/login", { metodo: "POST", cuerpo: { correo, password: clave }, nodo });
    assert.equal(r.status, 200, `login de ${correo} falló: ${r.status}`);
    return r.json.access_token;
};
/** Verifica el token contra cada nodo por separado. */
async function estadoEnTodos(token) {
    return Promise.all(nodos.map(async (nodo) => (await api("/auth/me", { token, nodo })).status));
}
const todos = (estados, esperado) => estados.every((e) => e === esperado);

let pasos = 0;
const ok = (txt) => console.log(`✓ ${++pasos}. ${txt}`);

// ---- Restablecer contraseña (CU-03) ----
const { restablece, clave } = fx;
const sesionA = await login(restablece.correo, clave, nodos[0]);
const sesionB = await login(restablece.correo, clave, nodos[1]);
assert.ok(todos(await estadoEnTodos(sesionA), 200) && todos(await estadoEnTodos(sesionB), 200));
ok(`dos sesiones abiertas (en ${nodos[0]} y ${nodos[1]}) valen en los ${nodos.length} nodos`);

const nueva = "Restablecida#2026x";
const rest = await api("/cuenta/restablecer", { metodo: "POST", nodo: nodos[1], cuerpo: { token: restablece.token, password_nueva: nueva, password_confirmacion: nueva } });
assert.equal(rest.status, 200, `restablecer: ${rest.status} ${JSON.stringify(rest.json)}`);
ok(`contraseña restablecida desde ${nodos[1]}`);

for (const [nombre, token] of [["la sesión abierta en el nodo 1", sesionA], ["la sesión abierta en el nodo 2", sesionB]]) {
    const estados = await estadoEnTodos(token);
    assert.ok(todos(estados, 401), `${nombre} sigue válida en algún nodo: ${estados}`);
}
ok("ambas sesiones anteriores quedan revocadas en todos los nodos (401)");

assert.equal((await api("/auth/login", { metodo: "POST", nodo: nodos[0], cuerpo: { correo: restablece.correo, password: clave } })).status, 401);
const nueva1 = await login(restablece.correo, nueva, nodos[0]);
assert.ok(todos(await estadoEnTodos(nueva1), 200));
ok("la clave vieja ya no entra y la sesión nueva vale en todos los nodos");

// ---- Cambiar contraseña estando autenticado (CU-02): cierra las demás sesiones ----
const otra = await login(restablece.correo, nueva, nodos[1]);
const cambio = "CambiadaDespues#2026";
const c = await api("/auth/cambiar-clave", { metodo: "POST", token: nueva1, nodo: nodos[0], cuerpo: { password_actual: nueva, password_nueva: cambio, password_confirmacion: cambio } });
assert.equal(c.status, 200, `cambiar-clave: ${c.status} ${JSON.stringify(c.json)}`);
ok(`contraseña cambiada desde ${nodos[0]}`);

assert.ok(todos(await estadoEnTodos(otra), 401), "la otra sesión sigue válida en algún nodo");
assert.ok(todos(await estadoEnTodos(c.json.access_token), 200), "la sesión que cambió la clave debe seguir válida");
ok("la otra sesión se revoca en todos los nodos y la que hizo el cambio sigue válida");

console.log(`\nNodos que respondieron (X-Campus-Node): ${vistos.size ? [...vistos].join(", ") : "sin cabecera (servidores locales)"}`);
console.log("Revocación entre nodos: todo en orden.");
