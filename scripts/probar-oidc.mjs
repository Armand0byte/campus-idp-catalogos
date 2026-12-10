import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash, createPublicKey, randomBytes, verify } from 'node:crypto';
import { readFileSync } from 'node:fs';
import https from 'node:https';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const cluster = process.argv.includes('--cluster');
const origin = 'https://10.77.1.10:' + (cluster ? '8445' : '8444');
const tls = process.env.CAMPUS_TEST_TLS_DIR ?? 'C:/Nginx/nginx-1.20.2/conf/tls';
const ca = readFileSync(resolve(tls, 'catalogos-ca.crt'));
const fixtureId = randomBytes(8).toString('hex');
const client = 'grupo-08-prueba-' + fixtureId;
const email = 'oidc-' + fixtureId + '@example.test';
const password = 'Aa1!' + randomBytes(24).toString('hex');
const verifier = randomBytes(32).toString('base64url');
const state = randomBytes(24).toString('base64url');
const nonce = randomBytes(24).toString('base64url');
const db = cluster ? 'campus_cluster' : 'campus_identidad_vpn';
const envFile = process.env.CAMPUS_CLUSTER_ENV_FILE;
const compose = ['compose', '--env-file', envFile, '-p', 'campus-oidc-prueba', '-f', 'deploy/cluster/compose.yaml'];
const localEnv = {
    ...process.env,
    APP_ENV: 'identidad',
    APP_CONFIG_CACHE: resolve(root, 'deploy/identidad-vpn/laravel-config.php'),
};
let cookie;
let callback;

function run(binary, args, { input, label, env = process.env } = {}) {
    const result = spawnSync(binary, args, { cwd: root, env, input, encoding: 'utf8', windowsHide: true });
    if (result.status !== 0) throw new Error(label + ' falló (salida omitida).');
    return result.stdout;
}

function docker(...args) {
    return run('docker', [...compose, ...args], { label: 'Docker ' + args[0] });
}

function fixture(action, token) {
    const params = Buffer.from(JSON.stringify({ action, origin, db, client, email, password, callback, token })).toString('base64');
    const input = String.raw`<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$p = json_decode(base64_decode('PARAMS'), true);
$db = Illuminate\Support\Facades\DB::connection();
if (config('oidc.issuer') !== $p['origin']) exit(1);
if ($p['action'] === 'probe') {
    $request = Illuminate\Http\Request::create($p['origin'].'/api/v1/auth/me', 'GET', server: [
        'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$p['token'],
    ]);
    $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    $body = json_decode($response->getContent(), true);
    echo $response->getStatusCode().':'.($body['error_code'] ?? '');
    exit;
}
if ($db->selectOne('select current_database() as db')->db !== $p['db']) exit(1);
$db->transaction(function () use ($p) {
    if ($p['action'] === 'create') {
        App\Models\Usuario::create([
            'codigo' => $p['client'], 'nombres' => 'Piloto', 'apellidos' => 'Temporal', 'correo' => $p['email'],
            'password' => Illuminate\Support\Facades\Hash::make($p['password']), 'estado' => 'ACTIVO',
        ]);
        App\Models\OidcClient::create([
            'client_id' => $p['client'], 'nombre' => 'Piloto temporal', 'redirect_uris' => [$p['callback']],
        ]);
    } else {
        $user = App\Models\Usuario::where('correo', $p['email'])->firstOrFail();
        $events = App\Models\Bitacora::where('actor_id', $user->id)->where('accion', 'INICIO_SESION')->get();
        echo $events->map(fn ($event) => $event->datos['canal'] ?? '')->unique()->sort()->implode(',');
        App\Models\Bitacora::where('actor_id', $user->id)->delete();
        App\Models\OidcClient::where('client_id', $p['client'])->delete();
        $user->delete();
    }
});
`.replace('PARAMS', params);
    return cluster
        ? run('docker', [...compose, 'exec', '-T', 'app2', 'php'], { input, label: 'Fixture de clúster' })
        : run('php', [], { input, env: localEnv, label: 'Fixture de Identidad' });
}

