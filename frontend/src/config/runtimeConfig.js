let runtimeConfig = {
    apiBaseUrl: "http://127.0.0.1:8010/api/v1",
    envMode: "DEV",
    appName: "Campus IdP",
};

export async function loadRuntimeConfig() {
    try {
        const response = await fetch("/config.json", { cache: "no-store" });
        if (response.ok) {
            runtimeConfig = { ...runtimeConfig, ...(await response.json()) };
        }
    } catch (err) {
        console.warn(
            "No se pudo cargar /config.json; usando valores por defecto.",
            err,
        );
    }
    return runtimeConfig;
}

export function getRuntimeConfig() {
    return runtimeConfig;
}
