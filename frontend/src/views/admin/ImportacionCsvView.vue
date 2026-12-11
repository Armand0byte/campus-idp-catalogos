<template>
    <section class="csv-container">
        <header class="page-header">
            <div>
                <h1>Importación masiva de usuarios (CSV)</h1>
                <p class="muted">
                    Columnas: <code>codigo,nombres,apellidos,correo,roles</code> y, opcionalmente,
                    <code>unidad_id</code>. Varios roles se separan con <code>|</code> (p. ej.
                    <code>DOCENTE|ESTUDIANTE</code>). Acepta <code>,</code> o <code>;</code> como separador,
                    hasta 5000 filas y 2 MB.
                </p>
            </div>
            <RouterLink to="/app/usuarios" class="link">← Volver al listado</RouterLink>
        </header>

        <div class="card">
            <div class="template-row">
                <span class="muted">¿Necesitas el formato exacto para probar?</span>
                <button type="button" class="btn-outline" @click="descargarPlantilla">
                    Descargar plantilla CSV
                </button>
            </div>

        <div class="template-row">
                <span class="muted">¿Quieres un respaldo o lista de los usuarios actuales?</span>
                <button type="button" class="btn-outline" :disabled="exportando || !network.isOnline"
                    @click="exportarUsuarios">
                    {{ exportando ? "Generando archivo..." : "Exportar usuarios (CSV)" }}
                </button>
         </div>
            <p v-if="errorExportar" class="field-error" role="alert">{{ errorExportar }}</p>

            <div class="upload-box">
                <input id="csv-input" type="file" accept=".csv,text/csv" :disabled="subiendo || !network.isOnline"
                    @change="onFileChange" />
                <p v-if="archivo" class="file-meta">
                    Archivo seleccionado:
                    <strong>{{ archivo.name }}</strong> ({{ (archivo.size / 1024).toFixed(1) }} KB)
                </p>
                <p v-if="archivoMuyGrande" class="field-error">
                    El archivo supera 2 MB. Divídelo en varias cargas.
                </p>
            </div>

            <div v-if="previewFilas.length" class="preview-block">
                <h3>
                    Vista previa (primeras {{ previewFilas.length }} líneas)
                </h3>
                <pre class="csv-preview">{{ previewFilas.join("\n") }}</pre>
            </div>

            <div v-if="error" class="alert alert-error" role="alert">
                <p>{{ error }}</p>
                <p v-if="detalleError" class="detalle-error">{{ detalleError }}</p>
            </div>

            <div class="actions-row">
                <button type="button" class="btn btn-primary" style="width: auto; padding-inline: 1.5rem"
                    :disabled="!archivo || archivoMuyGrande || subiendo || !network.isOnline"
                    @click="procesarImportacion">
                    {{ subiendo ? "Procesando archivo..." : "Importar y enviar activaciones" }}
                </button>
            </div>
        </div>

        <div v-if="resultado" class="card">
            <div class="alert" :class="resultado.fallidos ? 'alert-warn' : 'alert-success'" role="status">
                Importación finalizada: {{ resultado.creados }} de {{ resultado.total_filas }} filas creadas
                en estado PENDIENTE.
            </div>

            <div class="summary-grid">
                <div class="stat-box">
                    <span class="stat-label">Filas procesadas</span>
                    <strong class="stat-value">{{ resultado.total_filas }}</strong>
                </div>
                <div class="stat-box stat-ok">
                    <span class="stat-label">Creados</span>
                    <strong class="stat-value">{{ resultado.creados }}</strong>
                </div>
                <div class="stat-box">
                    <span class="stat-label">Correos de activación</span>
                    <strong class="stat-value">{{ resultado.correos_encolados }}</strong>
                </div>
                <div class="stat-box stat-err">
                    <span class="stat-label">Con errores</span>
                    <strong class="stat-value">{{ resultado.fallidos }}</strong>
                </div>
            </div>

            <div v-for="tabla in tablas" :key="tabla.titulo" class="errors-table-wrap">
                <h3>{{ tabla.titulo }}</h3>
                <table class="errors-table">
                    <thead>
                        <tr>
                            <th>Fila</th>
                            <th>Correo</th>
                            <th>Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(fila, idx) in tabla.filas" :key="idx">
                            <td>#{{ fila.fila }}</td>
                            <td>{{ fila.correo }}</td>
                            <td>{{ fila.motivo }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</template>

<script setup>
import { mensajeDeError } from "@/utils/errores";
import { computed, ref } from "vue";
import { usuariosService } from "@/services/usuariosService";
import { useNetworkStore } from "@/stores/networkStore";

const TAMANO_MAXIMO = 2 * 1024 * 1024;

const network = useNetworkStore();

const exportando = ref(false);
const errorExportar = ref("");
const archivo = ref(null);
const previewFilas = ref([]);
const subiendo = ref(false);
const error = ref("");
const detalleError = ref("");
const resultado = ref(null);

const archivoMuyGrande = computed(() => Boolean(archivo.value && archivo.value.size > TAMANO_MAXIMO));

const tablas = computed(() => [
    { titulo: "Filas rechazadas", filas: resultado.value?.errores || [] },
    { titulo: "Filas creadas con avisos", filas: resultado.value?.avisos || [] },
].filter((t) => t.filas.length));

async function onFileChange(event) {
    const file = event.target.files?.[0] || null;
    archivo.value = file;
    resultado.value = null;
    error.value = "";
    detalleError.value = "";
    previewFilas.value = [];

    if (!file || file.size > TAMANO_MAXIMO) return;

    const texto = await file.slice(0, 64 * 1024).text();
    previewFilas.value = texto
        .replace(/^﻿/, "")
        .split(/\r?\n/)
        .filter((l) => l.trim().length > 0)
        .slice(0, 6);
}

/** Explica el `detalle` de un 400 (estructura o CSV injection) en una línea. */
function describirDetalle(detalle = {}) {
    const partes = [];
    if (detalle.filas?.length) partes.push(`Filas: ${detalle.filas.join(", ")}.`);
    if (detalle.faltantes?.length) partes.push(`Faltan columnas: ${detalle.faltantes.join(", ")}.`);
    if (detalle.desconocidas?.length) partes.push(`Columnas no reconocidas: ${detalle.desconocidas.join(", ")}.`);
    if (detalle.repetidas?.length) partes.push(`Columnas repetidas: ${detalle.repetidas.join(", ")}.`);
    if (detalle.archivo?.length) partes.push(detalle.archivo[0]);
    return partes.join(" ");
}

async function procesarImportacion() {
    if (!archivo.value) return;

    subiendo.value = true;
    error.value = "";
    detalleError.value = "";
    resultado.value = null;

    try {
        resultado.value = await usuariosService.importarCsv(archivo.value);
    } catch (err) {
        error.value = mensajeDeError(err, "No se pudo procesar el archivo CSV.");
        detalleError.value = describirDetalle(err.response?.data?.detalle);
    } finally {
        subiendo.value = false;
    }
}

function descargarPlantilla() {
    const contenido = [
        "codigo,nombres,apellidos,correo,roles,unidad_id",
        "EST-2026101,Sofía,López,sofia.lopez@campus.edu,ESTUDIANTE,",
        "DOC-2026102,Marco,Vega,marco.vega@campus.edu,DOCENTE|ESTUDIANTE,",
    ].join("\n");

    // BOM para que Excel abra los acentos correctamente
    const blob = new Blob(["﻿" + contenido], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = "plantilla_usuarios.csv";
    a.click();
    URL.revokeObjectURL(url);
}

/** Escapa un valor para CSV y neutraliza fórmulas (=, +, -, @) para evitar CSV injection en Excel. */
function celdaCsv(valor) {
    let texto = String(valor ?? "");
    if (/^[=+\-@\t\r]/.test(texto)) texto = "'" + texto;
    return `"${texto.replace(/"/g, '""')}"`;
}

async function exportarUsuarios() {
    exportando.value = true;
    errorExportar.value = "";

    try {
        const usuarios = await usuariosService.listarTodos();

        const filas = [
            ["Nombre completo", "Correo", "Roles", "Estado"],
            ...usuarios.map((u) => [
                `${u.nombres} ${u.apellidos}`.trim(),
                u.correo,
                (u.roles || []).join("|"), // mismo formato que la importación
                u.estado,
            ]),
        ];
        const contenido = filas.map((fila) => fila.map(celdaCsv).join(",")).join("\r\n");

        // BOM para que Excel abra los acentos correctamente
        const blob = new Blob(["﻿" + contenido], { type: "text/csv;charset=utf-8;" });
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = `usuarios_${new Date().toISOString().slice(0, 10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    } catch (err) {
        errorExportar.value = err.response?.data?.mensaje || "No se pudo exportar la lista de usuarios.";
    } finally {
        exportando.value = false;
    }
}
</script>

<style scoped>
.csv-container {
    max-width: 820px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 1.25rem;
}

.card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: 0.75rem;
    padding: 1.5rem;
    margin-bottom: 1.25rem;
}

.template-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1rem;
    flex-wrap: wrap;
}

.btn-outline {
    padding: 0.45rem 0.85rem;
    border-radius: 0.45rem;
    border: 1px solid var(--color-primary);
    background: #ffffff;
    color: var(--color-primary);
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
}

.upload-box {
    border: 2px dashed var(--color-border);
    border-radius: 0.65rem;
    padding: 1.5rem;
    background: #f8fafc;
    margin-bottom: 1rem;
}

.file-meta {
    margin-top: 0.65rem;
    font-size: 0.9rem;
}

.field-error,
.detalle-error {
    margin-top: 0.4rem;
    font-size: 0.85rem;
}

.field-error {
    color: #b91c1c;
}

.alert-warn {
    background: var(--color-warn-bg);
    color: var(--color-warn-text);
}

.preview-block {
    margin-bottom: 1rem;
}

.preview-block h3,
.errors-table-wrap h3 {
    font-size: 0.92rem;
    margin-bottom: 0.5rem;
}

.errors-table-wrap {
    margin-top: 1rem;
}

.csv-preview {
    background: #0f172a;
    color: #e2e8f0;
    padding: 0.85rem 1rem;
    border-radius: 0.5rem;
    font-size: 0.82rem;
    overflow-x: auto;
}

.actions-row {
    display: flex;
    justify-content: flex-end;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0.85rem;
    margin-bottom: 1.25rem;
}

.stat-box {
    border: 1px solid var(--color-border);
    border-radius: 0.55rem;
    padding: 0.85rem 1rem;
    display: flex;
    flex-direction: column;
}

.stat-ok {
    background: var(--color-success-bg);
    border-color: #bbf7d0;
}

.stat-err {
    background: var(--color-error-bg);
    border-color: #fecaca;
}

.stat-label {
    font-size: 0.8rem;
    color: var(--color-muted);
}

.stat-value {
    font-size: 1.5rem;
}

.errors-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.88rem;
}

.errors-table th,
.errors-table td {
    text-align: left;
    padding: 0.6rem 0.75rem;
    border-bottom: 1px solid #e2e8f0;
}

@media (max-width: 640px) {
    .summary-grid {
        grid-template-columns: 1fr 1fr;
    }
}
</style>
