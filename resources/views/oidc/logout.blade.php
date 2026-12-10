<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><title>Cerrar sesiones · Campus</title></head>
<body>
  <form method="post" action="{{ route('oidc.logout.submit') }}">
    @csrf
    <p>¿Cerrar todas tus sesiones de Campus?</p>
    <button type="submit">Cerrar sesiones</button>
  </form>
</body>
</html>
