// Demo de punta a punta: lo que ve el campus de principio a fin con las apps de otros grupos.
//   1. Registro Académico da de alta a un docente (INT-01, llave X-API-Key)   → cuenta PENDIENTE + correo
//   2. La persona abre el enlace del correo y activa su cuenta (CU-05)
//   3. Una app de OTRO grupo inicia sesión por OIDC con PKCE (code → tokens) y lee UserInfo
//   4. Esa app consulta el directorio del IdP por el `sub` (INT-05)
//   5. La persona olvida su clave (CU-03): la restablece y la sesión OIDC anterior queda revocada
//   6. Inicia sesión otra vez por OIDC con la clave nueva
//
// Requisitos: API en marcha con MAIL_MAILER=log y QUEUE_CONNECTION=sync (los enlaces se leen del log) y
//   php tests/Support/preparar-demo.php > /tmp/demo.json
//   node scripts/demo-punta-a-punta.mjs --base=http://127.0.0.1:8011 --demo=/tmp/demo.json --mail-log=storage/logs/laravel.log
// Con SESSION_SECURE_COOKIE=true usa la URL https del gateway (y NODE_EXTRA_CA_CERTS con su CA).
import assert from "node:assert/strict";
import { createHash, randomBytes } from "node:crypto";
import { readFileSync } from "node:fs";

const arg = (n) => process.argv.find((a) => a.startsWith(`--${n}=`))?.split("=").slice(1).join("=");
const base = (arg("base") ?? "http://127.0.0.1:8011").replace(/\/$/, "");
const demo = JSON.parse(readFileSync(arg("demo") ?? "/tmp/demo.json", "utf8"));
const rutaLog = arg("mail-log") ?? "storage/logs/laravel.log";

const id = randomBytes(3).toString("hex");
const persona = { codigo: `DOC-${id}`, nombres: "Docente", apellidos: "De Demostración", correo: `docente.${id}@campus.test` };
const claveInicial = "ActivadaPorEnlace#2026";
const claveNueva = "RestablecidaDemo#2026";

let cookies = "";
const guardarCookies = (res) => {
    const nuevas = res.headers.getSetCookie?.() ?? [];
    if (!nuevas.length) return;
    const jar = new Map(cookies.split("; ").filter(Boolean).map((c) => [c.split("=")[0], c]));
    for (const c of nuevas) jar.set(c.split("=")[0], c.split(";")[0]);
    cookies = [...jar.values()].join("; ");
};

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

/** Igual que `solicitar`, pero si el límite de peticiones responde 429 espera el Retry-After y reintenta. */
async function http(ruta, opciones = {}) {
    for (let intento = 0; ; intento++) {
        const r = await solicitar(ruta, opciones);
        if (r.status !== 429 || intento >= 2) return r;
        const segundos = Math.min(Number(r.headers.get("retry-after")) || 60, 70);
        console.log(`  … límite de peticiones (429): espero ${segundos} s y reintento`);
        await esperar(segundos * 1000 + 500);
    }
}

async function solicitar(ruta, { metodo, json, form, headers = {}, sesion = false } = {}) {
    const res = await fetch(ruta.startsWith("http") ? ruta : base + ruta, {
        method: metodo ?? (json || form ? "POST" : "GET"),
        redirect: "manual",
        headers: {
            Accept: "application/json",
            ...(json && { "Content-Type": "application/json" }),
            ...(form && { "Content-Type": "application/x-www-form-urlencoded" }),
            ...(sesion && cookies && { Cookie: cookies }),
            ...headers,
        },
        body: json ? JSON.stringify(json) : form ? new URLSearchParams(form).toString() : undefined,
    });
    if (sesion) guardarCookies(res);
    const texto = await res.text();
    let cuerpo = null;
    try { cuerpo = JSON.parse(texto); } catch { /* HTML u otro */ }
    return { status: res.status, headers: res.headers, texto, cuerpo };
}

/** Busca en el log el último enlace de un correo dirigido a la persona. */
function enlaceDelCorreo(ruta, patron) {
    const log = readFileSync(rutaLog, "utf8");
    const desde = log.lastIndexOf(`To: ${persona.correo}`);
    assert.ok(desde >= 0, `No hay correo para ${persona.correo} en ${rutaLog} (¿MAIL_MAILER=log y QUEUE_CONNECTION=sync?)`);
    const m = new RegExp(patron).exec(log.slice(desde));
    assert.ok(m, `El correo no trae un enlace con ${patron}`);
    return m[1];
}

