<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Restablecer contraseña</title></head>
<body style="margin:0;padding:24px;background:#F6F0FA;font-family:Arial,Helvetica,sans-serif;color:#3C3345">
    <div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #DED2E7;border-radius:14px;padding:28px">
        <p style="margin:0 0 6px;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#9A78C4;font-weight:bold">Clínica Psicopedagógica Jean Piaget</p>
        <h1 style="margin:0 0 16px;font-size:20px">Restablecer tu contraseña</h1>
        <p>Hola, {{ $nombre }}:</p>
        <p>Recibimos una solicitud para restablecer la contraseña de acceso de tu cuenta. Para elegir una nueva, abre este enlace:</p>
        <p style="margin:22px 0"><a href="{{ $enlace }}" style="background:#9A78C4;color:#fff;padding:12px 18px;border-radius:10px;text-decoration:none;font-weight:bold">Elegir nueva contraseña</a></p>
        <p style="font-size:13px;color:#756A7C">El enlace vence en {{ $minutos }} minutos y solo puede usarse una vez. Si no lo pediste tú, ignora este correo: tu contraseña no cambiará.</p>
        <p style="font-size:12px;color:#756A7C;word-break:break-all">Si el botón no funciona, copia esta dirección en tu navegador:<br>{{ $enlace }}</p>
    </div>
</body>
</html>