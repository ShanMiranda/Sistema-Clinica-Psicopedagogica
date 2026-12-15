@extends('layouts.publico', ['tituloPagina' => 'Iniciar sesión'])
@section('contenido')
<main class="login-fondo">
    <div class="login-marco">
        <div class="login-alertas">@include('parciales.mensajes')</div>
        <div class="login-anillo">
            <form method="POST" action="{{ route('login.store') }}" class="login-tarjeta formulario" id="loginForm" novalidate>
                @csrf
                <div class="avatar-login"><svg class="ico"><use href="#i-perfil"/></svg></div>
                <h1>Iniciar sesión</h1>
                <div class="campo @error('correo') con-error @enderror">
                    <label for="correo">Correo electrónico:</label>
                    <input type="email" id="correo" name="correo" value="{{ old('correo') }}" required autocomplete="username" autofocus>
                </div>
                <div class="campo">
                    <label for="contrasena">Contraseña:</label>
                    <input type="password" id="contrasena" name="contrasena" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-iniciar">Iniciar</button>
                <a href="{{ route('password.request') }}" class="login-olvido">¿Olvidaste tu contraseña?</a>
            </form>
        </div>
        <a href="{{ route('inicio') }}" class="btn-borde btn-peq login-volver">‹ Inicio</a>
        <a href="{{ route('registro') }}" class="btn-suave btn-peq login-registro">Registrarme</a>
    </div>
</main>
@endsection