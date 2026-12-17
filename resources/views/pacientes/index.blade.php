@extends('layouts.app', ['tituloPagina' => 'Pacientes'])
@section('encabezado')
    <x-encabezado titulo="Directorio de Pacientes y Expedientes" etiqueta="Clínica Psicopedagógica · Gestión clínica"
        descripcion="{{ auth()->user()->tienePermiso('pacientes.ver_todos') ? 'Todos los expedientes de la clínica.' : 'Pacientes asignados y de las sesiones en que participas.' }}">
        @can('pacientes.crear')<a href="{{ route('pacientes.create') }}" class="btn"><svg class="ico"><use href="#i-mas"/></svg>Nuevo paciente</a>@endcan
    </x-encabezado>
@endsection
@section('contenido')
<div class="metricas">
    <x-metrica rotulo="Pacientes registrados" :valor="$metricas['total']" detalle="Expedientes visibles para ti" />
    <x-metrica rotulo="Expedientes activos" :valor="$metricas['activos']" detalle="En atención" tono="exito" />
    <x-metrica rotulo="Sin cuestionario inicial" :valor="$metricas['sin_cuestionario']" detalle="Pendientes de pre-diagnóstico" tono="aviso" />
    <x-metrica rotulo="Seguimiento clínico" :valor="$metricas['citas_hoy']" detalle="Citas de hoy" :href="route('calendario')" />
</div>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Directorio</p><h2>Listado de casos</h2><p>Busca un paciente y abre su expediente.</p></div><span class="pildora">{{ $pacientes->total() }} pacientes</span></div>
    <form method="GET" class="barra-busqueda">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre, folio, CURP o tutor…" aria-label="Buscar paciente">
        <select name="area" aria-label="Área clínica"><option value="">Todas las áreas</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected(request('area') == $a->id)>{{ $a->nombre }}</option>@endforeach</select>
        <select name="estado" aria-label="Estado del expediente"><option value="">Activos y suspendidos</option>@foreach (\App\Models\Paciente::ESTADOS as $k => $t)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $t }}</option>@endforeach</select>
        @if (auth()->user()->puedeSerResponsable())
            <select name="asignados" aria-label="Ver pacientes"><option value="">Ver: todos</option><option value="1" @selected(request()->boolean('asignados'))>Ver: mis pacientes</option></select>
        @endif
        <button class="btn-suave" type="submit"><svg class="ico"><use href="#i-buscar"/></svg>Buscar</button>
    </form>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Folio</th><th>Paciente</th><th>Edad</th><th>Área clínica</th><th>Tutor principal</th><th>Especialistas</th><th>Registro</th><th>Expediente</th><th>Plan de intervención</th><th></th></tr></thead>
            <tbody>
            @forelse ($pacientes as $p)
                <tr>
                    <td class="texto-peq"><strong>{{ $p->folio }}</strong></td>
                    <td><strong>{{ $p->nombre_completo }}</strong>
                        @unless ($p->cuestionario_completado)<br><span class="texto-suave texto-peq">Cuestionario pendiente</span>@endunless</td>
                    <td>{{ $p->edad_legible }}</td>
                    <td>@if ($p->area)<span class="chip-color" style="background:{{ $p->area->color }}"></span>{{ $p->area->nombre }}@else — @endif</td>
                    <td class="texto-peq">{{ $p->tutorPrincipal()?->nombre_completo ?? '—' }}<br>{{ $p->tutorPrincipal()?->telefono_celular }}</td>
                    <td class="texto-peq">{{ $p->especialistasAsignados->map->nombre_corto->implode(', ') ?: '—' }}</td>
                    <td class="texto-peq">{{ $p->created_at->format('d/m/Y') }}<br>{{ $p->registrador?->nombre_corto }}</td>
                    <td><x-estado :valor="$p->estado_expediente" :etiquetas="\App\Models\Paciente::ESTADOS" /></td>
                    <td class="texto-peq">@if ($p->planVigente)<a href="{{ route('pacientes.show', [$p, 'pestana' => 'plan']) }}" class="btn-texto">Ver</a>@else<span class="texto-suave">No disponible</span>@endif</td>
                    <td><a href="{{ route('pacientes.show', $p) }}" class="btn-suave btn-peq">Abrir</a></td>
                </tr>
            @empty
                <tr><td colspan="10" class="vacio">No se encontraron pacientes.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $pacientes->links() }}
</section>
@endsection