function request(url, { form, token, session = false } = {}) {
    if (!url.startsWith('https://')) url = origin + url;
    return new Promise((resolve, reject) => {
        const body = form && new URLSearchParams(form).toString();
        const req = https.request(url, {
            ca, agent: false, method: form ? 'POST' : 'GET',
            headers: {
                Accept: 'application/json',
                ...(form && { 'Content-Type': 'application/x-www-form-urlencoded', 'Content-Length': Buffer.byteLength(body) }),
                ...(token && { Authorization: 'Bearer ' + token }),
                ...(session && cookie && { Cookie: cookie }),
            },
        }, res => {
            if (session) {
                const cookies = res.headers['set-cookie']?.map(value => value.split(';')[0]);
                if (cookies) cookie = cookies.join('; ');
            }
            let html = '';
            res.setEncoding('utf8');
            res.on('data', chunk => { html += chunk; });
            res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: html, json: () => JSON.parse(html) }));
        });
        req.setTimeout(12000, () => req.destroy(new Error('Tiempo de espera HTTPS agotado.')));
        req.on('error', reject);
        req.end(body);
    });
}

function authorize(extra = {}) {
    return '/oidc/authorize?' + new URLSearchParams({
        client_id: client, redirect_uri: callback, response_type: 'code', scope: 'openid profile email',
        state, nonce, code_challenge_method: 'S256',
        code_challenge: createHash('sha256').update(verifier).digest('base64url'), ...extra,
    });
}

function signIn(code) {
    return request('/oidc/token', { form: {
        grant_type: 'authorization_code', client_id: client, redirect_uri: callback, code, code_verifier: verifier,
    } });
}

async function waitReady() {
    for (let attempt = 0; attempt < 15; attempt++) {
        try { if ((await request('/ready')).status === 200) return; } catch {}
        await new Promise(resolve => setTimeout(resolve, 600));
    }
    throw new Error('El clúster no recuperó /ready.');
}

async function verifyCluster(token, apiToken) {
    const workers = new Set();
    for (let index = 0; index < 9; index++) {
        const result = await request('/oidc/userinfo', { token });
        assert.equal(result.status, 200);
        workers.add(result.headers['x-campus-node']);
    }
    assert.equal(workers.size, 3, 'No se observaron los tres nodos');

    const begin = performance.now();
    docker('stop', '-t', '1', 'app1');
    try {
        const result = await request('/oidc/userinfo', { token });
        assert.equal(result.status, 200);
        console.log('Conmutación app1 → otro nodo: ' + Math.round(performance.now() - begin) + ' ms (incluye docker stop).');
        const sso = await request(authorize({ prompt: 'none' }), { session: true });
        assert.equal(sso.status, 303);
        assert.ok(new URL(sso.headers.location).searchParams.has('code'), 'No se conservó la sesión OIDC');
        console.log('Sesión OIDC conservada al parar app1.');
    } finally {
        docker('start', 'app1');
        await waitReady();
    }

    for (const dependency of ['redis', 'postgres']) {
        docker('stop', '-t', '1', dependency);
        try {
            const result = await request('/api/v1/auth/me', { token: apiToken });
            assert.equal(result.status, 503, dependency + ' no devolvió 503');
            assert.equal(result.json().error_code, 'ERR_SERVICIO_NO_DISPONIBLE');
            const oidc = await request('/oidc/userinfo', { token });
            assert.equal(oidc.status, 503);
            assert.equal(oidc.json().error, 'temporarily_unavailable');
            assert.equal(fixture('probe', apiToken).trim(), '503:ERR_SERVICIO_NO_DISPONIBLE');
            console.log(dependency + ': API y OIDC devolvieron 503 controlado; confirmado también en Laravel.');
        } finally {
            docker('start', dependency);
            await waitReady();
        }
    }
}

