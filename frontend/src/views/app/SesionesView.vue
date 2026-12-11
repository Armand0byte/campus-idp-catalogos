<template>
    <section>
        <header class="page-header">
            <h1>Sesiones</h1>
            <p class="muted">Dispositivos donde tu cuenta tiene la sesión abierta.</p>
        </header>

        <div v-if="!network.isOnline" class="alert alert-warn" role="status">
            Sin conexión: no se puede consultar ni cerrar sesiones.
        </div>
        <div v-if="error" class="alert alert-error" role="alert">{{ error }}</div>

        <div class="card">
            <p v-if="cargando" class="muted">Cargando sesiones…</p>
            <p v-else-if="!sesiones.length && !error" class="muted">No hay sesiones abiertas.</p>

            <ul v-else class="sesiones" aria-label="Sesiones abiertas">
                <li v-for="s in sesiones" :key="s.id" :class="{ actual: s.actual }">
                    <div class="fila">
                        <strong>{{ describirDispositivo(s.dispositivo) }}</strong>
                        <span v-if="s.actual" class="pill">Esta sesión</span>
                    </div>
                    <dl class="detalle">
                        <div><dt>Dirección IP</dt><dd>{{ s.ip || "—" }}</dd></div>
                        <div><dt>Iniciada</dt><dd>{{ fecha(s.iniciada_en) }}</dd></div>
                        <div><dt>Última actividad</dt><dd>{{ fecha(s.ultimo_uso_en) }}</dd></div>
                    </dl>
                </li>
            </ul>

            <div class="acciones">
                <button type="button" class="btn btn-secondary btn-auto" :disabled="cargando || !network.isOnline" @click="cargar">
                    Actualizar
                </button>
                <button v-if="!confirmando" type="button" class="btn btn-danger btn-auto"
                    :disabled="cargando || !network.isOnline" @click="confirmando = true">
                    Cerrar todas las sesiones
                </button>
            </div>

            <div v-if="confirmando" class="alert alert-warn confirmacion" role="alertdialog" aria-labelledby="titulo-confirmar">
                <p id="titulo-confirmar"><strong>¿Cerrar todas tus sesiones?</strong></p>
                <p>
                    Se cerrarán en todos los dispositivos, <strong>incluido este</strong>, y también el acceso de las
                    aplicaciones del campus donde entraste con tu cuenta. Tendrás que iniciar sesión de nuevo.
                </p>
                <div class="acciones">
                    <button type="button" class="btn btn-danger btn-auto" :disabled="cerrando" @click="cerrarTodas">
                        {{ cerrando ? "Cerrando…" : "Sí, cerrar todas" }}
                    </button>
                    <button type="button" class="btn btn-secondary btn-auto" :disabled="cerrando" @click="confirmando = false">
                        Cancelar
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { cerrarTodasLasSesiones, listarSesiones } from "@/services/authService";
import { useNetworkStore } from "@/stores/networkStore";
import { useToastStore } from "@/stores/toastStore";
import { describirDispositivo } from "@/utils/dispositivo";
import { mensajeDeError } from "@/utils/errores";

const router = useRouter();
const network = useNetworkStore();
const toast = useToastStore();

const sesiones = ref([]);
const cargando = ref(false);
const cerrando = ref(false);
const confirmando = ref(false);
const error = ref("");

const fecha = (iso) => (iso ? new Date(iso).toLocaleString("es", { dateStyle: "medium", timeStyle: "short" }) : "—");

async function cargar() {
    cargando.value = true;
    error.value = "";
    try {
        sesiones.value = await listarSesiones();
    } catch (err) {
        // Un 401 ya lo gestiona el interceptor (renueva o cierra sesión).
        if (err.response?.status !== 401) {
            error.value = mensajeDeError(err, "No se pudieron consultar las sesiones.");
        }
    } finally {
        cargando.value = false;
    }
}

async function cerrarTodas() {
    cerrando.value = true;
    error.value = "";
    try {
        await cerrarTodasLasSesiones();
        toast.success("Cerraste todas tus sesiones. Inicia sesión de nuevo para continuar.");
        await router.replace("/login");
    } catch (err) {
        confirmando.value = false;
        if (err.response?.status !== 401) {
            error.value = mensajeDeError(err, "No se pudieron cerrar las sesiones.");
        }
    } finally {
        cerrando.value = false;
    }
}

onMounted(() => {
    if (network.isOnline) cargar();
});
</script>

<style scoped>
.page-header { margin-bottom: 1.25rem; }
.card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: 0.6rem;
    padding: 1.25rem 1.5rem;
    max-width: 720px;
    display: grid;
    gap: 1rem;
}
.sesiones { list-style: none; padding: 0; margin: 0; display: grid; gap: 0.75rem; }
.sesiones li { border: 1px solid var(--color-border); border-radius: 0.5rem; padding: 0.75rem 1rem; }
.sesiones li.actual { border-color: #4f46e5; background: #eef2ff; }
.fila { display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; }
.detalle { display: flex; flex-wrap: wrap; gap: 0.5rem 1.5rem; margin: 0.5rem 0 0; }
dt { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-muted); }
dd { margin: 0; }
.pill { padding: 0.1rem 0.55rem; border-radius: 999px; background: #e0e7ff; color: #3730a3; font-size: 0.78rem; }
.acciones { display: flex; gap: 0.6rem; flex-wrap: wrap; }
.confirmacion p { margin: 0 0 0.5rem; }
</style>
