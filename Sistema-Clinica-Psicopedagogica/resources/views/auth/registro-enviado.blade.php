@extends('layouts.publico', ['tituloPagina' => 'Solicitud enviada'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro">
    <div class="registro-tarjeta" style="max-width:720px;margin:60px auto;text-align:center">
        <div class="avatar grande" style="margin:0 auto 18px"><svg class="ico" style="width:44px;height:44px"><use href="#i-check"/></svg></div>
        <h2>¡Solicitud enviada!</h2>
        <p class="texto-suave">Tu información y documentos se registraron con estado <strong>pendiente</strong>. La coordinación de la clínica revisará tu solicitud.</p>
        <p class="texto-suave">Cuando sea aprobada podrás iniciar sesión con el correo y la contraseña que registraste. Si fuera rechazada, verás el motivo al intentar ingresar y podrás corregir y volver a enviar tu solicitud.</p>
        <div class="acciones" style="justify-content:center;margin-top:22px">
            <a href="{{ route('login') }}" class="btn">Ir al inicio de sesión</a>
            <a href="{{ route('inicio') }}" class="btn-borde">Volver al inicio</a>
        </div>
    </div>
</main>
@endsection