async function pilot() {
    const discovery = await request('/.well-known/openid-configuration');
    assert.equal(discovery.status, 200);
    const metadata = discovery.json();
    assert.equal(metadata.issuer, origin);
    assert.equal(metadata.token_endpoint, origin + '/oidc/token');

    const auth = await request(authorize(), { session: true });
    assert.ok([302, 303].includes(auth.status));
    const login = await request('/oidc/login', { session: true });
    assert.equal(login.status, 200);
    const csrf = /name="_token"\s+value="([^"]+)"/.exec(login.body)?.[1];
    assert.ok(csrf, 'Falta CSRF en el formulario');
    const response = await request('/oidc/login', { session: true, form: { _token: csrf, correo: email, password } });
    assert.equal(response.status, 303);
    const destination = new URL(response.headers.location);
    assert.equal(destination.origin + destination.pathname, callback);
    assert.equal(destination.searchParams.get('state'), state);
    assert.equal((await request(destination.href)).status, 204);
    const code = destination.searchParams.get('code');
    assert.ok(code, 'El callback no recibió código');
    const exchanges = await Promise.all([signIn(code), signIn(code)]);
    const valid = exchanges.find(result => result.status === 200);
    assert.ok(valid, 'Ningún canje correcto');
    assert.equal(exchanges.find(result => result.status === 400)?.json().error, 'invalid_grant');
    const tokens = valid.json();

    const jwks = (await request('/.well-known/jwks.json')).json();
    const [header, payload, signature] = tokens.id_token.split('.');
    const keyId = JSON.parse(Buffer.from(header, 'base64url')).kid;
    const jwk = jwks.keys.find(key => key.kid === keyId);
    assert.ok(jwk && !jwk.d && !jwk.p && !jwk.q, 'JWKS no publica una clave pública válida');
    assert.ok(verify('RSA-SHA256', Buffer.from(header + '.' + payload),
        createPublicKey({ key: jwk, format: 'jwk' }), Buffer.from(signature, 'base64url')));
    const id = JSON.parse(Buffer.from(payload, 'base64url'));
    assert.equal(id.iss, origin);
    assert.equal(id.aud, client);
    assert.equal(id.nonce, nonce);
    const user = await request('/oidc/userinfo', { token: tokens.access_token });
    assert.equal(user.status, 200);
    assert.equal(user.json().sub, id.sub);
    console.log('Piloto HTTPS: callback real, state y nonce, un solo canje, firma JWKS y UserInfo correctos.');

    const pwa = await request('/api/v1/auth/login', { form: { correo: email, password } });
    assert.equal(pwa.status, 200);
    const pwaToken = pwa.json().access_token;
    if (cluster) await verifyCluster(tokens.access_token, pwaToken);
    const logout = await request('/api/v1/auth/logout-all', { form: {}, token: pwaToken });
    assert.equal(logout.status, 204);
    const revokedNodes = new Set();
    for (let attempt = 0; attempt < (cluster ? 9 : 1); attempt++) {
        const result = await request('/oidc/userinfo', { token: tokens.access_token });
        assert.equal(result.status, 401);
        assert.equal(result.json().error, 'invalid_token');
        revokedNodes.add(result.headers['x-campus-node']);
    }
    if (cluster) assert.equal(revokedNodes.size, 3);
    const fresh = await request('/api/v1/auth/login', { form: { correo: email, password } });
    assert.equal(fresh.status, 200);
    assert.equal((await request('/api/v1/auth/me', { token: fresh.json().access_token })).status, 200);
    console.log(cluster ? 'Revocación visible en los tres nodos; sesión PWA nueva válida.' : 'Cierre global revocó el token OIDC; sesión PWA nueva válida.');
}

async function main() {
    if (cluster && !envFile) throw new Error('Define CAMPUS_CLUSTER_ENV_FILE para el proyecto de prueba.');
    let received = false;
    const server = https.createServer({
        key: readFileSync(resolve(tls, 'catalogos.key')), cert: readFileSync(resolve(tls, 'catalogos.crt')),
    }, (req, res) => {
        const url = new URL(req.url, callback);
        received = url.pathname === '/callback' && url.searchParams.get('state') === state && url.searchParams.has('code');
        res.writeHead(received ? 204 : 400).end();
    });
    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, new URL(origin).hostname, resolve);
    });
    callback = 'https://10.77.1.10:' + server.address().port + '/callback';
    try {
        fixture('create');
        let channels;
        try {
            await pilot();
            assert.ok(received);
        } finally {
            channels = fixture('cleanup').trim();
        }
        assert.equal(channels, 'OIDC,PWA', 'Falta un canal de inicio de sesión en bitácora');
        console.log('Bitácora comprobada para OIDC y PWA.');
    } finally {
        await new Promise(resolve => server.close(resolve));
    }
}

main().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});

