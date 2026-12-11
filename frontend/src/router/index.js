import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/authStore";
import { restaurarSesion } from "@/services/authService";
import { destinoSeguro } from "@/utils/redirect";
import { rutaDeInicio } from "@/utils/inicio";

import PublicLayout from "@/layouts/PublicLayout.vue";
import AdminLayout from "@/layouts/AdminLayout.vue";

import LoginView from "@/views/public/LoginView.vue";
import ActivarCuentaView from "@/views/public/ActivarCuentaView.vue";
import RecuperarClaveView from "@/views/public/RecuperarClaveView.vue";
import RestablecerClaveView from "@/views/public/RestablecerClaveView.vue";

import UsuariosListView from "@/views/admin/UsuariosListView.vue";
import UsuarioFormView from "@/views/admin/UsuarioFormView.vue";
import ImportacionCsvView from "@/views/admin/ImportacionCsvView.vue";

import catalogosRoutes from "@/modules/catalogos/routes";

const routes = [
    {
        path: "/",
        component: PublicLayout,
        children: [
            { path: "", redirect: "/login" },
            { path: "login", name: "login", component: LoginView },
            {
                path: "activar",
                name: "activar-cuenta",
                component: ActivarCuentaView,
            },
            {
                path: "recuperar",
                name: "recuperar-clave",
                component: RecuperarClaveView,
            },
            {
                path: "restablecer",
                name: "restablecer-clave",
                component: RestablecerClaveView,
            },
        ],
    },
    {
        path: "/403",
        name: "forbidden",
        component: () => import("@/views/ForbiddenView.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/app",
        component: AdminLayout,
        meta: { requiresAuth: true },
        children: [
            {
                path: "",
                name: "inicio",
                component: { render: () => null },
                // Un `redirect` se resuelve antes de los guards globales, o sea antes de restaurar la sesión
                // (al recargar los roles aún están vacíos). `beforeEnter` corre después de restaurarla.
                beforeEnter: () => rutaDeInicio(useAuthStore().roles),
            },
            {
                path: "perfil",
                name: "perfil",
                component: () => import("@/views/app/PerfilView.vue"),
            },
            {
                path: "seguridad/sesiones",
                name: "sesiones",
                component: () => import("@/views/app/SesionesView.vue"),
            },
            {
                path: "seguridad/contrasena",
                name: "cambiar-clave",
                component: () => import("@/views/app/CambiarClaveView.vue"),
            },
            {
                path: "usuarios",
                name: "usuarios-lista",
                component: UsuariosListView,
                meta: { roles: ["ADMIN"] },
            },
            {
                path: "usuarios/nuevo",
                name: "usuarios-nuevo",
                component: UsuarioFormView,
                meta: { roles: ["ADMIN"] },
            },
            {
                path: "usuarios/:id/editar",
                name: "usuarios-editar",
                component: UsuarioFormView,
                meta: { roles: ["ADMIN"] },
            },
            {
                path: "usuarios/importar",
                name: "usuarios-importar",
                component: ImportacionCsvView,
                meta: { roles: ["ADMIN"] },
            },
            ...catalogosRoutes,
        ],
    },
    {
        path: "/:pathMatch(.*)*",
        redirect: "/login",
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

// El access_token vive solo en RAM: tras recargar la página se recupera una vez con la cookie HttpOnly.
let sesionRestaurada = false;

router.beforeEach(async (to) => {
    const authStore = useAuthStore();

    if (!sesionRestaurada) {
        sesionRestaurada = true;
        const usandoMocks = import.meta.env.VITE_USE_MOCKS === "true";
        if (!authStore.isAuthenticated && !usandoMocks && navigator.onLine) {
            await restaurarSesion();
        }
    }

    const requiresAuth = to.matched.some((record) => record.meta.requiresAuth);

    if (requiresAuth && !authStore.isAuthenticated) {
        return { path: "/login", query: { redirect: to.fullPath } };
    }

    if (to.path === "/login" && authStore.isAuthenticated) {
        return { path: destinoSeguro(to.query.redirect) };
    }

    const rolesPermitidos = to.matched
        .flatMap((record) => record.meta.roles || [])
        .map((r) => String(r).toUpperCase());

    if (rolesPermitidos.length > 0) {
        const tienePermiso = authStore.roles.some((rol) =>
            rolesPermitidos.includes(rol),
        );
        if (!tienePermiso) {
            return { name: "forbidden" };
        }
    }

    return true;
});

export default router;