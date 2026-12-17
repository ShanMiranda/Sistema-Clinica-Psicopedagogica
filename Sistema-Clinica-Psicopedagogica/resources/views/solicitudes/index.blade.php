@extends('layouts.app', ['tituloPagina' => 'Solicitudes de registro'])
@section('encabezado')
    <x-encabezado titulo="Solicitudes de registro" etiqueta="Personal · Incorporación" descripcion="Revisa la información y documentación de los especialistas antes de activar su cuenta." />
@endsection
@section('contenido')
<section class="panel">
    <div class="pestanas">
        @foreach (['pendiente' => 'Pendientes', 'aprobada' => 'Aprobadas', 'rechazada' => 'Rechazadas', 'todas' => 'Todas'] as $k => $t)
            <a href="{{ route('solicitudes.index', ['estado' => $k]) }}" class="{{ $estado === $k ? 'activa' : '' }}">{{ $t }} @if ($k !== 'todas')({{ $conteo[$k] ?? 0 }})@endif</a>
        @endforeach
    </div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Solicitante</th><th>Puesto solicitado</th><th>Tipo</th><th>Enviada</th><th>Estado</th><th>Revisó</th><th></th></tr></thead>
            <tbody>
            @forelse ($solicitudes as $s)
                <tr>
                    <td><strong>{{ $s->usuario->nombre_completo }}</strong><br><span class="texto-suave texto-peq">{{ $s->usuario->correo }}</span></td>
                    <td>{{ $s->rolSolicitado->nombre }}</td>
                    <td>{{ \App\Models\PerfilPersonal::TIPOS[$s->usuario->perfil?->tipo_perfil] ?? '—' }}</td>
                    <td>{{ $s->enviada_en->format('d/m/Y H:i') }}</td>
                    <td><x-estado :valor="$s->estado" /></td>
                    <td class="texto-peq">{{ $s->revisor?->nombre_corto ?? '—' }}</td>
                    <td><a href="{{ route('solicitudes.show', $s) }}" class="btn-suave btn-peq">{{ $s->estado === 'pendiente' ? 'Revisar' : 'Ver' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="vacio">No hay solicitudes en esta categoría.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $solicitudes->links() }}
</section>
@endsection