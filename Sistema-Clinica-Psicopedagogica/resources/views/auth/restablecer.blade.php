@extends('layouts.publico', ['tituloPagina' => 'Nueva contraseña'])
@section('contenido')
<main class="login-fondo">
    <div class="login-marco">
        <div class="login-alertas">@include('parciales.mensajes')</div>
        <div class="login-anillo">
            <form method="POST" action="{{ route('password.update') }}" class="login-tarjeta formulario" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="avatar-login"><svg class="ico"><use href="#i-candado"/></svg></div>
                <h1>Nueva contraseña</h1>
                <div class="campo @error('correo') con-error @enderror">
                    <label for="correo">Correo electrónico:</label>
                    <input type="email" id="correo" name="correo" value="{{ old('correo', $correo) }}" required autocomplete="username">
                </div>
                <div class="campo @error('contrasena') con-error @enderror">
                    <label for="contrasena">Nueva contraseña:</label>
                    <input type="password" id="contrasena" name="contrasena" required autocomplete="new-password" minlength="10">
                    <span class="ayuda">Mínimo 10 caracteres, con letras y números.</span>
                </div>
                <div class="campo">
                    <label for="contrasena_confirmation">Confirma la contraseña:</label>
                    <input type="password" id="contrasena_confirmation" name="contrasena_confirmation" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-iniciar">Guardar contraseña</button>
            </form>
        </div>
        <a href="{{ route('login') }}" class="btn-borde btn-peq login-volver">‹ Iniciar sesión</a>
    </div>
</main>
@endsection