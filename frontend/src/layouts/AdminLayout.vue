<template>
    <div class="admin-shell">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <span class="brand-title">{{ config.appName }}</span>
                <span v-if="usandoMocks" class="pill-mock">MOCKS</span>
            </div>

            <nav class="sidebar-nav" aria-label="Menú principal">
                <p class="nav-section">Mi cuenta</p>
                <RouterLink v-for="item in menuCuenta" :key="item.to" :to="item.to" class="nav-item"
                    active-class="nav-item-active">
                    {{ item.label }}
                </RouterLink>

                <p class="nav-section">Consulta</p>
                <RouterLink v-for="item in menuConsulta" :key="item.to" :to="item.to" class="nav-item"
                    active-class="nav-item-active">
                    {{ item.label }}
                </RouterLink>

                <template v-if="menuVisible.length">
                    <p class="nav-section">Gestión de cuentas</p>
                    <RouterLink v-for="item in menuVisible" :key="item.to" :to="item.to" class="nav-item"
                        active-class="nav-item-active">
                        {{ item.label }}
                    </RouterLink>
                </template>
            </nav>

            <div class="sidebar-footer">
                <div class="user-meta">
                    <strong>{{ usuarioActual.nombres }}
                        {{ usuarioActual.apellidos }}</strong>
                    <span class="user-role">{{ usuarioActual.rol }}</span>
                </div>
                <button type="button" class="btn-logout" @click="cerrarSesion">
                    Cerrar sesión
                </button>
            </div>
        </aside>

        <div class="main-area">
            <div v-if="!network.isOnline" class="offline-bar" role="status">
                Modo sin conexión: puedes consultar información en pantalla,
                pero crear, editar o importar usuarios está deshabilitado hasta
                recuperar la red.
            </div>

            <main class="page-content">
                <RouterView />
            </main>
        </div>
    </div>
</template>

<script setup>
import { computed } from "vue";
import { useRouter } from "vue-router";
import { getRuntimeConfig } from "@/config/runtimeConfig";
import { useAuthStore } from "@/stores/authStore";
import { useNetworkStore } from "@/stores/networkStore";

const router = useRouter();
const auth = useAuthStore();
const network = useNetworkStore();
const config = getRuntimeConfig();
const usandoMocks = import.meta.env.VITE_USE_MOCKS === "true";

const usuarioActual = computed(() => {
    const u = auth.user || auth.usuario;
    return (
        u || {
            nombres: "Admin",
            apellidos: "Demo",
            rol: "ADMIN",
        }
    );
});

// Opciones de la cuenta propia: las ve cualquier usuario autenticado.
const menuCuenta = [
    { label: "Mi perfil", to: "/app/perfil" },
    { label: "Cambiar contraseña", to: "/app/seguridad/contrasena" },
    { label: "Sesiones", to: "/app/seguridad/sesiones" },
];

// Consulta abierta a toda persona autenticada (CU-09).
const menuConsulta = [{ label: "Catálogos", to: "/app/catalogos" }];

// Mismos roles que exigen las rutas (router) y la API (/usuarios: solo ADMIN).
const itemsMenu = [
    { label: "Usuarios", to: "/app/usuarios", roles: ["ADMIN"] },
    { label: "Nuevo usuario", to: "/app/usuarios/nuevo", roles: ["ADMIN"] },
    {
        label: "Importación CSV",
        to: "/app/usuarios/importar",
        roles: ["ADMIN"],
    },
];

// Un usuario puede tener varios roles (CU-07): basta con que uno coincida.
const menuVisible = computed(() =>
    itemsMenu.filter((item) => item.roles.some((rol) => auth.roles.includes(rol))),
);

async function cerrarSesion() {
    if (typeof auth.logout === "function") {
        await auth.logout();
    }
    router.replace({ name: "login" });
}
</script>

<style scoped>
.admin-shell {
    min-height: 100vh;
    display: grid;
    grid-template-columns: 250px 1fr;
}

.sidebar {
    background: #0f172a;
    color: #e2e8f0;
    display: flex;
    flex-direction: column;
    padding: 1.25rem 1rem;
    gap: 1.5rem;
}

.sidebar-brand {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-bottom: 1rem;
    border-bottom: 1px solid #1e293b;
}

.brand-title {
    font-weight: 700;
    font-size: 1.05rem;
    color: #ffffff;
}

.pill-mock {
    font-size: 0.68rem;
    font-weight: 700;
    background: #312e81;
    color: #c7d2fe;
    padding: 0.15rem 0.45rem;
    border-radius: 999px;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    flex: 1;
}

.nav-section {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #94a3b8;
    margin: 0.25rem 0.5rem 0.4rem;
}

.nav-item {
    color: #cbd5e1;
    text-decoration: none;
    padding: 0.6rem 0.75rem;
    border-radius: 0.45rem;
    font-size: 0.92rem;
    font-weight: 500;
}

.nav-item:hover {
    background: #1e293b;
    color: #ffffff;
}

.nav-item-active {
    background: var(--color-primary);
    color: #ffffff;
}

.sidebar-footer {
    border-top: 1px solid #1e293b;
    padding-top: 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.user-meta {
    display: flex;
    flex-direction: column;
    font-size: 0.85rem;
}

.user-role {
    font-size: 0.75rem;
    color: #94a3b8;
}

.btn-logout {
    width: 100%;
    padding: 0.5rem 0.75rem;
    background: transparent;
    color: #fca5a5;
    border: 1px solid #7f1d1d;
    border-radius: 0.45rem;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
}

.btn-logout:hover {
    background: #7f1d1d;
    color: #ffffff;
}

.main-area {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.offline-bar {
    background: var(--color-warn-bg);
    color: var(--color-warn-text);
    border-bottom: 1px solid #fde68a;
    padding: 0.65rem 1.5rem;
    font-size: 0.88rem;
    font-weight: 600;
}

.page-content {
    padding: 1.75rem 2rem;
    max-width: 1180px;
    width: 100%;
}

@media (max-width: 820px) {
    .admin-shell {
        grid-template-columns: 1fr;
    }

    .sidebar {
        gap: 0.75rem;
    }

    .page-content {
        padding: 1.25rem;
    }
}
</style>
