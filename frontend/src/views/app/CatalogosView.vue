<template>
    <section>
        <header class="page-header">
            <h1>Catálogos</h1>
            <p class="muted">Consulta de facultades, escuelas, unidades y carreras de la institución.</p>
        </header>

        <div class="tabs" role="tablist" aria-label="Tipo de catálogo">
            <button v-for="(def, clave) in CATALOGOS" :key="clave" type="button" role="tab" class="tab"
                :class="{ activa: tipo === clave }" :aria-selected="tipo === clave" @click="elegir(clave)">
                {{ def.titulo }}
            </button>
        </div>

        <div v-if="sinConexion" class="alert alert-warn" role="status">
            Sin conexión: se muestran los datos guardados el {{ fechaGuardado }}. Pueden no estar al día.
        </div>
        <div v-if="error" class="alert alert-error" role="alert">{{ error }}</div>

        <div class="card">
            <div class="barra">
                <label for="filtro" class="sr-only">Filtrar esta página</label>
                <input id="filtro" v-model="filtro" type="search" placeholder="Filtrar esta página…" :disabled="cargando || !filas.length" />
                <span v-if="meta" class="muted">{{ meta.total }} registros</span>
            </div>

            <p v-if="cargando" class="muted">Cargando…</p>
            <p v-else-if="!error && !filas.length" class="muted">No hay registros.</p>
            <p v-else-if="!visibles.length" class="muted">Ningún registro de esta página coincide con «{{ filtro }}».</p>

            <div v-else class="tabla-scroll">
                <table>
                    <thead>
                        <tr><th v-for="[, titulo] in columnas" :key="titulo" scope="col">{{ titulo }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="(fila, i) in visibles" :key="fila.id ?? fila.codigo ?? i">
                            <td v-for="[campo] in columnas" :key="campo">{{ fila[campo] ?? "—" }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <nav v-if="meta && meta.ultima_pagina > 1" class="paginacion" aria-label="Páginas">
                <button type="button" class="btn btn-secondary btn-auto" :disabled="cargando || pagina <= 1" @click="ir(pagina - 1)">Anterior</button>
                <span>Página {{ meta.pagina }} de {{ meta.ultima_pagina }}</span>
                <button type="button" class="btn btn-secondary btn-auto" :disabled="cargando || pagina >= meta.ultima_pagina" @click="ir(pagina + 1)">Siguiente</button>
            </nav>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import { CATALOGOS, consultarCatalogo } from "@/services/catalogosService";
import { mensajeDeError } from "@/utils/errores";

const tipo = ref("facultades");
const pagina = ref(1);
const filas = ref([]);
const meta = ref(null);
const filtro = ref("");
const cargando = ref(false);
const error = ref("");
const sinConexion = ref(false);
const guardadoEn = ref(null);

const columnas = computed(() => CATALOGOS[tipo.value].columnas);
const visibles = computed(() => {
    const q = filtro.value.trim().toLowerCase();
    if (!q) return filas.value;
    return filas.value.filter((f) => columnas.value.some(([campo]) => String(f[campo] ?? "").toLowerCase().includes(q)));
});
const fechaGuardado = computed(() =>
    guardadoEn.value ? guardadoEn.value.toLocaleString("es", { dateStyle: "medium", timeStyle: "short" }) : "",
);

async function cargar() {
    cargando.value = true;
    error.value = "";
    try {
        const r = await consultarCatalogo(tipo.value, { pagina: pagina.value });
        filas.value = r.data;
        meta.value = r.meta;
        sinConexion.value = r.sinConexion;
        guardadoEn.value = r.guardadoEn;
    } catch (err) {
        filas.value = [];
        meta.value = null;
        sinConexion.value = false;
        // Un 401 ya lo gestiona el interceptor (renueva o cierra sesión).
        if (err.response?.status !== 401) {
            error.value = mensajeDeError(err, "No se pudo consultar el catálogo.");
        }
    } finally {
        cargando.value = false;
    }
}

function elegir(clave) {
    if (clave === tipo.value) return;
    tipo.value = clave;
    pagina.value = 1;
    filtro.value = "";
    cargar();
}

function ir(n) {
    pagina.value = n;
    cargar();
}

onMounted(cargar);
</script>

<style scoped>
.page-header { margin-bottom: 1.25rem; }
.tabs { display: flex; gap: 0.25rem; flex-wrap: wrap; margin-bottom: 1rem; border-bottom: 1px solid var(--color-border); }
.tab { background: none; border: 0; border-bottom: 3px solid transparent; padding: 0.55rem 0.9rem; cursor: pointer; font: inherit; color: var(--color-muted); }
.tab.activa { border-bottom-color: #4f46e5; color: inherit; font-weight: 600; }
.card { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: 0.6rem; padding: 1rem 1.25rem; display: grid; gap: 0.9rem; }
.barra { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
.barra input { flex: 1 1 14rem; max-width: 22rem; }
.tabla-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: 0.5rem 0.65rem; border-bottom: 1px solid var(--color-border); }
th { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--color-muted); }
.paginacion { display: flex; align-items: center; justify-content: center; gap: 1rem; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
</style>
