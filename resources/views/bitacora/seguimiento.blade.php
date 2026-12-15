@extends('layouts.app', ['tituloPagina' => 'Historial de seguimiento'])
@section('encabezado')
    <x-encabezado titulo="Historial de seguimiento" etiqueta="Expediente {{ $paciente->folio }} · Bitácora clínica" :descripcion="$paciente->nombre_completo.' · intervenciones registradas en orden cronológico'">
        <a href="{{ route('pacientes.show', $paciente) }}" class="btn-borde">‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<nav class="pestanas" aria-label="Secciones del expediente">
    <a href="{{ route('pacientes.show', $paciente) }}">Datos generales</a>
    <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'tutores']) }}">Tutores</a>
    <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'citas']) }}">Historial de citas</a>
    <a href="{{ route('pacientes.seguimiento', $paciente) }}" class="activa">Seguimiento clínico</a>
    <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'cuestionario']) }}">Cuestionario inicial</a>
    <a href="{{ route('pacientes.show', [$paciente, 'pestana' => 'evaluaciones']) }}">Evaluaciones</a>
</nav>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Intervenciones</p><h2>{{ $bitacoras->total() }} sesiones registradas</h2></div></div>
    @if ($bitacoras->isEmpty())
        <div class="vacio-bloque">Aún no hay intervenciones registradas para este paciente.</div>
    @else
    <ul class="linea-tiempo">
        @foreach ($bitacoras as $b)
            <li>
                <div class="acciones" style="justify-content:space-between">
                    <div><strong>{{ ucfirst($b->cita->inicia_en->translatedFormat('l j \d\e F \d\e Y')) }}</strong> · {{ substr($b->hora_inicio, 0, 5) }}–{{ substr($b->hora_termino, 0, 5) }}
                        <div class="texto-suave texto-peq">{{ $b->cita->area->nombre }} · Responsable: {{ $b->autor->nombre_completo }}
                            @if ($co = $b->cita->participantes->firstWhere('papel', 'co_terapeuta')) · Co-terapeuta: {{ $co->usuario->nombre_completo }}@endif
                            @if ($b->tiene_evidencia) · <span class="pildora"><svg class="ico"><use href="#i-imagen"/></svg>{{ $b->evidencias->count() }}</span>@endif
                            @if ($b->versiones_count) · <span class="pildora">Corregida ({{ $b->version }})</span>@endif</div></div>
                    <a href="{{ route('bitacoras.show', $b->cita) }}" class="btn-suave btn-peq">Abrir</a>
                </div>
                <dl class="datos" style="margin-top:10px">
                    <dt>Objetivo</dt><dd style="font-weight:400">{{ $b->objetivo }}</dd>
                    <dt>Actividad realizada</dt><dd style="font-weight:400">{{ $b->descripcion_actividad }}</dd>
                    <dt>Observaciones</dt><dd style="font-weight:400">{{ $b->observaciones }}</dd>
                </dl>
            </li>
        @endforeach
    </ul>
    {{ $bitacoras->links() }}
    @endif
</section>
@endsection