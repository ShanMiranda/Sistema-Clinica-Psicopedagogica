@extends('layouts.app', ['tituloPagina' => 'Corregir bitácora'])
@section('encabezado')
    <x-encabezado titulo="Corrección de bitácora" etiqueta="Bitácora clínica · versión {{ $bitacora->version }}" :descripcion="$cita->paciente->nombre_completo.' · sesión del '.$cita->inicia_en->format('d/m/Y')">
        <a href="{{ route('bitacoras.show', $cita) }}" class="btn-borde">‹ Bitácora</a>
    </x-encabezado>
@endsection
@section('contenido')
@php($enPlazo = $bitacora->dentroDePlazoCorreccion())
<div class="alerta {{ $enPlazo ? 'alerta-info' : 'alerta-aviso' }}"><svg class="ico"><use href="#i-info"/></svg>
    <div>La versión actual se conservará íntegra en el historial junto con tu justificación.
        @if ($enPlazo) Estás dentro del plazo de corrección ({{ \App\Models\Configuracion::valor('horas_correccion_bitacora') }} h desde el registro).
        @else El plazo de corrección terminó: se requiere autorización del coordinador. @endif</div></div>
<form method="POST" action="{{ route('bitacoras.corregir.guardar', $cita) }}" class="panel formulario">
    @csrf
    <div class="campos">
        <div class="campo"><label for="hora_inicio" class="requerido">Hora real de inicio</label><input type="time" id="hora_inicio" name="hora_inicio" value="{{ old('hora_inicio', substr($bitacora->hora_inicio, 0, 5)) }}" required></div>
        <div class="campo"><label for="hora_termino" class="requerido">Hora real de término</label><input type="time" id="hora_termino" name="hora_termino" value="{{ old('hora_termino', substr($bitacora->hora_termino, 0, 5)) }}" required>@include('parciales.error', ['campo' => 'hora_termino'])</div>
        <div class="campo ancho"><label for="objetivo" class="requerido">Objetivo</label><textarea id="objetivo" name="objetivo" required>{{ old('objetivo', $bitacora->objetivo) }}</textarea></div>
        <div class="campo ancho"><label for="descripcion_actividad" class="requerido">Descripción de la actividad</label><textarea id="descripcion_actividad" name="descripcion_actividad" required style="min-height:130px">{{ old('descripcion_actividad', $bitacora->descripcion_actividad) }}</textarea></div>
        <div class="campo ancho"><label for="observaciones" class="requerido">Observaciones</label><textarea id="observaciones" name="observaciones" required style="min-height:130px">{{ old('observaciones', $bitacora->observaciones) }}</textarea></div>
        <div class="campo ancho"><label for="justificacion_correccion" class="requerido">Justificación de la corrección</label><textarea id="justificacion_correccion" name="justificacion_correccion" required minlength="10">{{ old('justificacion_correccion') }}</textarea>@include('parciales.error', ['campo' => 'justificacion_correccion'])@include('parciales.error', ['campo' => 'bitacora'])</div>
    </div>
    @unless ($enPlazo)
        @include('parciales.autorizacion', ['explicacion' => 'La corrección fuera de plazo requiere autorización del coordinador y queda en la auditoría.'])
    @endunless
    <div class="acciones fin"><button class="btn" type="submit">Guardar corrección</button></div>
</form>
@endsection