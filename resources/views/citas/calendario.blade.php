@extends('layouts.app', ['tituloPagina' => 'Calendario'])
@push('estilos')<link rel="stylesheet" href="{{ asset('css/calendario.css') }}?v={{ config('app.version_recursos') }}">@endpush
@section('encabezado')
    <x-encabezado titulo="Calendario" descripcion="Consulta las citas agendadas y organiza la atención de cada paciente.">
        @can('citas.agendar')<button type="button" class="btn" id="abrirAgendar"><svg class="ico"><use href="#i-mas"/></svg>Agendar cita</button>@endcan
        @can('reportes.mensual')<a href="{{ route('reportes.index') }}" class="btn-suave">Descargar informe</a>@endcan
    </x-encabezado>
@endsection
@section('contenido')
<div class="cal-espacio" id="calendario"
     data-api-citas="{{ route('api.citas') }}"
     data-api-cita="{{ url('/api/calendario/citas') }}"
     data-api-disponibilidad="{{ auth()->user()->tienePermiso('citas.disponibilidad') ? route('api.disponibilidad') : '' }}"
     data-api-disponibilidad-dia="{{ auth()->user()->tienePermiso('citas.disponibilidad') ? route('api.disponibilidad.dia') : '' }}"
     data-api-pacientes="{{ auth()->user()->tienePermiso('citas.disponibilidad') ? route('api.pacientes.buscar') : '' }}"
     data-url-agendar="{{ route('citas.store') }}"
     data-url-cita="{{ url('/citas') }}"
     data-zona="{{ config('app.timezone') }}"
     data-duracion="{{ $config['duracion'] }}"
     data-intervalo="{{ $config['intervalo'] }}"
     data-ambito="{{ request('ambito', $esClinico && ! $puedeAgendar ? 'mias' : 'general') }}"
     data-abrir-agendar="{{ request('agendar') && $puedeAgendar ? '1' : '' }}">

    <section class="panel" style="margin:0">
        <div class="cal-barra">
            <div class="cal-titulo">
                <p class="etiqueta">Agenda clínica</p>
                <h2 id="calTitulo">—</h2>
            </div>
            <div class="cal-nav">
                <div class="cal-vistas" role="tablist" aria-label="Vista del calendario">
                    <button type="button" data-vista="mes" class="activa">Mes</button>
                    <button type="button" data-vista="semana">Semana</button>
                    <button type="button" data-vista="dia">Día</button>
                    @can('citas.disponibilidad')<button type="button" data-vista="disponibilidad">Disponibilidad</button>@endcan
                </div>
                <div class="cal-periodo" role="group" aria-label="Navegación por fechas">
                    <button type="button" class="redondo" id="calAnterior" aria-label="Anterior"><svg class="ico"><use href="#i-flecha-izq"/></svg></button>
                    <button type="button" class="btn-suave btn-peq" id="calHoy">Hoy</button>
                    <button type="button" class="redondo" id="calSiguiente" aria-label="Siguiente"><svg class="ico"><use href="#i-flecha-der"/></svg></button>
                </div>
            </div>
        </div>
        <div class="cal-filtros">
            <select id="filtroAmbito" aria-label="Calendario">
                <option value="general">Calendario general</option>
                @if ($esClinico)<option value="mias">Mi calendario</option>@endif
            </select>
            <select id="filtroEspecialista" aria-label="Especialista">
                <option value="">Todos los especialistas</option>
                @foreach ($especialistas as $e)<option value="{{ $e->id }}">{{ $e->nombre_completo }}</option>@endforeach
            </select>
            <select id="filtroArea" aria-label="Módulo">
                <option value="">Todos los módulos</option>
                @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->nombre }}</option>@endforeach
            </select>
        </div>

        <div id="calVista" aria-live="polite"></div>
        <p id="calEstado" class="texto-suave texto-peq" style="margin-top:10px"></p>

        <div class="cal-leyenda" aria-label="Estados de las citas">
            @foreach (\App\Models\Cita::ESTADOS as $k => $t)
                @continue($k === 'reagendada')
                <span class="evento e-{{ $k }}">{{ $t }}</span>
            @endforeach
            <span>· El borde izquierdo indica el módulo:</span>
            @foreach ($areas as $a)<span><span class="chip-color" style="background:{{ $a->color }}"></span>{{ $a->nombre }}</span>@endforeach
        </div>
    </section>

    @if ($puedeAgendar)
    <aside class="panel panel-agenda oculto" id="panelAgendar" style="margin:0">
        <div class="panel-cabecera"><div><p class="etiqueta">Agendamiento</p><h2>Nueva cita</h2></div>
            <button type="button" class="modal-cerrar" id="cerrarAgendar" aria-label="Cerrar">&times;</button></div>
        <form id="formAgendar" class="formulario" novalidate>
            <div class="campo">
                <label for="buscarPaciente" class="requerido">Paciente</label>
                <div id="pacienteElegido" class="paciente-elegido oculto"><span></span><button type="button" class="btn-texto" id="cambiarPaciente">Cambiar</button></div>
                <input type="search" id="buscarPaciente" placeholder="Nombre o folio…" autocomplete="off">
                <div id="resultadosPaciente" class="resultados-paciente oculto" role="listbox"></div>
                <input type="hidden" name="paciente_id">
                <span class="error-campo" data-error="paciente_id"></span>
            </div>
            <div class="campo">
                <label for="agArea" class="requerido">Módulo (área clínica)</label>
                <select id="agArea" name="area_clinica_id" required><option value="">Selecciona…</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->nombre }}</option>@endforeach</select>
                <span class="error-campo" data-error="area_clinica_id"></span>
            </div>
            <div class="campo">
                <label for="agResponsable" class="requerido">Terapeuta responsable</label>
                <select id="agResponsable" name="responsable_id" required><option value="">Selecciona…</option>
                    @foreach ($especialistas->filter->puedeSerResponsable() as $e)<option value="{{ $e->id }}">{{ $e->nombre_completo }}</option>@endforeach</select>
                <span class="error-campo" data-error="responsable_id"></span>
            </div>
            <div class="campo"><label for="agFecha" class="requerido">Fecha</label><input type="date" id="agFecha" name="fecha" required min="{{ today()->toDateString() }}" max="{{ today()->addMonthsNoOverflow(3)->toDateString() }}"><span class="error-campo" data-error="fecha"></span></div>
            <div class="campos">
                <div class="campo"><label for="agInicio" class="requerido">Inicio</label><input type="time" id="agInicio" name="hora_inicio" required step="{{ $config['intervalo'] * 60 }}"></div>
                <div class="campo"><label for="agFin" class="requerido">Término (60 minutos)</label><input type="time" id="agFin" name="hora_fin" required step="{{ $config['intervalo'] * 60 }}" readonly><span class="error-campo" data-error="hora_fin"></span></div>
            </div>
            <label class="casilla"><input type="checkbox" id="agRequiereCo" name="requiere_coterapeuta" value="1"><span>Requiere co-terapeuta</span></label>
            <div class="campo oculto" id="campoCo">
                <label for="agCo">Co-terapeuta</label>
                <select id="agCo" name="coterapeuta_id"><option value="">Selecciona…</option>
                    @foreach ($especialistas as $e)<option value="{{ $e->id }}">{{ $e->nombre_completo }}</option>@endforeach</select>
                <span class="error-campo" data-error="coterapeuta_id"></span>
            </div>
            <div id="estadoDisponibilidad" class="estado-disponibilidad neutro">Elige fecha, horario y especialistas para revisar la disponibilidad.</div>
            <div class="campo"><label for="agObs">Observaciones administrativas</label><textarea id="agObs" name="observaciones_administrativas" maxlength="1000" style="min-height:70px" placeholder="Sin información clínica"></textarea></div>
            <div id="erroresAgendar" class="alerta alerta-error oculto"></div>
            <button type="submit" class="btn">Guardar cita</button>
        </form>
    </aside>
    @endif
</div>

<dialog class="modal ancho" id="dlgCita">
    <div class="modal-cabecera"><div><p class="etiqueta" id="citaEtiqueta">Cita</p><h2 id="citaTitulo">—</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
    <div class="modal-cuerpo detalle-cita" id="citaCuerpo"></div>
    <div class="modal-pie" id="citaAcciones"></div>
</dialog>
@endsection
@push('scripts')<script src="{{ asset('js/calendario.js') }}?v={{ config('app.version_recursos') }}"></script>@endpush