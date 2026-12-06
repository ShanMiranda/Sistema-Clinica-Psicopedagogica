@extends('layouts.app', ['tituloPagina' => 'Cuestionario inicial'])
@section('encabezado')
    <x-encabezado titulo="Cuestionario psicopedagógico inicial" etiqueta="Expediente {{ $paciente->folio }} · {{ $paciente->nombre_completo }}" :descripcion="$plantilla->nombre.' · versión '.$plantilla->version">
        <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'cuestionario']) }}" class="btn-borde">‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<form method="POST" action="{{ $cuestionario ? route('cuestionarios.update', $cuestionario) : route('cuestionarios.store', $paciente) }}" class="panel formulario" novalidate>
    @csrf @if ($cuestionario) @method('PUT') @endif
    <input type="hidden" name="plantilla_id" value="{{ $plantilla->id }}">
    <div class="campos">
        <div class="campo"><label for="aplicado_en" class="requerido">Fecha de aplicación</label><input type="date" id="aplicado_en" name="aplicado_en" value="{{ old('aplicado_en', $cuestionario?->aplicado_en?->toDateString() ?? today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="campo"><label for="informante">Informante</label><input id="informante" name="informante" value="{{ old('informante', $cuestionario?->informante) }}" placeholder="Ej. madre del paciente"></div>
    </div>
    @php($seccion = null)
    @foreach ($plantilla->preguntas as $p)
        @if ($p->seccion && $p->seccion !== $seccion)
            @php($seccion = $p->seccion)
            <p class="subtitulo-seccion" style="margin:18px 0 0;color:var(--primario);font-weight:700">{{ $seccion }}</p>
        @endif
        @include('parciales.pregunta-campo', ['p' => $p, 'valor' => old("respuestas.{$p->id}", $respuestas[$p->id] ?? null)])
    @endforeach
    <div class="acciones fin">
        <button class="btn-borde" type="submit" name="accion" value="borrador">Guardar borrador</button>
        <button class="btn" type="submit" name="accion" value="completar" data-confirmar-envio>Completar cuestionario</button>
    </div>
</form>
@endsection