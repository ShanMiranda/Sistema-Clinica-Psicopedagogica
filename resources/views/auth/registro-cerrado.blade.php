@extends('layouts.publico', ['tituloPagina' => 'Registro cerrado'])
@section('contenido')
<main class="login-fondo">
    <div class="login-marco">
        <div class="login-anillo">
            <div class="login-tarjeta">
                <div class="avatar-login"><svg class="ico"><use href="#i-info"/></svg></div>
                <h1>Registro no disponible</h1>
                <p class="texto-suave" style="text-align:center">Por el momento la clínica no está recibiendo solicitudes de registro de especialistas. Si necesitas una cuenta, comunícate directamente con la coordinación.</p>
            </div>
        </div>
        <a href="{{ route('inicio') }}" class="btn-borde btn-peq login-volver">‹ Inicio</a>
        <a href="{{ route('login') }}" class="btn-suave btn-peq login-registro">Iniciar sesión</a>
    </div>
</main>
@endsection