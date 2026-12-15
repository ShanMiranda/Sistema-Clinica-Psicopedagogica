@extends('layouts.app', ['tituloPagina' => 'Nueva evaluación'])
@section('encabezado')
    <x-encabezado titulo="Nueva evaluación" etiqueta="Expediente {{ $paciente->folio }}" :descripcion="$paciente->nombre_completo">
        <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'evaluaciones']) }}" class="btn-borde">‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<form method="POST" action="{{ route('evaluaciones.store', $paciente) }}" class="panel formulario" style="max-width:720px">
    @csrf
    @if ($pruebas->isEmpty())
        <div class="vacio-bloque">No hay pruebas activas en el catálogo. Se integrarán en la segunda etapa, cuando la clínica proporcione los instrumentos.</div>
    @else
        <div class="campo"><label for="prueba_id" class="requerido">Prueba a aplicar</label>
            <select id="prueba_id" name="prueba_id" required>@foreach ($pruebas as $p)<option value="{{ $p->id }}">{{ $p->nombre }} (v{{ $p->version }})</option>@endforeach</select></div>
        <div class="acciones fin"><button class="btn" type="submit">Crear evaluación</button></div>
    @endif
</form>
@endsection