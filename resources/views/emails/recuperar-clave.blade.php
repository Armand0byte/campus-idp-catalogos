<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5;">
  <h2>Solicitud de recuperación de contraseña</h2>
  <p>Hola {{ $usuario->nombres }}, recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>
  <p style="margin: 24px 0;">
    <a href="{{ $enlaceRecuperacion }}" style="background:#1e3a8a;color:#fff;padding:12px 20px;text-decoration:none;border-radius:6px;font-weight:bold;">
      Restablecer contraseña
    </a>
  </p>
  <p style="font-size: 13px; color: #475569;">
    Este enlace expira en {{ $minutosVigencia }} minutos. Si no solicitaste este cambio, ignora este mensaje.<br>
    URL directa: {{ $enlaceRecuperacion }}
  </p>
</body>
</html>
