@extends('layouts.sistema', ['tituloPagina' => 'Mi cuenta Root'])
@section('titulo', 'Mi cuenta Root')
@section('descripcion', 'Cuenta técnica única. La recuperación de acceso solo es posible desde la consola del servidor (clinica:root-recuperar).')
@section('contenido')
@if ($codigosNuevos)
    <section class="panel">
        <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div><strong>Guarda estos códigos fuera del servidor.</strong> Cada uno sirve una sola vez y no se volverán a mostrar.</div></div>
        <div class="codigos-recuperacion">@foreach ($codigosNuevos as $c)<span>{{ $c }}</span>@endforeach</div>
    </section>
@endif
<div class="rejilla rejilla-2">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Cuenta</p><h2>Datos de acceso</h2></div></div>
        <dl class="datos">
            <dt>Correo</dt><dd>{{ $yo->correo }}</dd>
            <dt>Segundo factor</dt><dd>{{ $yo->tieneDosFactores() ? 'Activo desde '.$yo->dos_factores_activado_en->format('d/m/Y') : 'No configurado' }}</dd>
            <dt>Códigos de recuperación disponibles</dt><dd>{{ $codigosRestantes }} de {{ \App\Services\DosFactores::CODIGOS_RECUPERACION }}</dd>
            <dt>Sesiones abiertas</dt><dd>{{ $sesiones }} (la cuenta Root solo admite una)</dd>
            <dt>Cierre por inactividad</dt><dd>{{ \App\Models\Configuracion::valor('root_inactividad_minutos', 15) }} minutos</dd>
        </dl>
        <form method="POST" action="{{ route('sistema.cuenta.codigos') }}" data-confirmar="Los códigos de recuperación actuales dejarán de funcionar." style="margin-top:14px">@csrf<button class="btn-suave" type="submit">Generar códigos de recuperación nuevos</button></form>
    </section>
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Seguridad</p><h2>Cambiar contraseña</h2><p>Mínimo 12 caracteres con mayúsculas, minúsculas, números y símbolos. Se cierran las demás sesiones.</p></div></div>
        <form method="POST" action="{{ route('sistema.cuenta.contrasena') }}" class="formulario">
            @csrf
            <div class="campo"><label for="actual" class="requerido">Contraseña actual</label><input type="password" id="actual" name="actual" required autocomplete="current-password">@include('parciales.error', ['campo' => 'actual'])</div>
            <div class="campo"><label for="nueva" class="requerido">Nueva contraseña</label><input type="password" id="nueva" name="nueva" required autocomplete="new-password" minlength="12">@include('parciales.error', ['campo' => 'nueva'])</div>
            <div class="campo"><label for="nueva_confirmation" class="requerido">Confirmación</label><input type="password" id="nueva_confirmation" name="nueva_confirmation" required autocomplete="new-password"></div>
            <button class="btn" type="submit">Guardar</button>
        </form>
    </section>
</div>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Accesos</p><h2>Últimos accesos de la cuenta</h2></div></div>
    <ul class="lista-limpia lista-items">
        @forelse ($historial as $m)
            <li><div>{{ $m->descripcion }}<div class="texto-suave texto-peq">{{ $m->created_at->format('d/m/Y H:i') }} · IP {{ $m->ip ?? '—' }} · {{ \App\Support\EtiquetasAuditoria::dispositivo($m->agente_usuario) }}</div></div><span class="pildora">{{ ucfirst($m->resultado) }}</span></li>
        @empty
            <li class="texto-suave">Sin registros.</li>
        @endforelse
    </ul>
</section>
@endsection