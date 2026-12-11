// Rutas de catálogos dentro de /app. La consulta (CU-09) la ve cualquier persona autenticada; la gestión
// (CU-08: alta, edición e inactivación) es del subgrupo de Catálogos y se agrega aquí con su rol.
export default [
    {
        path: "catalogos",
        name: "catalogos",
        component: () => import("@/views/app/CatalogosView.vue"),
    },
];
