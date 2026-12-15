@extends('layouts.app', ['tituloPagina' => 'Autorizaciones'])
@section('encabezado')
    <x-encabezado titulo="Autorizaciones críticas" etiqueta="Supervisión" :descripcion="$esAprobador ? 'Solicitudes de modificaciones críticas del personal y su historial.' : 'Tus solicitudes de autorización al coordinador.'" />
@endsection
@section('contenido')
@if ($esAprobador)
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Requieren tu decisión</p><h2>Pendientes ({{ $pendientes->count() }})</h2></div></div>
    <ul class="lista-limpia lista-items">
        @forelse ($pendientes as $s)
            <li><div><strong>{{ app(\App\Services\Autorizaciones::class)->operacion($s->operacion)->etiqueta() }}</strong>
                <div class="texto-suave texto-peq">{{ $s->solicitante->nombre_completo }} · {{ $s->created_at->diffForHumans() }} · «{{ \Illuminate\Support\Str::limit($s->justificacion, 90) }}»</div></div>
                <a href="{{ route('autorizaciones.show', $s) }}" class="btn btn-peq">Revisar</a></li>
        @empty
            <li class="texto-suave">No hay solicitudes pendientes.</li>
        @endforelse
    </ul>
</section>
@endif
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Historial</p><h2>Solicitudes</h2></div>
        <form method="GET"><select name="estado" data-enviar-al-cambiar aria-label="Estado"><option value="">Todos los estados</option>@foreach (\App\Models\SolicitudAutorizacion::ESTADOS as $k => $t)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $t }}</option>@endforeach</select></form></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Operación</th><th>Solicitó</th><th>Canal</th><th>Decidió</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($solicitudes as $s)
                <tr><td>{{ $s->created_at->format('d/m/Y H:i') }}</td><td>{{ app(\App\Services\Autorizaciones::class)->operacion($s->operacion)->etiqueta() }}</td>
                    <td>{{ $s->solicitante->nombre_corto }}</td><td>{{ ucfirst($s->canal) }}</td><td>{{ $s->decisor?->nombre_corto ?? '—' }}</td>
                    <td><x-estado :valor="$s->estado" :etiquetas="\App\Models\SolicitudAutorizacion::ESTADOS" /></td>
                    <td><a href="{{ route('autorizaciones.show', $s) }}" class="btn-texto">Ver</a></td></tr>
            @empty
                <tr><td colspan="7" class="vacio">Sin solicitudes.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $solicitudes->links() }}
</section>
@endsection