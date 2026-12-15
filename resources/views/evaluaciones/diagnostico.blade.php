@extends('layouts.app', ['tituloPagina' => 'Diagnóstico'])
@section('encabezado')
    <x-encabezado titulo="Registrar diagnóstico" etiqueta="Expediente {{ $paciente->folio }}" :descripcion="$paciente->nombre_completo">
        <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'evaluaciones']) }}" class="btn-borde">‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<form method="POST" action="{{ route('diagnosticos.store', $paciente) }}" class="panel formulario" style="max-width:860px">
    @csrf
    <div class="campos">
        <div class="campo"><label for="fecha_diagnostico" class="requerido">Fecha</label><input type="date" id="fecha_diagnostico" name="fecha_diagnostico" value="{{ old('fecha_diagnostico', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="campo"><label for="area_canalizacion">Área de canalización</label><input id="area_canalizacion" name="area_canalizacion" value="{{ old('area_canalizacion') }}" maxlength="160"></div>
        <div class="campo ancho"><label for="conclusion_diagnostica" class="requerido">Conclusión diagnóstica</label><textarea id="conclusion_diagnostica" name="conclusion_diagnostica" required>{{ old('conclusion_diagnostica') }}</textarea></div>
        <div class="campo ancho"><label for="observaciones">Observaciones</label><textarea id="observaciones" name="observaciones">{{ old('observaciones') }}</textarea></div>
        <div class="campo ancho"><span class="rotulo-campo">Evaluaciones que lo sustentan</span>
            @forelse ($evaluaciones as $e)<label class="casilla"><input type="checkbox" name="evaluaciones[]" value="{{ $e->id }}"><span>{{ $e->prueba->nombre }} · {{ $e->finalizada_en?->format('d/m/Y') }}</span></label>
            @empty<span class="texto-suave">No hay evaluaciones finalizadas.</span>@endforelse</div>
    </div>
    <div class="acciones fin"><button class="btn" type="submit">Registrar diagnóstico</button></div>
</form>
@endsection