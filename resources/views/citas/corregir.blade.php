@extends('layouts.app', ['tituloPagina' => 'Corrección de cita'])
@section('encabezado')
    <x-encabezado titulo="Corrección autorizada de cita" etiqueta="RN08 · Integridad de citas pasadas" :descripcion="'Cita #'.$cita->id.' · '.$cita->paciente->nombre_completo">
        <a href="{{ route('citas.show', $cita) }}" class="btn-borde" data-regresar>‹ Cita</a>
    </x-encabezado>
@endsection
@section('contenido')
<form method="POST" action="{{ route('citas.corregir.guardar', $cita) }}" class="panel formulario" style="max-width:860px">
    @csrf
    <p class="texto-suave">Datos actuales: {{ $cita->inicia_en->format('d/m/Y H:i') }}–{{ $cita->termina_en->format('H:i') }} · responsable {{ $cita->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_completo }}.</p>
    <div class="campos">
        <div class="campo"><label for="fecha" class="requerido">Fecha</label><input type="date" id="fecha" name="fecha" value="{{ old('fecha', $cita->inicia_en->toDateString()) }}" required></div>
        <div class="campos" style="grid-template-columns:1fr 1fr">
            <div class="campo"><label for="hora_inicio" class="requerido">Inicio</label><input type="time" id="hora_inicio" name="hora_inicio" value="{{ old('hora_inicio', $cita->inicia_en->format('H:i')) }}" required></div>
            <div class="campo"><label for="hora_fin" class="requerido">Término</label><input type="time" id="hora_fin" name="hora_fin" value="{{ old('hora_fin', $cita->termina_en->format('H:i')) }}" required>@include('parciales.error', ['campo' => 'hora_fin'])</div>
        </div>
        <div class="campo"><label for="responsable_id" class="requerido">Responsable</label><select id="responsable_id" name="responsable_id">@foreach ($especialistas->filter->puedeSerResponsable() as $e)<option value="{{ $e->id }}" @selected($e->id === $cita->idResponsable())>{{ $e->nombre_completo }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'responsable_id'])</div>
        <div class="campo"><label for="coterapeuta_id">Co-terapeuta</label><select id="coterapeuta_id" name="coterapeuta_id"><option value="">Sin co-terapeuta</option>@foreach ($especialistas as $e)<option value="{{ $e->id }}" @selected($e->id === $cita->idCoterapeuta())>{{ $e->nombre_completo }}</option>@endforeach</select></div>
    </div>
    @include('parciales.autorizacion')
    <div class="acciones fin"><button class="btn" type="submit">Aplicar corrección</button></div>
</form>
@endsection