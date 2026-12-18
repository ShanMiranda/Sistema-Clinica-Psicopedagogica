@extends('layouts.app', ['tituloPagina' => 'Autorización'])
@php($yo = auth()->user())
@section('encabezado')
    <x-encabezado :titulo="$operacion->etiqueta()" etiqueta="Autorización · {{ \App\Models\SolicitudAutorizacion::ESTADOS[$solicitud->estado] }}" :descripcion="'Solicitada por '.$solicitud->solicitante->nombre_completo.' el '.$solicitud->created_at->format('d/m/Y H:i').' · canal '.$solicitud->canal">
        <a href="{{ route('autorizaciones.index') }}" class="btn-borde" data-regresar>‹ Autorizaciones</a>
    </x-encabezado>
@endsection
@section('contenido')
@if ($cambioDesdeSolicitud)
    <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>El registro cambió desde que se envió esta solicitud. No se podrá aplicar: recházala y pide que se envíe una nueva con los datos actuales.</div></div>
@endif
<div class="rejilla rejilla-principal">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Cambio solicitado (exacto)</p><h2>Detalle</h2></div><x-estado :valor="$solicitud->estado" :etiquetas="\App\Models\SolicitudAutorizacion::ESTADOS" /></div>
        <dl class="datos">
            @foreach ($detalle as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach
            <dt>Justificación</dt><dd style="font-weight:400">{{ $solicitud->justificacion }}</dd>
            @if ($solicitud->decisor)<dt>Decisión</dt><dd>{{ $solicitud->decisor->nombre_completo }} · {{ $solicitud->decidida_en?->format('d/m/Y H:i') }}@if ($solicitud->notas_decision)<br><span style="font-weight:400">{{ $solicitud->notas_decision }}</span>@endif</dd>@endif
            <dt>Vigencia</dt><dd>{{ in_array($solicitud->estado, ['aprobada', 'pendiente']) ? 'Hasta '.$solicitud->expira_en->format('d/m/Y H:i') : '—' }}</dd>
            @if ($solicitud->valores_actuales && in_array($solicitud->estado, ['pendiente', 'rechazada', 'cancelada', 'expirada']))
                <dt>Valores al solicitar</dt><dd style="font-weight:400">@foreach ($solicitud->valores_actuales as $k => $v){{ ucfirst(str_replace('_', ' ', $k)) }}: {{ $v ?? '—' }}@unless ($loop->last) · @endunless @endforeach</dd>
            @endif
            @if ($solicitud->usada_en)<dt>Aplicada</dt><dd>{{ $solicitud->usada_en->format('d/m/Y H:i') }}</dd>@endif
        </dl>
    </section>
    <aside>
        @if ($solicitud->estado === 'pendiente' && $yo->tienePermiso('autorizaciones.aprobar'))
            <form method="POST" action="{{ route('autorizaciones.aprobar', $solicitud) }}" class="panel formulario">
                @csrf
                <div class="panel-cabecera"><div><p class="etiqueta">Coordinación</p><h3>Aprobar y aplicar</h3><p>Al aprobar, el cambio se aplica de inmediato a nombre de quien lo solicitó. Se verifica tu contraseña de seguridad en el servidor.</p></div></div>
                <div class="campo"><label for="contrasena_seguridad" class="requerido">Contraseña de seguridad</label><input type="password" id="contrasena_seguridad" name="contrasena_seguridad" required autocomplete="off">@include('parciales.error', ['campo' => 'contrasena_seguridad'])</div>
                <div class="campo"><label for="notas">Notas</label><textarea id="notas" name="notas" style="min-height:60px"></textarea></div>
                <button class="btn" type="submit">Aprobar y aplicar</button>
            </form>
            <form method="POST" action="{{ route('autorizaciones.rechazar', $solicitud) }}" class="panel formulario">
                @csrf
                <div class="campo"><label for="motivo" class="requerido">Motivo del rechazo</label><textarea id="motivo" name="motivo" required minlength="5" style="min-height:60px"></textarea></div>
                <button class="btn-peligro" type="submit">Rechazar</button>
            </form>
        @endif
        @if ($solicitud->solicitada_por === $yo->id)
            @if ($solicitud->estado === 'aprobada')
                <form method="POST" action="{{ route('autorizaciones.ejecutar', $solicitud) }}" class="panel formulario" data-confirmar="Se aplicará exactamente el cambio autorizado. Solo puede hacerse una vez.">
                    @csrf
                    <div class="panel-cabecera"><div><p class="etiqueta">Autorizada</p><h3>Aplicar el cambio</h3><p>Válida hasta {{ $solicitud->expira_en->format('d/m/Y H:i') }}.</p></div></div>
                    @include('parciales.error', ['campo' => 'autorizacion'])
                    <button class="btn" type="submit">Aplicar ahora</button>
                </form>
            @endif
            @if (in_array($solicitud->estado, ['pendiente', 'aprobada']))
                <form method="POST" action="{{ route('autorizaciones.cancelar', $solicitud) }}" class="panel" data-confirmar="¿Cancelar esta solicitud?">@csrf<button class="btn-borde" type="submit">Cancelar solicitud</button></form>
            @endif
        @endif
    </aside>
</div>
@endsection