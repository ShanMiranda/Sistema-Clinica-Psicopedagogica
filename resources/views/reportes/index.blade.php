@extends('layouts.app', ['tituloPagina' => 'Reportes'])
@section('encabezado')
    <x-encabezado titulo="Bitácora administrativa" etiqueta="Reportes · Concentrado mensual de citas" descripcion="Planeación y concentrado de sesiones del mes. No incluye información clínica.">
        <form method="GET" class="acciones">
            <label class="sr" for="mes">Mes</label>
            <input type="month" id="mes" name="mes" value="{{ $mes }}" style="width:auto" data-enviar-al-cambiar>
            <button class="btn-suave" type="submit">Mostrar mes</button>
        </form>
        @can('reportes.mensual')
            <a href="{{ route('reportes.plan', ['mes' => $mes]) }}" class="btn"><svg class="ico"><use href="#i-descargar"/></svg>Plan de citas (PDF)</a>
            <a href="{{ route('reportes.pdf', ['mes' => $mes]) }}" class="btn-borde"><svg class="ico"><use href="#i-descargar"/></svg>Informe del mes (PDF)</a>
        @endcan
    </x-encabezado>
@endsection
@section('contenido')
<div class="metricas">
    <x-metrica rotulo="Citas programadas" :valor="$totales['programadas']" :detalle="ucfirst($inicio->translatedFormat('F Y'))" />
    <x-metrica rotulo="Completadas" :valor="$totales['completadas']" tono="exito" />
    <x-metrica rotulo="Inasistencias" :valor="$totales['inasistencias']" tono="peligro" />
    <x-metrica rotulo="Canceladas" :valor="$totales['canceladas']" />
    <x-metrica rotulo="Reagendadas" :valor="$totales['reagendadas']" />
    <x-metrica rotulo="Pacientes atendidos" :valor="$totales['pacientes_atendidos']" :detalle="$totales['horas_atencion'].' h de atención'" />
</div>
<div class="rejilla rejilla-principal">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Concentrado</p><h2>Citas del mes</h2></div><span class="pildora">{{ $citas->count() }} registros</span></div>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Fecha</th><th>Horario</th><th>Paciente</th><th>Módulo</th><th>Responsable</th><th>Co-terapeuta</th><th>Asistencia</th><th>Estado</th></tr></thead>
                <tbody>
                @forelse ($citas as $c)
                    <tr><td>{{ $c->inicia_en->format('d/m') }}</td><td>{{ $c->inicia_en->format('H:i') }}–{{ $c->termina_en->format('H:i') }}</td>
                        <td><a href="{{ route('citas.show', $c) }}">{{ $c->paciente->nombre_completo }}</a></td><td>{{ $c->area->nombre }}</td>
                        <td>{{ $c->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_corto }}</td>
                        <td>{{ $c->participantes->firstWhere('papel', 'co_terapeuta')?->usuario->nombre_corto ?? '—' }}</td>
                        <td>{{ $c->asistencia ? ($c->asistencia->asistio ? 'Sí' : 'No') : '—' }}</td>
                        <td><x-estado :valor="$c->situacion()" :etiquetas="\App\Models\Cita::SITUACIONES" /></td></tr>
                @empty
                    <tr><td colspan="8" class="vacio">No hay citas en este mes.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <aside>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Equipo</p><h3>Terapeutas participantes</h3></div></div>
            <ul class="lista-limpia lista-items">
                @forelse ($terapeutas as $t)
                    <li style="display:block"><strong>{{ $t['nombre'] }}</strong><div class="texto-suave texto-peq">{{ $t['responsable'] }} como responsable · {{ $t['coterapeuta'] }} como co-terapeuta · {{ $t['completadas'] }} completadas · {{ $t['inasistencias'] }} inasistencias</div></li>
                @empty<li class="texto-suave">Sin participación.</li>@endforelse
            </ul>
        </section>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Distribución</p><h3>Citas por módulo</h3></div></div>
            <ul class="lista-limpia lista-items">
                @forelse ($porArea as $area => $n)<li><span>{{ $area }}</span><strong>{{ $n }}</strong></li>@empty<li class="texto-suave">—</li>@endforelse
            </ul>
        </section>
    </aside>
</div>
@endsection