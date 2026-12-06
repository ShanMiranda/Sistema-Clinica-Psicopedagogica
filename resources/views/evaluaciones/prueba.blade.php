@extends('layouts.app', ['tituloPagina' => $prueba->nombre])
@section('encabezado')
    <x-encabezado :titulo="$prueba->nombre" etiqueta="Catálogo de pruebas · {{ $prueba->codigo }} v{{ $prueba->version }}" :descripcion="$prueba->evaluaciones_count.' aplicación(es)'">
        <a href="{{ route('pruebas.index') }}" class="btn-borde">‹ Catálogo</a>
    </x-encabezado>
@endsection
@section('contenido')
<div class="rejilla rejilla-principal">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Estructura</p><h2>Preguntas ({{ $prueba->preguntas->count() }})</h2>
            <p>{{ $prueba->evaluaciones_count ? 'Ya se aplicó: las preguntas no pueden modificarse.' : 'Puedes agregar o quitar preguntas mientras no se aplique.' }}</p></div></div>
        <ol class="lista-limpia lista-items">
            @forelse ($prueba->preguntas as $q)
                <li><div><strong>{{ $q->posicion }}. {{ $q->enunciado }}</strong><div class="texto-suave texto-peq">{{ \App\Support\Respuestas::TIPOS[$q->tipo_respuesta] }}@if ($q->opciones) · {{ implode(' / ', $q->opciones) }}@endif @if ($q->obligatoria) · obligatoria @endif</div></div>
                    @unless ($prueba->evaluaciones_count)<form method="POST" action="{{ route('pruebas.preguntas.destroy', [$prueba, $q]) }}">@csrf @method('DELETE')<button class="btn-texto" type="submit">Quitar</button></form>@endunless</li>
            @empty
                <li class="texto-suave">Sin preguntas. Algunas pruebas solo requieren capturar resultados.</li>
            @endforelse
        </ol>
        @unless ($prueba->evaluaciones_count)
            @include('parciales.editor-preguntas', ['accion' => route('pruebas.preguntas.store', $prueba)])
        @endunless
    </section>
    <form method="POST" action="{{ route('pruebas.update', $prueba) }}" class="panel formulario">
        @csrf @method('PUT')
        <div class="panel-cabecera"><div><p class="etiqueta">Ficha</p><h3>Datos de la prueba</h3></div></div>
        <div class="campo"><label for="codigo">Código</label><input id="codigo" name="codigo" value="{{ old('codigo', $prueba->codigo) }}" required></div>
        <div class="campo"><label for="version">Versión</label><input type="number" min="1" id="version" name="version" value="{{ old('version', $prueba->version) }}" required></div>
        <div class="campo"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="{{ old('nombre', $prueba->nombre) }}" required></div>
        <div class="campo"><label for="area">Área</label><select id="area" name="area_clinica_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $prueba->area_clinica_id)>{{ $a->nombre }}</option>@endforeach</select></div>
        <div class="campos"><div class="campo"><label for="emin">Edad mínima (meses)</label><input type="number" min="0" id="emin" name="edad_minima_meses" value="{{ $prueba->edad_minima_meses }}"></div>
            <div class="campo"><label for="emax">Edad máxima (meses)</label><input type="number" min="0" id="emax" name="edad_maxima_meses" value="{{ $prueba->edad_maxima_meses }}"></div></div>
        <div class="campo"><label for="desc">Descripción</label><textarea id="desc" name="descripcion" style="min-height:70px">{{ $prueba->descripcion }}</textarea></div>
        <div class="campo"><label for="instr">Instrucciones de aplicación</label><textarea id="instr" name="instrucciones">{{ $prueba->instrucciones }}</textarea></div>
        <label class="casilla"><input type="checkbox" name="activa" value="1" @checked($prueba->activa)><span>Activa (disponible para aplicar)</span></label>
        <button class="btn" type="submit">Guardar</button>
    </form>
</div>
@endsection