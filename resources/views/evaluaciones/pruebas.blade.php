@extends('layouts.app', ['tituloPagina' => 'Catálogo de pruebas'])
@section('encabezado')
    <x-encabezado titulo="Pruebas" etiqueta="Evaluaciones · Catálogo (segunda etapa)" descripcion="Estructura lista para incorporar los instrumentos que proporcione la clínica. No incluye pruebas, puntuaciones ni criterios precargados." />
@endsection
@section('contenido')
<div class="rejilla rejilla-principal">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Catálogo</p><h2>Instrumentos de evaluación</h2></div></div>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Código</th><th>Nombre</th><th>Versión</th><th>Área</th><th>Preguntas</th><th>Aplicaciones</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($pruebas as $p)
                    <tr><td>{{ $p->codigo }}</td><td><strong>{{ $p->nombre }}</strong></td><td>{{ $p->version }}</td><td>{{ $p->area?->nombre ?? '—' }}</td><td>{{ $p->preguntas_count }}</td><td>{{ $p->evaluaciones_count }}</td>
                        <td><span class="estado {{ $p->activa ? 'estado-activa' : 'estado-borrador' }}">{{ $p->activa ? 'Activa' : 'En preparación' }}</span></td>
                        <td><a href="{{ route('pruebas.show', $p) }}" class="btn-texto">Configurar</a></td></tr>
                @empty
                    <tr><td colspan="8" class="vacio">El catálogo está vacío. Las pruebas se integrarán cuando la clínica las proporcione.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <form method="POST" action="{{ route('pruebas.store') }}" class="panel formulario">
        @csrf
        <div class="panel-cabecera"><div><p class="etiqueta">Nuevo instrumento</p><h3>Agregar prueba</h3></div></div>
        <div class="campo"><label for="codigo" class="requerido">Código</label><input id="codigo" name="codigo" value="{{ old('codigo') }}" required maxlength="40">@include('parciales.error', ['campo' => 'codigo'])</div>
        <input type="hidden" name="version" value="1">
        <div class="campo"><label for="nombre" class="requerido">Nombre</label><input id="nombre" name="nombre" value="{{ old('nombre') }}" required></div>
        <div class="campo"><label for="area_clinica_id">Área de evaluación</label><select id="area_clinica_id" name="area_clinica_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->nombre }}</option>@endforeach</select></div>
        <div class="campo"><label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion" style="min-height:70px">{{ old('descripcion') }}</textarea></div>
        <button class="btn" type="submit">Crear prueba</button>
    </form>
</div>
@endsection