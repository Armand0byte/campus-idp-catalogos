<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Catálogo académico · Campus</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #172735; background: #f1f4f6; }
        body { margin: 0; }
        header { background: #173a45; color: white; padding: 2rem max(1.25rem, calc((100% - 68rem) / 2)); }
        h1 { margin: .35rem 0 0; font-size: clamp(1.6rem, 4vw, 2.5rem); }
        main { max-width: 68rem; margin: 0 auto; padding: 1.25rem; }
        section { background: white; border: 1px solid #d9e2e5; border-radius: .75rem; padding: 1.25rem; margin-bottom: 1rem; }
        form, nav { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; }
        label { display: grid; gap: .35rem; font-weight: 650; }
        select, button { padding: .55rem .75rem; font: inherit; border: 1px solid #869aa3; border-radius: .35rem; }
        select { max-width: min(26rem, 80vw); background: white; }
        button { background: #176657; border-color: #176657; color: white; cursor: pointer; }
        a { color: #075a52; }
        p { margin: .55rem 0; }
        h2 { font-size: 1.25rem; margin: 0 0 .6rem; }
        .nota { border-left: .25rem solid #a86a20; padding: .45rem .65rem; background: #fff4de; }
        .tabla { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: .62rem; border-bottom: 1px solid #e0e8ec; }
        th { background: #eef4f5; }
        nav { margin-top: 1rem; align-items: center; }
    </style>
</head>
<body>
<header><span>Campus · Grupo 01</span><h1>Catálogo académico</h1></header>
<main>
    <section aria-label="Filtros del catálogo">
        @if ($escuelas->isEmpty())
            <p>Todavía no hay escuelas activas con un plan asignado.</p>
        @else
            <form method="get">
                <label>Escuela
                    <select name="escuela">
                        @foreach ($escuelas as $escuela)
                            <option value="{{ $escuela->codigo }}" @selected($escuela->codigo === $codigo)>{{ $escuela->nombre }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Ciclo
                    <select name="ciclo">
                        <option value="impar" @selected($ciclo === 'impar')>Impar</option>
                        <option value="par" @selected($ciclo === 'par')>Par</option>
                        <option value="todos" @selected($ciclo === 'todos')>Todos</option>
                    </select>
                </label>
                <button type="submit">Consultar materias</button>
            </form>
        @endif
    </section>

    @if ($plan)
        <section aria-labelledby="plan">
            <h2 id="plan">{{ $plan->carrera }}</h2>
            <p>{{ $plan->facultad }} · Plan {{ $plan->anio }} · ID {{ $plan->plan_id }} · {{ $plan->modalidad }}</p>
            @if ($plan->advertencias)
                <p class="nota">Advertencia de la fuente: {{ $plan->advertencias }}.</p>
            @endif
        </section>
        <section aria-labelledby="materias">
            <h2 id="materias">Materias · {{ $materias->total() }}</h2>
            @if ($materias->isEmpty())
                <p>No hay resultados en esta página.</p>
            @else
                <div class="tabla">
                    <table>
                        <thead><tr><th scope="col">Ciclo</th><th scope="col">Código</th><th scope="col">Materia</th><th scope="col">UV</th><th scope="col">Tipo</th></tr></thead>
                        <tbody>
                        @foreach ($materias as $materia)
                            <tr><td>{{ $materia->ciclo }}</td><td>{{ $materia->codigo }}</td><td>{{ $materia->nombre }}</td><td>{{ $materia->uv }}</td><td>{{ $materia->tipo }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @php($consulta = ['escuela' => $codigo, 'ciclo' => $ciclo])
            <nav aria-label="Páginas de materias">
                @if ($materias->currentPage() > 1)
                    <a href="?{{ http_build_query($consulta + ['pagina' => $materias->currentPage() - 1]) }}">Anterior</a>
                @endif
                <span>Página {{ $materias->currentPage() }} de {{ $materias->lastPage() }}</span>
                @if ($materias->hasMorePages())
                    <a href="?{{ http_build_query($consulta + ['pagina' => $materias->currentPage() + 1]) }}">Siguiente</a>
                @endif
            </nav>
        </section>
    @elseif ($codigo)
        <section><p>La escuela seleccionada no tiene un plan disponible.</p></section>
    @endif
</main>
</body>
</html>
