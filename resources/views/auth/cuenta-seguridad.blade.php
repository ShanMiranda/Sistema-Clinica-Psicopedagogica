@extends('layouts.publico', ['tituloPagina' => 'Contraseña de seguridad'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro" style="max-width:680px">
    <div class="registro-tarjeta" style="margin-top:50px">
        <p class="etiqueta">Coordinación</p>
        <h2>Contraseña de seguridad</h2>
        @include('parciales.mensajes')
        <p class="texto-suave">Esta contraseña es <strong>distinta</strong> a la de acceso. Se te pedirá para autorizar modificaciones críticas: corregir citas pasadas, reactivar cuentas, cambiar datos de identidad o corregir bitácoras fuera de plazo. Se verifica en el servidor y se guarda cifrada.</p>
        <form method="POST" action="{{ route('cuenta.seguridad.guardar') }}" class="formulario">
            @csrf
            <div class="campo"><label for="contrasena_acceso" class="requerido">Tu contraseña de acceso</label><input type="password" id="contrasena_acceso" name="contrasena_acceso" required autocomplete="current-password"></div>
            <div class="campo"><label for="seguridad" class="requerido">Nueva contraseña de seguridad</label><input type="password" id="seguridad" name="seguridad" required minlength="10" autocomplete="new-password"></div>
            <div class="campo"><label for="seguridad_confirmation" class="requerido">Confirmar contraseña de seguridad</label><input type="password" id="seguridad_confirmation" name="seguridad_confirmation" required autocomplete="new-password"></div>
            <div class="acciones fin"><button class="btn" type="submit">Guardar</button></div>
        </form>
    </div>
</main>
@endsection