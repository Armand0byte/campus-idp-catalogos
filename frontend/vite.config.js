import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";
import { VitePWA } from "vite-plugin-pwa";
import { fileURLToPath, URL } from "node:url";

export default defineConfig({
    plugins: [
        vue(),
        VitePWA({
            registerType: "prompt",
            includeAssets: [
                "favicon.ico",
                "favicon.svg",
                "apple-touch-icon.png",
                "icons/icon-192.png",
                "icons/icon-512.png",
                "icons/icon-maskable-512.png",
            ],
            manifest: {
                name: "Campus IdP — Identidad y Catálogos",
                short_name: "Campus IdP",
                description:
                    "Portal institucional de identidad, cuentas y catálogos",
                theme_color: "#1e3a8a",
                background_color: "#f1f5f9",
                display: "standalone",
                start_url: "/",
                lang: "es",
                icons: [
                    {
                        src: "/icons/icon-192.png",
                        sizes: "192x192",
                        type: "image/png",
                    },
                    {
                        src: "/icons/icon-512.png",
                        sizes: "512x512",
                        type: "image/png",
                        purpose: "any",
                    },
                    {
                        // Versión con zona segura para los recortes circulares y redondeados de Android.
                        src: "/icons/icon-maskable-512.png",
                        sizes: "512x512",
                        type: "image/png",
                        purpose: "maskable",
                    },
                ],
            },
            workbox: {
                globPatterns: ["**/*.{js,css,html,ico,png,svg,woff2}"],
                globIgnores: ["**/config.json"],
                navigateFallbackDenylist: [/^\/api\//, /^\/config\.json$/],
                runtimeCaching: [
                    {
                        urlPattern: /\/config\.json$/,
                        handler: "NetworkOnly",
                    },
                    {
                        urlPattern: /\/api\/v1\/(auth|cuenta)\//,
                        handler: "NetworkOnly",
                    },
                ],
            },
        }),
    ],
    resolve: {
        alias: {
            "@": fileURLToPath(new URL("./src", import.meta.url)),
        },
    },
});
