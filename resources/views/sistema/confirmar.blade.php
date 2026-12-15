@extends('layouts.sistema', ['tituloPagina' => 'Confirmar identidad'])
@section('titulo', 'Confirmar identidad')
@section('descripcion', 'Las acciones críticas exigen confirmar tu contraseña y un código del segundo factor. La confirmación vale 5 minutos.')
@section('contenido')
<section class="panel" style="max-width:520px">
    <form method="POST" action="{{ route('sistema.confirmar.guardar') }}" class="formulario">
        @csrf
        <div class="campo"><label for="contrasena" class="requerido">Contraseña</label><input type="password" id="contrasena" name="contrasena" required autocomplete="current-password" autofocus></div>
        <div class="campo"><label for="codigo" class="requerido">Código de la aplicación (o de recuperación)</label><input id="codigo" name="codigo" required autocomplete="one-time-code" maxlength="20">@include('parciales.error', ['campo' => 'codigo'])</div>
        <button class="btn" type="submit">Confirmar</button>
    </form>
</section>
@endsection