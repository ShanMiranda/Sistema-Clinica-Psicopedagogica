@extends('layouts.app', ['tituloPagina' => $plantilla->nombre])
@section('encabezado')
    <x-encabezado :titulo="$plantilla->nombre" etiqueta="Cuestionario inicial · versión {{ $plantilla->version }}" :descripcion="$plantilla->aplicaciones_count.' aplicación(es) · '.($plantilla->activa ? 'vigente' : 'inactivo')">
        <a href="{{ route('ajustes.index') }}" class="btn-borde">‹ Ajustes</a>
        @unless ($plantilla->activa)<form method="POST" action="{{ route('ajustes.plantillas.activar', $plantilla) }}" data-confirmar="Este cuestionario será el que se aplique a los pacientes.">@csrf<button class="btn" type="submit">Activar</button></form>@endunless
        @if ($plantilla->aplicaciones_count)<form method="POST" action="{{ route('ajustes.plantillas.version', $plantilla) }}">@csrf<button class="btn-suave" type="submit">Crear nueva versión</button></form>@endif
    </x-encabezado>
@endsection
@section('contenido')
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Estructura</p><h2>Preguntas ({{ $plantilla->preguntas->count() }})</h2></div></div>
    @include('parciales.error', ['campo' => 'plantilla'])
    <ol class="lista-limpia lista-items">
        @php($seccion = null)
        @forelse ($plantilla->preguntas as $q)
            @if ($q->seccion !== $seccion)@php($seccion = $q->seccion)@if ($seccion)<li style="border:0;padding-bottom:0"><strong style="color:var(--primario)">{{ $seccion }}</strong></li>@endif @endif
            <li><div><strong>{{ $q->posicion }}. {{ $q->enunciado }}</strong><div class="texto-suave texto-peq">{{ \App\Support\Respuestas::TIPOS[$q->tipo_respuesta] }}@if ($q->opciones) · {{ implode(' / ', $q->opciones) }}@endif @if ($q->obligatoria) · obligatoria @endif</div></div>
                @unless ($plantilla->aplicaciones_count)<form method="POST" action="{{ route('ajustes.plantillas.preguntas.destroy', [$plantilla, $q]) }}">@csrf @method('DELETE')<button class="btn-texto" type="submit">Quitar</button></form>@endunless</li>
        @empty
            <li class="texto-suave">Sin preguntas todavía.</li>
        @endforelse
    </ol>
    @unless ($plantilla->aplicaciones_count)
        @include('parciales.editor-preguntas', ['accion' => route('ajustes.plantillas.preguntas', $plantilla), 'conSeccion' => true])
    @else
        <p class="texto-suave">Esta versión ya se aplicó a pacientes y no puede modificarse. Crea una nueva versión para cambiar preguntas.</p>
    @endunless
</section>
@endsection