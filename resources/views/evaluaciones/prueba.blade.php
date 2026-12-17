@extends('layouts.app', ['tituloPagina' => $prueba->nombre])
@section('encabezado')
    <x-encabezado :titulo="$prueba->nombre" etiqueta="Instrumentos de evaluación · {{ $prueba->codigo }} v{{ $prueba->version }}" :descripcion="$prueba->evaluaciones_count ? $prueba->evaluaciones_count.' aplicación(es) registradas' : 'Sin aplicaciones'">
        <a href="{{ route('pruebas.index') }}" class="btn-borde">‹ Catálogo</a>
        @if ($gestiona)
            <span class="estado {{ $prueba->activa ? 'estado-activa' : 'estado-borrador' }}">{{ $prueba->etiquetaEstado() }}</span>
            @if ($prueba->activa)
                <form method="POST" action="{{ route('pruebas.suspender', $prueba) }}" data-confirmar="El instrumento dejará de ofrecerse para aplicar. Los resultados anteriores se conservan.">@csrf<button class="btn-suave" type="submit">Suspender</button></form>
            @else
                <form method="POST" action="{{ route('pruebas.activar', $prueba) }}">@csrf<button class="btn" type="submit">Activar</button></form>
            @endif
            @if ($prueba->puedeEliminarse())
                <form method="POST" action="{{ route('pruebas.destroy', $prueba) }}" data-confirmar="Se eliminará el instrumento y sus preguntas. Esta acción no se puede deshacer.">@csrf @method('DELETE')<button class="btn-peligro" type="submit">Eliminar</button></form>
            @endif
        @endif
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
                    @if ($gestiona && ! $prueba->evaluaciones_count)<form method="POST" action="{{ route('pruebas.preguntas.destroy', [$prueba, $q]) }}">@csrf @method('DELETE')<button class="btn-texto" type="submit">Quitar</button></form>@endif</li>
            @empty
                <li class="texto-suave">Sin preguntas. Algunos instrumentos solo requieren capturar resultados.</li>
            @endforelse
        </ol>
        @if ($gestiona && ! $prueba->evaluaciones_count)
            @include('parciales.editor-preguntas', ['accion' => route('pruebas.preguntas.store', $prueba)])
        @endif
        @unless ($gestiona)
            @if ($prueba->instrucciones)<h3>Instrucciones de aplicación</h3><p style="white-space:pre-line">{{ $prueba->instrucciones }}</p>@endif
            @if ($prueba->descripcion)<h3>Descripción</h3><p style="white-space:pre-line">{{ $prueba->descripcion }}</p>@endif
        @endunless
    </section>
    @if ($gestiona)
    <form method="POST" action="{{ route('pruebas.update', $prueba) }}" class="panel formulario">
        @csrf @method('PUT')
        <div class="panel-cabecera"><div><p class="etiqueta">Ficha</p><h3>Datos del instrumento</h3><p>Los datos generales se pueden corregir en cualquier momento.</p></div></div>
        <div class="campo"><label for="codigo">Código</label><input id="codigo" name="codigo" value="{{ old('codigo', $prueba->codigo) }}" required></div>
        <div class="campo"><label for="version">Versión</label><input type="number" min="1" id="version" name="version" value="{{ old('version', $prueba->version) }}" required></div>
        <div class="campo"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="{{ old('nombre', $prueba->nombre) }}" required></div>
        <div class="campo"><label for="area">Área</label><select id="area" name="area_clinica_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $prueba->area_clinica_id)>{{ $a->nombre }}</option>@endforeach</select></div>
        <div class="campos"><div class="campo"><label for="emin">Edad mínima (meses)</label><input type="number" min="0" id="emin" name="edad_minima_meses" value="{{ $prueba->edad_minima_meses }}"></div>
            <div class="campo"><label for="emax">Edad máxima (meses)</label><input type="number" min="0" id="emax" name="edad_maxima_meses" value="{{ $prueba->edad_maxima_meses }}"></div></div>
        <div class="campo"><label for="desc">Descripción</label><textarea id="desc" name="descripcion" style="min-height:70px">{{ $prueba->descripcion }}</textarea></div>
        <div class="campo"><label for="instr">Instrucciones de aplicación</label><textarea id="instr" name="instrucciones">{{ $prueba->instrucciones }}</textarea></div>
        <button class="btn" type="submit">Guardar datos</button>
    </form>
    @else
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Aplicar</p><h3>Aplicar a un paciente</h3><p>Solo aparecen los pacientes cuyo expediente clínico puedes consultar.</p></div></div>
        @forelse ($pacientes as $p)
            <p><a href="{{ route('evaluaciones.create', ['paciente' => $p, 'prueba' => $prueba->id]) }}" class="btn-texto">{{ $p->nombre_completo }}</a></p>
        @empty
            <p class="texto-suave">No tienes pacientes con expediente clínico disponible para aplicar este instrumento.</p>
        @endforelse
    </section>
    @endif
</div>
@endsection
