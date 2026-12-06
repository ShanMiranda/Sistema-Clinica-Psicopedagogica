@extends('layouts.app', ['tituloPagina' => 'Cuestionario inicial'])
@section('encabezado')
    <x-encabezado titulo="Cuestionario psicopedagógico inicial" etiqueta="Expediente {{ $cuestionario->paciente->folio }} · {{ $cuestionario->paciente->nombre_completo }}"
        :descripcion="'Aplicado el '.$cuestionario->aplicado_en->format('d/m/Y').' · registró '.$cuestionario->registrador->nombre_completo">
        <a href="{{ route('pacientes.show', [$cuestionario->paciente, 'pestana' => 'cuestionario']) }}" class="btn-borde">‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">{{ $cuestionario->plantilla->nombre }} v{{ $cuestionario->plantilla->version }}</p><h2>Respuestas</h2><p>Informante: {{ $cuestionario->informante ?? '—' }}</p></div><x-estado :valor="$cuestionario->estado" /></div>
    <dl class="datos">
        @foreach ($cuestionario->plantilla->preguntas as $p)
            <dt>{{ $p->posicion }}. {{ $p->enunciado }}</dt><dd style="font-weight:400">{{ \App\Support\Respuestas::texto($respuestas[$p->id] ?? null) }}</dd>
        @endforeach
    </dl>
</section>
@endsection