// Prueba de integración: usa los servicios REALES del frontend contra una API real (sin mocks).
// No corre en `npm test` salvo que existan las dos variables; sirve para comprobar el contrato antes de entregar.
//
//   1. php artisan migrate --force && php tests/Support/fixtures-api-real.php > /tmp/fixtures.json
//   2. Levanta la API con CACHE_STORE=array en su .env (QUEUE_CONNECTION=sync o con worker) y
//      php artisan serve --host=127.0.0.1 --port=8010
//      El array evita los límites de peticiones: esta prueba hace 8 inicios de sesión seguidos y el límite
//      de login es 5 por minuto por IP, así que con Redis activo la prueba toparía con el 429.
//   3. API_REAL_URL=http://127.0.0.1:8010/api/v1 API_REAL_FIXTURES=/tmp/fixtures.json npm run test:api
import { readFileSync } from "node:fs";
import { beforeAll, describe, expect, it, vi } from "vitest";
import axios from "axios";
import { createPinia, setActivePinia } from "pinia";

// El router real necesita un navegador; aquí solo importa que el interceptor pueda llamarlo.
vi.mock("@/router", () => ({
    default: { currentRoute: { value: { path: "/", fullPath: "/" } }, replace: vi.fn() },
}));

import { getRuntimeConfig } from "@/config/runtimeConfig";
import { cambiarClave, cerrarTodasLasSesiones, iniciarSesion, listarSesiones, obtenerPerfil } from "@/services/authService";
import { consultarCatalogo } from "@/services/catalogosService";
import { cuentaService } from "@/services/cuentaService";
import { usuariosService } from "@/services/usuariosService";
import { useAuthStore } from "@/stores/authStore";
import { codigoDeError, mensajeDeError } from "@/utils/errores";

const URL_API = process.env.API_REAL_URL;
const RUTA_FIXTURES = process.env.API_REAL_FIXTURES;
const hay = Boolean(URL_API && RUTA_FIXTURES);

/** GET /auth/me con un token dado, sin el interceptor de renovación de sesión. */
function obtenerPerfilConToken(token) {
    return axios.get(`${getRuntimeConfig().apiBaseUrl}/auth/me`, { headers: { Authorization: `Bearer ${token}`, Accept: "application/json" } });
}

/** Ejecuta una llamada que debe fallar y devuelve el error de axios. */
async function falla(promesa) {
    try {
        await promesa;
    } catch (err) {
        return err;
    }
    throw new Error("Se esperaba un error HTTP y la llamada tuvo éxito.");
}