// Cliente OIDC (una app de otro grupo): PKCE + state + nonce
const pkce = { verifier: randomBytes(32).toString("base64url"), state: randomBytes(16).toString("base64url"), nonce: randomBytes(16).toString("base64url") };
async function iniciarSesionOidc(correo, clave) {
    cookies = "";
    const challenge = createHash("sha256").update(pkce.verifier).digest("base64url");
    const params = new URLSearchParams({ client_id: demo.oidc.client_id, redirect_uri: demo.oidc.callback, response_type: "code", scope: "openid profile email", state: pkce.state, nonce: pkce.nonce, code_challenge_method: "S256", code_challenge: challenge });
    await http(`/oidc/authorize?${params}`, { sesion: true });
    const form = await http("/oidc/login", { sesion: true });
    const csrf = /name="_token"\s+value="([^"]+)"/.exec(form.texto)?.[1];
    assert.ok(csrf, "El formulario de login OIDC no trae CSRF");
    const login = await http("/oidc/login", { form: { _token: csrf, correo, password: clave }, sesion: true });
    assert.ok([302, 303].includes(login.status), `login OIDC respondió ${login.status}`);
    const destino = new URL(login.headers.get("location"));
    assert.equal(destino.origin + destino.pathname, demo.oidc.callback, "no volvió al callback registrado");
    assert.equal(destino.searchParams.get("state"), pkce.state, "state distinto");
    const code = destino.searchParams.get("code");
    assert.ok(code, "no hay código");
    const tok = await http("/oidc/token", { form: { grant_type: "authorization_code", client_id: demo.oidc.client_id, redirect_uri: demo.oidc.callback, code, code_verifier: pkce.verifier } });
    assert.equal(tok.status, 200, `canje de código: ${tok.status} ${tok.texto}`);
    return tok.cuerpo;
}
const decodificar = (jwt) => JSON.parse(Buffer.from(jwt.split(".")[1], "base64url").toString());

let paso = 0;
const ok = (t) => console.log(`✓ ${++paso}. ${t}`);

// 1. Registro da de alta
const alta = await http("/api/v1/integraciones/registro/usuarios", { json: { ...persona, tipo: "DOCENTE" }, headers: { "X-API-Key": demo.api_key } });
assert.equal(alta.status, 201, `alta: ${alta.status} ${alta.texto}`);
assert.equal(alta.cuerpo.data?.estado ?? alta.cuerpo.estado, "PENDIENTE");
ok(`Registro Académico crea a ${persona.correo}: cuenta PENDIENTE`);

// 2. Activación por el enlace del correo
const tokenActivacion = enlaceDelCorreo(rutaLog, "activar\\?token=([A-Za-z0-9]{64})");
const validacion = await http(`/api/v1/cuenta/validar-token?token=${tokenActivacion}&tipo=ACTIVACION`);
assert.equal(validacion.status, 200);
const activada = await http("/api/v1/cuenta/activar", { json: { token: tokenActivacion, password_nueva: claveInicial, password_confirmacion: claveInicial } });
assert.equal(activada.status, 200, `activar: ${activada.texto}`);
ok("el enlace del correo se valida y la cuenta se activa con su primera contraseña");

// 3. Inicio de sesión de una app de otro grupo (OIDC)
const t1 = await iniciarSesionOidc(persona.correo, claveInicial);
const idToken = decodificar(t1.id_token);
assert.equal(idToken.aud, demo.oidc.client_id);
assert.equal(idToken.nonce, pkce.nonce);
assert.equal(idToken.email, persona.correo);
const userinfo = await http("/oidc/userinfo", { headers: { Authorization: `Bearer ${t1.access_token}` } });
assert.equal(userinfo.status, 200);
assert.equal(userinfo.cuerpo.sub, idToken.sub);
assert.ok(JSON.stringify(userinfo.cuerpo.roles ?? userinfo.cuerpo.rol).includes("DOCENTE"), "UserInfo sin rol DOCENTE");
ok(`la app «${demo.oidc.client_id}» obtiene tokens por OIDC+PKCE; UserInfo: ${userinfo.cuerpo.name}, rol ${[].concat(userinfo.cuerpo.roles ?? userinfo.cuerpo.rol).join(",")}`);

// 4. Directorio por sub (INT-05)
const dir = await http(`/api/v1/integraciones/usuarios/${idToken.sub}`, { headers: { "X-API-Key": demo.api_key } });
assert.equal(dir.status, 200, `directorio: ${dir.status} ${dir.texto}`);
assert.equal((dir.cuerpo.data ?? dir.cuerpo).correo, persona.correo);
ok("la app encuentra a la persona en el directorio por el `sub` del token");

// 5. Recuperación de contraseña
const pedido = await http("/api/v1/cuenta/recuperar", { json: { correo: persona.correo } });
assert.equal(pedido.status, 200);
const tokenRecuperacion = enlaceDelCorreo(rutaLog, "restablecer\\?token=([A-Za-z0-9]{64})");
const rest = await http("/api/v1/cuenta/restablecer", { json: { token: tokenRecuperacion, password_nueva: claveNueva, password_confirmacion: claveNueva } });
assert.equal(rest.status, 200, `restablecer: ${rest.texto}`);
const viejo = await http("/oidc/userinfo", { headers: { Authorization: `Bearer ${t1.access_token}` } });
assert.equal(viejo.status, 401, "el token OIDC anterior debía quedar revocado");
ok("recuperar → correo → restablecer: el access token OIDC anterior queda revocado (401)");

// 6. Entra de nuevo con la clave nueva
const t2 = await iniciarSesionOidc(persona.correo, claveNueva);
const nuevo = await http("/oidc/userinfo", { headers: { Authorization: `Bearer ${t2.access_token}` } });
assert.equal(nuevo.status, 200);
assert.equal(nuevo.cuerpo.sub, idToken.sub, "debe ser la misma persona (mismo sub)");
ok("con la clave nueva la app inicia sesión otra vez; el `sub` es el mismo");

console.log("\nDemo de punta a punta: todo en orden.");
