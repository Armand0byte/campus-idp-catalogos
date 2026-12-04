<template>
    <section class="csv-container">
        <header class="page-header">
            <div>
                <h1>Importación masiva de usuarios (CSV)</h1>
                <p class="muted">
                    Carga un archivo <code>.csv</code> con las columnas:
                    <code>codigo,nombres,apellidos,correo,rol</code>.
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

            <div class="upload-box">
                <input id="csv-input" type="file" accept=".csv,text/csv" :disabled="subiendo || !network.isOnline"
                    @change="onFileChange" />
                <p v-if="archivo" class="file-meta">
                    Archivo seleccionado:
                    <strong>{{ archivo.name }}</strong> ({{
                        (archivo.size / 1024).toFixed(1)
                    }}
                    KB)
                </p>
            </div>

            <div v-if="previewFilas.length" class="preview-block">
                <h3>
                    Vista previa (primeras {{ previewFilas.length }} líneas)
                </h3>
                <pre class="csv-preview">{{ previewFilas.join("\n") }}</pre>
            </div>

            <div v-if="error" class="alert alert-error" role="alert">
                {{ error }}
            </div>

            <div class="actions-row">
                <button type="button" class="btn btn-primary" style="width: auto; padding-inline: 1.5rem"
                    :disabled="!archivo || subiendo || !network.isOnline" @click="procesarImportacion">
                    {{
                        subiendo
                            ? "Procesando archivo..."
                            : "Importar y encolar activaciones"
                    }}
                </button>
            </div>
        </div>

        <div v-if="resultado" class="card">
            <div class="alert alert-success" role="status">
                {{ resultado.mensaje }}
            </div>

            <div class="summary-grid">
                <div class="stat-box">
                    <span class="stat-label">Filas procesadas</span>
                    <strong class="stat-value">{{
                        resultado.procesados
                        }}</strong>
                </div>
                <div class="stat-box stat-ok">
                    <span class="stat-label">Creados (cola activa)</span>
                    <strong class="stat-value">{{ resultado.creados }}</strong>
                </div>
                <div class="stat-box stat-err">
                    <span class="stat-label">Con errores</span>
                    <strong class="stat-value">{{ resultado.fallidos }}</strong>
                </div>
            </div>

            <div v-if="resultado.errores?.length" class="errors-table-wrap">
                <h3>Detalle de filas rechazadas</h3>
                <table class="errors-table">
                    <thead>
                        <tr>
                            <th>Fila</th>
                            <th>Correo</th>
                            <th>Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(err, idx) in resultado.errores" :key="idx">
                            <td>#{{ err.fila }}</td>
                            <td>{{ err.correo }}</td>
                            <td>{{ err.motivo }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</template>

<script setup>
import { ref } from "vue";
import { usuariosService } from "@/services/usuariosService";
import { useNetworkStore } from "@/stores/networkStore";

const network = useNetworkStore();

const archivo = ref(null);
const previewFilas = ref([]);
const subiendo = ref(false);
const error = ref("");
const resultado = ref(null);

async function onFileChange(event) {
    const file = event.target.files?.[0] || null;
    archivo.value = file;
    resultado.value = null;
    error.value = "";
    previewFilas.value = [];

    if (!file) return;

    const texto = await file.text();
    previewFilas.value = texto
        .split(/\r?\n/)
        .filter((l) => l.trim().length > 0)
        .slice(0, 6);
}

async function procesarImportacion() {
    if (!archivo.value) return;

    subiendo.value = true;
    error.value = "";
    resultado.value = null;

    try {
        resultado.value = await usuariosService.importarCsv(archivo.value);
    } catch (err) {
        error.value =
            err.response?.data?.mensaje ||
            "No se pudo procesar el archivo CSV.";
    } finally {
        subiendo.value = false;
    }
}

function descargarPlantilla() {
    const contenido = [
        "codigo,nombres,apellidos,correo,rol",
        "EST-2026101,Sofía,López,sofia.lopez@campus.edu,ESTUDIANTE",
        "DOC-2026102,Marco,Vega,marco.vega@campus.edu,DOCENTE",
        "EST-2026103,Prueba,Duplicado,laura.mendoza@campus.edu,ESTUDIANTE",
    ].join("\n");

    const blob = new Blob([contenido], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = "plantilla_usuarios.csv";
    a.click();
    URL.revokeObjectURL(url);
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

.preview-block {
    margin-bottom: 1rem;
}

.preview-block h3,
.errors-table-wrap h3 {
    font-size: 0.92rem;
    margin-bottom: 0.5rem;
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
    grid-template-columns: repeat(3, 1fr);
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
        grid-template-columns: 1fr;
    }
}
</style>