describe.skipIf(!hay)("frontend ↔ API real (sin mocks)", () => {
    let fx;
    let auth;

    const entrar = async (correo, clave = fx.clave) => {
        const data = await iniciarSesion(correo, clave);
        auth.setSession(data.access_token, data.usuario);
        return data;
    };

    beforeAll(() => {
        vi.stubGlobal("localStorage", { removeItem() {}, setItem() {}, getItem: () => null });
        setActivePinia(createPinia());
        auth = useAuthStore();
        getRuntimeConfig().apiBaseUrl = URL_API;
        fx = JSON.parse(readFileSync(RUTA_FIXTURES, "utf8"));
    });

    it("login con clave incorrecta: 401 con código y mensaje legible", async () => {
        const err = await falla(iniciarSesion(fx.admin.correo, "mala"));
        expect(err.response.status).toBe(401);
        expect(codigoDeError(err)).toBe("ERR_CREDENCIALES_INVALIDAS");
        expect(mensajeDeError(err)).not.toMatch(/axios|status code/i);
    });

    it("login correcto devuelve token y usuario; el perfil coincide", async () => {
        const data = await entrar(fx.admin.correo);
        expect(data.access_token).toBeTruthy();
        expect(data.usuario.roles).toContain("ADMIN");

        const perfil = await obtenerPerfil();
        expect(perfil.correo).toBe(fx.admin.correo);
        expect(perfil.estado).toBe("ACTIVO");
    });

    it("lista usuarios, roles y unidades con la forma que espera la PWA", async () => {
        const lista = await usuariosService.listar({ per_page: 5 });
        expect(Array.isArray(lista.data)).toBe(true);
        expect(lista.meta).toMatchObject({ page: 1, per_page: 5 });
        expect(lista.meta.total).toBeGreaterThanOrEqual(5);

        const roles = await usuariosService.roles();
        expect(roles.find((r) => r.codigo === "ADMIN")).toMatchObject({ ambito: "INSTITUCIONAL" });

        // Las unidades vienen de Catálogos (INT-04): o llegan o la API avisa con 503 controlado.
        try {
            expect(Array.isArray(await usuariosService.unidades())).toBe(true);
        } catch (err) {
            expect(err.response.status).toBe(503);
            expect(codigoDeError(err)).toMatch(/^ERR_/);
        }
    });

    it("alta de un usuario por la PWA lo deja PENDIENTE", async () => {
        const creado = await usuariosService.crear({
            codigo: `INT-${fx.sufijo}`,
            nombres: "Alta",
            apellidos: "Desde PWA",
            correo: `alta.${fx.sufijo}@campus.test`,
            roles: ["EMPLEADO"],
        });
        expect(creado.estado).toBe("PENDIENTE");
        expect(creado.id).toBeTruthy();
    });

    it("un usuario sin rol ADMIN recibe 403 al listar usuarios", async () => {
        await entrar(fx.alumno.correo);
        const err = await falla(usuariosService.listar());
        expect(err.response.status).toBe(403);
        expect(mensajeDeError(err)).toBeTruthy();
    });

    it("CU-05: valida el enlace, activa la cuenta y se puede iniciar sesión", async () => {
        const { pendiente } = fx;
        expect(await cuentaService.validarToken(pendiente.token, "ACTIVACION")).toMatchObject({ valido: true });

        const nueva = "Activada#2026xyz";
        const res = await cuentaService.activarCuenta({
            token: pendiente.token,
            password_nueva: nueva,
            password_confirmacion: nueva,
        });
        expect(res.mensaje).toBeTruthy();

        const err = await falla(cuentaService.activarCuenta({
            token: pendiente.token, password_nueva: nueva, password_confirmacion: nueva,
        }));
        expect(codigoDeError(err)).toBe("ERR_TOKEN_USADO");

        const sesion = await iniciarSesion(pendiente.correo, nueva);
        expect(sesion.usuario.estado).toBe("ACTIVO");
    });

    it("CU-03: pide el enlace (200 aunque el correo no exista) y restablece con el enlace", async () => {
        const conocido = await cuentaService.solicitarRecuperacion(fx.olvida.correo);
        const desconocido = await cuentaService.solicitarRecuperacion("nadie@campus.test");
        expect(desconocido).toEqual(conocido);

        const nueva = "Restablecida#2026x";
        await cuentaService.restablecerClave({
            token: fx.restablece.token, password_nueva: nueva, password_confirmacion: nueva,
        });
        expect((await iniciarSesion(fx.restablece.correo, nueva)).access_token).toBeTruthy();
    });

    it("CU-02: cambiar contraseña abre una sesión nueva; la clave vieja deja de servir", async () => {
        await entrar(fx.cambia.correo);

        const mala = await falla(cambiarClave({
            passwordActual: "incorrecta", passwordNueva: "OtraClave#2026xy", passwordConfirmacion: "OtraClave#2026xy",
        }));
        expect(mala.response.status).toBe(422); // 422 y no 401: no debe cerrar la sesión
        expect(codigoDeError(mala)).toBe("ERR_CLAVE_ACTUAL_INCORRECTA");
        expect(auth.isAuthenticated).toBe(true);

        const nueva = "OtraClave#2026xy";
        const res = await cambiarClave({
            passwordActual: fx.clave, passwordNueva: nueva, passwordConfirmacion: nueva,
        });
        expect(res.access_token).toBeTruthy();
        expect(auth.usuario.correo).toBe(fx.cambia.correo);

        const vieja = await falla(iniciarSesion(fx.cambia.correo, fx.clave));
        expect(vieja.response.status).toBe(401);
        expect((await iniciarSesion(fx.cambia.correo, nueva)).access_token).toBeTruthy();
    });

    it("RF-12: lista las sesiones abiertas y el cierre global las revoca todas", async () => {
        // Dos sesiones del mismo usuario (el cliente de pruebas no guarda cookies, así que ninguna es `actual`).
        await iniciarSesion(fx.alumno.correo, fx.clave);
        await entrar(fx.alumno.correo);

        const lista = await listarSesiones();
        expect(lista.length).toBeGreaterThanOrEqual(2);
        expect(lista[0]).toEqual(expect.objectContaining({ id: expect.any(String), ip: expect.any(String), iniciada_en: expect.any(String), ultimo_uso_en: expect.any(String) }));
        expect(lista.every((s) => s.actual === false)).toBe(true);

        const tokenAntes = auth.accessToken;
        await cerrarTodasLasSesiones();
        expect(auth.isAuthenticated).toBe(false);

        // El access token anterior ya no vale en ningún sitio de la API.
        const err = await falla(obtenerPerfilConToken(tokenAntes));
        expect(err.response.status).toBe(401);
        expect(codigoDeError(err)).toBe("ERR_TOKEN_REVOCADO");

        // Y se puede volver a entrar con la misma clave.
        expect((await iniciarSesion(fx.alumno.correo, fx.clave)).access_token).toBeTruthy();
    });

    it("CU-09: cualquier persona autenticada consulta catálogos con su sesión (sin llave)", async () => {
        await entrar(fx.alumno.correo);

        for (const tipo of ["facultades", "escuelas", "unidades", "carreras"]) {
            const r = await consultarCatalogo(tipo);
            expect(Array.isArray(r.data), tipo).toBe(true);
            expect(r.meta).toMatchObject({ pagina: 1 });
            expect(r.sinConexion).toBe(false);
        }
    });

    it("CU-09: sin sesión la consulta de catálogos responde 401 con un mensaje legible", async () => {
        auth.clearMemorySession();
        const err = await falla(consultarCatalogo("facultades"));
        expect(err.response.status).toBe(401);
        expect(codigoDeError(err)).toBe("ERR_CREDENCIAL");
    });
});
