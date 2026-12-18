@extends('layouts.app', ['tituloPagina' => $plantilla->nombre])
@section('encabezado')
    <x-encabezado :titulo="$plantilla->nombre" etiqueta="Cuestionario inicial · versión {{ $plantilla->version }}" :descripcion="$plantilla->aplicaciones_count.' aplicación(es) · '.($plantilla->activa ? 'vigente' : 'inactivo')">
        <a href="{{ route('ajustes.index') }}" class="btn-borde">‹ Ajustes</a>
        @unless ($plantilla->activa)<form method="POST" action="{{ route('ajustes.plantillas.activar', $plantilla) }}" data-confirmar="Este cuestionario será el que se aplique a los pacientes.">@csrf<button class="btn" type="submit">Activar</button></form>@endunless
        @if ($plantilla->aplicaciones_count)<form method="POST" action="{{ route('ajustes.plantillas.version', $plantilla) }}">@csrf<button class="btn-suave" type="submit">Crear nueva versión</button></form>@endif
        @if ($plantilla->activa)
            <form method="POST" action="{{ route('ajustes.plantillas.suspender', $plantilla) }}" data-confirmar="El cuestionario dejará de aplicarse a los pacientes. Los ya aplicados se conservan.">@csrf<button class="btn-suave" type="submit">Suspender</button></form>
        @elseif (! $plantilla->aplicaciones_count)
            <form method="POST" action="{{ route('ajustes.plantillas.destroy', $plantilla) }}" data-confirmar="Se eliminará el cuestionario y sus preguntas. No se puede deshacer.">@csrf @method('DELETE')<button class="btn-peligro" type="submit">Eliminar</button></form>
        @endif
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
<section class="panel formulario" style="margin-top:14px">
    <div class="panel-cabecera"><div><p class="etiqueta">Datos</p><h3>Nombre y descripción</h3><p>Se pueden corregir aunque el cuestionario ya se haya aplicado.</p></div></div>
    <form method="POST" action="{{ route('ajustes.plantillas.update', $plantilla) }}">
        @csrf @method('PUT')
        @php($soloVersion = \App\Models\PlantillaCuestionario::where('nombre', $plantilla->nombre)->count() === 1)
        @if ($soloVersion)
            <div class="campo"><label for="nombre" class="requerido">Nombre</label><input id="nombre" name="nombre" value="{{ old('nombre', $plantilla->nombre) }}" required maxlength="160">@include('parciales.error', ['campo' => 'nombre'])</div>
        @else
            <p class="texto-suave texto-peq">El nombre se comparte con sus otras versiones; no se cambia desde aquí.</p>
        @endif
        <div class="campo"><label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion" style="min-height:70px">{{ old('descripcion', $plantilla->descripcion) }}</textarea>@include('parciales.error', ['campo' => 'descripcion'])</div>
        <button class="btn-suave" type="submit">Guardar datos</button>
    </form>
</section>
@endsection
