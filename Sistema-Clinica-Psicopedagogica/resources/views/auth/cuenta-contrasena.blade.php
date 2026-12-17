@extends('layouts.publico', ['tituloPagina' => 'Cambiar contraseña'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro" style="max-width:620px">
    <div class="registro-tarjeta" style="margin-top:50px">
        <p class="etiqueta">Seguridad de la cuenta</p>
        <h2>Define tu contraseña</h2>
        @include('parciales.mensajes')
        <p class="texto-suave">Por seguridad, debes reemplazar la contraseña temporal antes de continuar. Usa al menos 10 caracteres con letras y números.</p>
        <form method="POST" action="{{ route('cuenta.contrasena.guardar') }}" class="formulario">
            @csrf
            <div class="campo"><label for="actual" class="requerido">Contraseña actual (temporal)</label><input type="password" id="actual" name="actual" required autocomplete="current-password"></div>
            <div class="campo"><label for="nueva" class="requerido">Nueva contraseña</label><input type="password" id="nueva" name="nueva" required minlength="10" autocomplete="new-password"></div>
            <div class="campo"><label for="nueva_confirmation" class="requerido">Confirmar nueva contraseña</label><input type="password" id="nueva_confirmation" name="nueva_confirmation" required autocomplete="new-password"></div>
            <div class="acciones fin">
                <button class="btn" type="submit">Guardar contraseña</button>
            </div>
        </form>
        <form method="POST" action="{{ route('logout') }}" style="margin-top:12px">@csrf<button class="btn-texto" type="submit">Cerrar sesión</button></form>
    </div>
</main>
@endsection