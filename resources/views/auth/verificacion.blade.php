@extends('layouts.publico', ['tituloPagina' => 'Verificación en dos pasos'])
@section('contenido')
<main class="login-fondo">
    <div class="login-marco">
        <div class="login-alertas">@include('parciales.mensajes')</div>
        <div class="login-anillo">
            <form method="POST" action="{{ route('login.verificar') }}" class="login-tarjeta formulario" novalidate>
                @csrf
                <div class="avatar-login"><svg class="ico"><use href="#i-candado"/></svg></div>
                <h1>Verificación</h1>
                <p class="texto-suave texto-peq" style="text-align:center">Escribe el código de 6 dígitos que muestra tu aplicación autenticadora. Si no tienes el teléfono, usa uno de tus códigos de recuperación.</p>
                <div class="campo @error('codigo') con-error @enderror">
                    <label for="codigo">Código:</label>
                    <input id="codigo" name="codigo" required autocomplete="one-time-code" inputmode="text" maxlength="20" autofocus>
                </div>
                <button type="submit" class="btn btn-iniciar">Verificar</button>
            </form>
        </div>
        <a href="{{ route('login') }}" class="btn-borde btn-peq login-volver">‹ Iniciar sesión</a>
    </div>
</main>
@endsection