<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen bg-slate-50 p-8 font-sans text-slate-900">
    <main class="mx-auto mt-12 max-w-xl rounded-xl border border-slate-200 bg-white p-8">
        <h1 class="text-2xl font-semibold">{{ config('app.name') }}</h1>
        <p class="mt-3">Entorno de desarrollo de los servicios de identidad y catálogos.</p>
        <a class="mt-6 inline-block text-blue-700 underline" href="{{ url('/up') }}">Comprobar que Laravel responde</a>
    </main>
</body>
</html>
