<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5;">
  <h2>Bienvenido/a, {{ $usuario->nombres }}</h2>
  <p>Se creó tu cuenta institucional ({{ $usuario->codigo }}). Para activarla y definir tu contraseña, haz clic en el siguiente enlace:</p>
  <p style="margin: 24px 0;">
    <a href="{{ $enlaceActivacion }}" style="background:#1e3a8a;color:#fff;padding:12px 20px;text-decoration:none;border-radius:6px;font-weight:bold;">
      Activar mi cuenta
    </a>
  </p>
  <p style="font-size: 13px; color: #475569;">
    Este enlace vence en {{ $horasVigencia }} horas y solo puede utilizarse una vez.<br>
    Si el botón no funciona, copia esta URL en tu navegador:<br>
    {{ $enlaceActivacion }}
  </p>
</body>
</html>
