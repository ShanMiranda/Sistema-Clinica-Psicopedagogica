@extends('layouts.sistema', ['tituloPagina' => 'Consola técnica'])
@section('titulo', 'Panel técnico')
@section('descripcion', 'Estado general del sistema, alertas y actividad reciente de la consola.')
@section('contenido')
<div class="alertas-consola">
    @forelse ($alertas as [$tipo, $texto])
        <div class="alerta alerta-{{ $tipo === 'peligro' ? 'error' : ($tipo === 'aviso' ? 'aviso' : 'info') }}"><svg class="ico"><use href="#i-{{ $tipo === 'info' ? 'info' : 'alerta' }}"/></svg><div>{{ $texto }}</div></div>
    @empty
        <div class="alerta alerta-exito"><svg class="ico"><use href="#i-check"/></svg><div>Sin alertas: respaldos al día, sin migraciones pendientes ni errores recientes.</div></div>
    @endforelse
</div>
<div class="metricas">
    @foreach ($cifras as $rotulo => $valor)
        <x-metrica :rotulo="$rotulo" :valor="$valor" />
    @endforeach
</div>
<div class="rejilla rejilla-2">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Respaldos</p><h2>Último respaldo</h2></div><a href="{{ route('sistema.respaldos') }}" class="btn-suave btn-peq">Respaldos</a></div>
        @if ($ultimoRespaldo)
            <dl class="datos">
                <dt>Nombre</dt><dd>{{ $ultimoRespaldo['nombre'] }}</dd>
                <dt>Creado</dt><dd>{{ \Carbon\Carbon::parse($ultimoRespaldo['creado_en'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $ultimoRespaldo['origen'] }}</dd>
                <dt>Verificación</dt><dd>{{ ($ultimoRespaldo['verificacion']['correcto'] ?? null) === true ? 'Correcta' : (($ultimoRespaldo['verificacion']['correcto'] ?? null) === false ? 'Con problemas' : 'Sin verificar') }}</dd>
            </dl>
        @else
            <p class="texto-suave">Aún no hay respaldos.</p>
        @endif
    </section>
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Historial Root</p><h2>Acciones recientes de la consola</h2></div><a href="{{ route('sistema.auditoria', ['vista' => 'root']) }}" class="btn-suave btn-peq">Ver todo</a></div>
        <ul class="lista-limpia lista-items">
            @forelse ($recientes as $m)
                <li><div>{{ $m->descripcion }}<div class="texto-suave texto-peq">{{ $m->created_at->format('d/m/Y H:i') }} · {{ \App\Support\EtiquetasAuditoria::accion($m->accion) }}</div></div>
                    <x-estado :valor="$m->resultado === 'exito' ? 'completada' : 'rechazada'" :etiquetas="['completada' => 'Éxito', 'rechazada' => ucfirst($m->resultado)]" /></li>
            @empty
                <li class="texto-suave">Sin acciones registradas.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection