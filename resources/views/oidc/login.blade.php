<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Iniciar sesión · Campus</title>
  <style>
    body{font-family:system-ui,sans-serif;background:#f3f5f9;display:grid;place-items:center;min-height:100vh;margin:0}
    form{background:#fff;padding:2rem;border-radius:12px;width:min(92vw,380px);box-shadow:0 4px 24px #0001}
    label{display:block;margin-top:1rem;font-size:.9rem}
    input{width:100%;padding:.6rem;margin-top:.25rem;border:1px solid #bbb;border-radius:8px;box-sizing:border-box}
    button{margin-top:1.5rem;width:100%;padding:.7rem;border:0;border-radius:8px;background:#1f4fd8;color:#fff;font-size:1rem;cursor:pointer}
    .err{color:#b00020;font-size:.9rem;margin-top:.75rem} a{font-size:.85rem}
  </style>
</head>
<body>
  <form method="POST" action="{{ route('oidc.login.submit') }}">
    @csrf
    <h1 style="margin:0;font-size:1.3rem">Iniciar sesión</h1>
    <label>Correo institucional
      <input type="email" name="correo" value="{{ old('correo') }}" required autofocus autocomplete="username">
    </label>
    <label>Contraseña
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    @error('correo')<div class="err" role="alert">{{ $message }}</div>@enderror
    <button type="submit">Entrar</button>
    <p><a href="{{ config('notificaciones.frontend_url') }}/recuperar">¿Olvidaste tu contraseña?</a></p>
  </form>
</body>
</html>
