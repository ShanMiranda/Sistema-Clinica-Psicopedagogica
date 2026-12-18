@extends('layouts.app', ['tituloPagina' => 'Personal'])
@section('encabezado')
    <x-encabezado titulo="Equipo terapéutico" etiqueta="Sistema de Gestión Psicopedagógica · Administración" descripcion="Colaboradores, roles, estado de cuentas y supervisión de actividad.">
        @can('personal.gestionar')<a href="{{ route('personal.create') }}" class="btn"><svg class="ico"><use href="#i-usuario-mas"/></svg>Alta directa</a>@endcan
    </x-encabezado>
@endsection
@section('contenido')
<div class="metricas">
    @foreach (\App\Models\Usuario::ESTADOS as $clave => $texto)
        <x-metrica :rotulo="'Cuentas '.mb_strtolower($texto).'s'" :valor="$conteo[$clave] ?? 0" :href="route('personal.index', ['estado' => $clave])" detalle="Filtrar" :tono="$clave === 'pendiente' && ($conteo[$clave] ?? 0) ? 'aviso' : ($clave === 'suspendida' ? 'peligro' : null)" />
    @endforeach
</div>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Directorio</p><h2>Colaboradores</h2></div><span class="pildora">{{ $usuarios->total() }} registros</span></div>
    <form method="GET" class="barra-busqueda">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo…" aria-label="Buscar colaborador">
        <select name="rol" aria-label="Rol"><option value="">Todos los roles</option>@foreach ($roles as $r)<option value="{{ $r->clave }}" @selected(request('rol') === $r->clave)>{{ $r->nombre }}</option>@endforeach</select>
        <select name="estado" aria-label="Estado"><option value="">Todos los estados</option>@foreach (\App\Models\Usuario::ESTADOS as $k => $t)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $t }}</option>@endforeach</select>
        <button class="btn-suave" type="submit"><svg class="ico"><use href="#i-buscar"/></svg>Buscar</button>
    </form>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Colaborador</th><th>Correo</th><th>Roles</th><th>Tipo</th><th>Estado</th><th>Último acceso</th><th></th></tr></thead>
            <tbody>
            @forelse ($usuarios as $u)
                <tr>
                    <td><strong>{{ $u->nombre_completo }}</strong></td>
                    <td>{{ $u->correo }}</td>
                    <td>@forelse ($u->roles->sortBy('prioridad') as $r)<span class="pildora">{{ $r->nombre }}</span> @empty<span class="texto-suave">Sin rol</span>@endforelse</td>
                    <td>{{ \App\Models\PerfilPersonal::TIPOS[$u->perfil?->tipo_perfil] ?? '—' }}</td>
                    <td><x-estado :valor="$u->estado" :etiquetas="\App\Models\Usuario::ESTADOS" /></td>
                    <td class="texto-peq">{{ $u->ultimo_acceso_en?->diffForHumans() ?? 'Nunca' }}</td>
                    <td><a href="{{ route('personal.show', $u) }}" class="btn-texto">Ver expediente</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="vacio">No hay colaboradores con esos criterios.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $usuarios->links() }}
</section>
@endsection