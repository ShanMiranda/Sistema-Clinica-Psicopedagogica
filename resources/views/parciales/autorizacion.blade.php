{{--
    Bloque de autorización para operaciones críticas.
    - Coordinador: escribe su propia contraseña de seguridad.
    - Otros usuarios: el coordinador la escribe aquí (presencial) o se envía una solicitud remota.
    La verificación ocurre SIEMPRE en el servidor.
--}}
@php($soyCoordinador = auth()->user()->tienePermiso('autorizaciones.aprobar'))
@php($px = $prefijo ?? 'aut')
<fieldset class="seccion-form" data-autorizacion>
    <h3><svg class="ico"><use href="#i-candado"/></svg> Autorización del coordinador</h3>
    <p class="texto-suave texto-peq">{{ $explicacion ?? 'Esta es una modificación crítica: queda registrada en la auditoría con la justificación y quien la autorizó.' }}</p>

    <div class="campo" style="margin-bottom:14px">
        <label for="{{ $px }}_justificacion" class="requerido">Justificación</label>
        <textarea id="{{ $px }}_justificacion" name="autorizacion[justificacion]" required minlength="10" maxlength="2000" style="min-height:70px">{{ old('autorizacion.justificacion') }}</textarea>
        @include('parciales.error', ['campo' => 'autorizacion.justificacion'])
    </div>

    @if ($soyCoordinador)
        <input type="hidden" name="autorizacion[modo]" value="presencial">
        <div class="campo">
            <label for="{{ $px }}_contrasena" class="requerido">Tu contraseña de seguridad</label>
            <input type="password" id="{{ $px }}_contrasena" name="autorizacion[contrasena]" required autocomplete="off">
            @include('parciales.error', ['campo' => 'autorizacion.contrasena'])
        </div>
    @else
        <div class="opciones-pildora" style="margin-bottom:14px">
            <label><input type="radio" name="autorizacion[modo]" value="presencial" @checked(old('autorizacion.modo', 'presencial') === 'presencial')><span>El coordinador está presente</span></label>
            <label><input type="radio" name="autorizacion[modo]" value="remota" @checked(old('autorizacion.modo') === 'remota')><span>Enviar solicitud remota</span></label>
        </div>
        <div class="campos" data-modo="presencial">
            <div class="campo"><label for="{{ $px }}_correo" class="requerido">Correo del coordinador</label><input type="email" id="{{ $px }}_correo" name="autorizacion[correo]" value="{{ old('autorizacion.correo') }}" autocomplete="off"></div>
            <div class="campo"><label for="{{ $px }}_contrasena" class="requerido">Contraseña de seguridad del coordinador</label><input type="password" id="{{ $px }}_contrasena" name="autorizacion[contrasena]" autocomplete="off">
                @include('parciales.error', ['campo' => 'autorizacion.contrasena'])</div>
        </div>
        <div data-modo="remota" class="alerta alerta-info oculto" style="margin:0">
            <svg class="ico"><use href="#i-info"/></svg>
            <div>Se enviará la solicitud con el cambio exacto a la coordinación. Cuando la aprueben, el cambio se aplicará en ese momento y recibirás una notificación.</div>
        </div>
    @endif
</fieldset>