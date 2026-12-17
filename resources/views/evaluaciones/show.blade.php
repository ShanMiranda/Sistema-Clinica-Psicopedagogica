@extends('layouts.app', ['tituloPagina' => 'Evaluación'])
@section('encabezado')
    <x-encabezado :titulo="$evaluacion->prueba->nombre" etiqueta="Evaluación · {{ $evaluacion->paciente->folio }}" :descripcion="$evaluacion->paciente->nombre_completo.' · aplicó '.$evaluacion->aplicador->nombre_completo">
        <a href="{{ route('pacientes.show', [$evaluacion->paciente, 'pestana' => 'evaluaciones']) }}" class="btn-borde">‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<div class="rejilla rejilla-principal">
    <form method="POST" action="{{ route('evaluaciones.update', $evaluacion) }}" class="panel formulario">
        @csrf @method('PUT')
        <div class="panel-cabecera"><div><p class="etiqueta">Aplicación</p><h2>Respuestas</h2>@if ($evaluacion->prueba->instrucciones)<p>{{ $evaluacion->prueba->instrucciones }}</p>@endif</div><x-estado :valor="$evaluacion->estado" :etiquetas="\App\Models\Evaluacion::ESTADOS" /></div>
        @forelse ($evaluacion->prueba->preguntas as $p)
            @include('parciales.pregunta-campo', ['p' => $p, 'valor' => old("respuestas.{$p->id}", $respuestas[$p->id] ?? null), 'soloLectura' => ! $puedeEditar])
        @empty
            <p class="texto-suave">Este instrumento no tiene preguntas configuradas; registra sus resultados en el panel lateral.</p>
        @endforelse
        <div class="campo"><label for="notas_profesionales">Conclusiones y observaciones profesionales</label><textarea id="notas_profesionales" name="notas_profesionales" @disabled(! $puedeEditar)>{{ old('notas_profesionales', $evaluacion->notas_profesionales) }}</textarea></div>
        @if ($puedeEditar)
            <div class="campo"><label for="estado">Estado</label><select id="estado" name="estado">@foreach (\App\Models\Evaluacion::ESTADOS as $k => $t)<option value="{{ $k }}" @selected($evaluacion->estado === $k)>{{ $t }}</option>@endforeach</select></div>
            <div class="acciones fin"><button class="btn" type="submit">Guardar evaluación</button></div>
        @endif
    </form>
    <aside class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Resultados</p><h3>Captura de resultados</h3><p>Escalas o subescalas definidas para el instrumento. Sin cálculos automáticos.</p></div></div>
        <ul class="lista-limpia lista-items">
            @forelse ($evaluacion->resultados as $r)
                <li style="display:block"><strong>{{ $r->clave_resultado }}</strong> · {{ $r->puntaje ?? 's/p' }}<div class="texto-suave texto-peq">{{ $r->interpretacion }}</div></li>
            @empty
                <li class="texto-suave">Sin resultados capturados.</li>
            @endforelse
        </ul>
        @if ($puedeEditar)
        <form method="POST" action="{{ route('evaluaciones.resultado', $evaluacion) }}" class="formulario" style="margin-top:12px">
            @csrf
            <div class="campo"><label for="clave_resultado" class="requerido">Escala / subescala</label><input id="clave_resultado" name="clave_resultado" required maxlength="80"></div>
            <div class="campo"><label for="puntaje">Puntaje</label><input type="number" step="any" id="puntaje" name="puntaje"></div>
            <div class="campo"><label for="interpretacion">Interpretación del especialista</label><textarea id="interpretacion" name="interpretacion" style="min-height:70px"></textarea></div>
            <button class="btn-suave" type="submit">Registrar resultado</button>
        </form>
        @endif
    </aside>
</div>
@endsection