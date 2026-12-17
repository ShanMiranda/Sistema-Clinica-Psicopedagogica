@extends('layouts.app', ['tituloPagina' => 'Instrumentos de evaluación'])
@section('encabezado')
    <x-encabezado titulo="Instrumentos de evaluación" etiqueta="Evaluaciones · Catálogo" :descripcion="$gestiona ? 'Configura los instrumentos, actívalos para aplicarlos o suspéndelos. Las evaluaciones ya aplicadas nunca se pierden.' : 'Consulta los instrumentos disponibles. Para iniciar una evaluación, abre el expediente del paciente.'">
        @if ($gestiona)<span class="pildora">{{ $pruebas->count() }} en la lista</span>@endif
    </x-encabezado>
@endsection
@section('contenido')
<div class="rejilla rejilla-principal">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Catálogo</p><h2>Instrumentos de evaluación</h2></div></div>
        <form method="GET" class="barra-busqueda">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o código…" aria-label="Buscar instrumento">
            <select name="area" aria-label="Área de evaluación"><option value="">Todas las áreas</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected(request('area') == $a->id)>{{ $a->nombre }}</option>@endforeach</select>
            <button class="btn-suave" type="submit">Buscar</button>
        </form>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Código</th><th>Nombre</th><th>Versión</th><th>Área</th><th>Preguntas</th>@if ($gestiona)<th>Aplicaciones</th><th>Estado</th>@endif<th></th></tr></thead>
                <tbody>
                @forelse ($pruebas as $p)
                    <tr><td>{{ $p->codigo }}</td><td><strong>{{ $p->nombre }}</strong></td><td>{{ $p->version }}</td><td>{{ $p->area?->nombre ?? '—' }}</td><td>{{ $p->preguntas_count }}</td>
                        @if ($gestiona)<td>{{ $p->evaluaciones_count }}</td>
                        <td><span class="estado {{ $p->activa ? 'estado-activa' : 'estado-borrador' }}">{{ $p->etiquetaEstado() }}</span></td>@endif
                        <td><a href="{{ route('pruebas.show', $p) }}" class="btn-texto">{{ $gestiona ? 'Configurar' : 'Ver' }}</a></td></tr>
                @empty
                    <tr><td colspan="{{ $gestiona ? 8 : 6 }}" class="vacio">{{ $gestiona ? 'El catálogo está vacío. Los instrumentos se integrarán cuando la clínica los proporcione.' : 'No hay instrumentos disponibles con esos criterios.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @if ($gestiona)
    <form method="POST" action="{{ route('pruebas.store') }}" class="panel formulario">
        @csrf
        <div class="panel-cabecera"><div><p class="etiqueta">Nuevo instrumento</p><h3>Agregar instrumento</h3></div></div>
        <div class="campo"><label for="codigo" class="requerido">Código</label><input id="codigo" name="codigo" value="{{ old('codigo') }}" required maxlength="40">@include('parciales.error', ['campo' => 'codigo'])</div>
        <input type="hidden" name="version" value="1">
        <div class="campo"><label for="nombre" class="requerido">Nombre</label><input id="nombre" name="nombre" value="{{ old('nombre') }}" required></div>
        <div class="campo"><label for="area_clinica_id">Área de evaluación</label><select id="area_clinica_id" name="area_clinica_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->nombre }}</option>@endforeach</select></div>
        <div class="campo"><label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion" style="min-height:70px">{{ old('descripcion') }}</textarea></div>
        <button class="btn" type="submit">Crear instrumento</button>
    </form>
    @endif
</div>
@endsection
