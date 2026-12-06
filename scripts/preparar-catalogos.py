import argparse
import gzip
import json
from pathlib import Path

from openpyxl import load_workbook


PLANES = {
    'id': 'ID plan', 'facultad': 'Facultad', 'codigo_carrera': 'Código carrera',
    'carrera': 'Carrera (nombre del plan)', 'anio': 'Año plan', 'modalidad': 'Modalidad',
    'grado': 'Grado', 'tipo_titulo': 'Tipo de título', 'calidad': 'Nivel de calidad',
    'advertencias': 'Advertencias',
}
MATERIAS = {
    'plan_id': 'ID plan', 'id_materia': 'ID materia', 'ciclo': 'Ciclo',
    'codigo': 'Código materia', 'nombre': 'Materia', 'uv': 'UV', 'tipo': 'Tipo de materia',
    'prerrequisitos': 'Prerrequisitos', 'correquisitos': 'Correquisitos',
    'uv_aprobadas_requeridas': 'UV aprobadas requeridas',
}


def leer_filas(hoja, columnas):
    filas = hoja.iter_rows(values_only=True)
    encabezados = next(filas)
    faltantes = set(columnas.values()) - set(encabezados)
    if faltantes:
        raise ValueError(f'{hoja.title}: faltan columnas {", ".join(sorted(faltantes))}')
    indices = {campo: encabezados.index(columna) for campo, columna in columnas.items()}
    for fila in filas:
        if any(celda is not None for celda in fila):
            yield {campo: fila[indice] for campo, indice in indices.items()}


def main():
    parser = argparse.ArgumentParser(description='Convierte el Excel de planes y materias al formato del catálogo.')
    parser.add_argument('excel', type=Path)
    parser.add_argument('salida', type=Path, help='Archivo JSON o JSON.GZ')
    parser.add_argument('--plan', type=int, action='append', help='Convierte solo estos ID de plan')
    args = parser.parse_args()

    libro = load_workbook(args.excel, read_only=True, data_only=True)
    try:
        planes = [plan for plan in leer_filas(libro['Planes'], PLANES) if not args.plan or plan['id'] in args.plan]
        ids = {plan['id'] for plan in planes}
        if not planes or len(ids) != len(planes) or (args.plan and ids != set(args.plan)):
            raise ValueError('Hay ID de plan repetidos o no se encontraron todos los planes solicitados.')
        if not all(isinstance(plan_id, int) and plan_id > 0 for plan_id in ids):
            raise ValueError('Los planes deben tener un ID numérico positivo.')

        materias = []
        for materia in leer_filas(libro['Materias'], MATERIAS):
            if args.plan and materia['plan_id'] not in args.plan:
                continue
            if materia['plan_id'] not in ids or not isinstance(materia['ciclo'], int) or materia['ciclo'] < 0:
                raise ValueError(f'Referencia de plan o ciclo inválido en la materia {materia["codigo"]}.')
            materias.append(materia)
    finally:
        libro.close()

    crear_archivo = gzip.open if args.salida.suffix == '.gz' else open
    with crear_archivo(args.salida, 'wt', encoding='utf-8') as archivo:
        json.dump({'planes': planes, 'materias': materias}, archivo, ensure_ascii=False, separators=(',', ':'))
        archivo.write('\n')
    print(f'{len(planes)} planes y {len(materias)} filas de materias.')


if __name__ == '__main__':
    main()
