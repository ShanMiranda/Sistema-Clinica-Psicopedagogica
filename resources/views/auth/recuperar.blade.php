@extends('layouts.publico', ['tituloPagina' => 'Recuperar contraseña'])
@section('contenido')
<main class="login-fondo">
    <div class="login-marco">
        <div class="login-alertas">@include('parciales.mensajes')</div>
        <div class="login-anillo">
            <form method="POST" action="{{ route('password.email') }}" class="login-tarjeta formulario" novalidate>
                @csrf
                <div class="avatar-login"><svg class="ico"><use href="#i-llave"/></svg></div>
                <h1>Recuperar contraseña</h1>
                <p class="texto-suave texto-peq" style="text-align:center">Escribe el correo con el que inicias sesión. Si la cuenta está activa, te enviaremos un enlace para elegir una contraseña nueva.</p>
                <div class="campo @error('correo') con-error @enderror">
                    <label for="correo">Correo electrónico:</label>
                    <input type="email" id="correo" name="correo" value="{{ old('correo') }}" required autocomplete="username" autofocus>
                </div>
                <button type="submit" class="btn btn-iniciar">Enviar enlace</button>
                <p class="texto-suave texto-peq" style="text-align:center;margin:0">La contraseña de seguridad del coordinador no se recupera por correo: solicítala a otro coordinador o al equipo técnico.</p>
            </form>
        </div>
        <a href="{{ route('login') }}" class="btn-borde btn-peq login-volver">‹ Iniciar sesión</a>
    </div>
</main>
@endsection