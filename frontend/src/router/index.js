import { defineComponent, h } from "vue";
import { createRouter, createWebHistory, RouterLink, useRouter } from "vue-router";
import { useAuthStore } from "@/stores/authStore";

import PublicLayout from "@/layouts/PublicLayout.vue";
import AdminLayout from "@/layouts/AdminLayout.vue";

import ActivarCuentaView from "@/views/public/ActivarCuentaView.vue";
import RecuperarClaveView from "@/views/public/RecuperarClaveView.vue";
import RestablecerClaveView from "@/views/public/RestablecerClaveView.vue";

import UsuariosListView from "@/views/admin/UsuariosListView.vue";
import UsuarioFormView from "@/views/admin/UsuarioFormView.vue";
import ImportacionCsvView from "@/views/admin/ImportacionCsvView.vue";

import catalogosRoutes from "@/modules/catalogos/routes";

// Placeholder temporal mientras Estudiante A entrega su vista de Login (CU-01)
const LoginPlaceholder = defineComponent({
    name: "LoginPlaceholder",
    setup() {
        const auth = useAuthStore();
        const router = useRouter();
        const usandoMocks = import.meta.env.VITE_USE_MOCKS === "true";

        const entrarDemo = (rol = "ADMIN") => {
            auth.setSession("mock-access-token", {
                id: rol === "ADMIN" ? "u-001" : "u-002",
                nombres: rol === "ADMIN" ? "Laura" : "Carlos",
                apellidos: rol === "ADMIN" ? "Mendoza" : "Pérez",
                correo:
                rol === "ADMIN"
                ? "laura.mendoza@campus.edu"
                : "carlos.perez@campus.edu",
                rol,
            });
            router.push("/app/usuarios");
        };

        return () =>
        h("div", { class: "auth-card-body" }, [
            h("h2", "Iniciar sesión"),
          h(
              "p",
            { class: "muted" },
            "Vista reservada para Estudiante A (CU-01 / OIDC).",
          ),
          usandoMocks
          ? h("div", { style: "display: grid; gap: 0.5rem; margin-top: 1rem;" }, [
              h(
                  "button",
                {
                    class: "btn btn-primary",
                    onClick: () => entrarDemo("ADMIN"),
                },
                "Entrar como Admin (Demo Mock)",
              ),
              h(
                  "button",
                {
                    class: "btn",
                    onClick: () => entrarDemo("ESTUDIANTE"),
                },
                "Entrar como Estudiante (Probar 403)",
              ),
          ])
          : null,
          h(
              "p",
            { style: "margin-top: 1rem;" },
            h(
                RouterLink,
              { to: "/recuperar", class: "link" },
              () => "¿Olvidaste tu contraseña?",
            ),
          ),
        ]);
    },
});

const routes = [
    {
        path: "/",
        component: PublicLayout,
        children: [
            { path: "", redirect: "/login" },
            { path: "login", name: "login", component: LoginPlaceholder },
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
        { path: "", redirect: "/app/usuarios" },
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

router.beforeEach((to) => {
    const authStore = useAuthStore();
    const requiresAuth = to.matched.some((record) => record.meta.requiresAuth);

    if (requiresAuth && !authStore.isAuthenticated) {
        return { path: "/login", query: { redirect: to.fullPath } };
    }

    if (to.path === "/login" && authStore.isAuthenticated) {
        return { path: "/app/usuarios" };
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
