@extends('layouts.app', ['tituloPagina' => 'Cita #'.$cita->id])
@php($yo = auth()->user())
@php($resp = $cita->participantes->firstWhere('papel', 'responsable'))
@php($co = $cita->participantes->firstWhere('papel', 'co_terapeuta'))
@section('encabezado')
    <x-encabezado :titulo="$cita->paciente->nombre_completo" etiqueta="Cita #{{ $cita->id }} · {{ $cita->etiquetaSituacion() }}"
        :descripcion="ucfirst($cita->inicia_en->translatedFormat('l j \d\e F \d\e Y')).' · '.$cita->inicia_en->format('H:i').'–'.$cita->termina_en->format('H:i')">
        <a href="{{ route('calendario') }}" class="btn-borde">‹ Calendario</a>
        @if ($yo->can('registrarBitacora', $cita) || $yo->can('verBitacora', $cita))
            <a href="{{ route('bitacoras.show', $cita) }}" class="btn"><svg class="ico"><use href="#i-bitacora"/></svg>Bitácora</a>
        @endif
    </x-encabezado>
@endsection
@section('contenido')
@if ($cita->citaReagendada)
    <div class="alerta alerta-info"><svg class="ico"><use href="#i-info"/></svg><div>Esta cita se reagendó. <a href="{{ route('citas.show', $cita->citaReagendada) }}">Ver la nueva cita del {{ $cita->citaReagendada->inicia_en->format('d/m/Y H:i') }}</a>.</div></div>
@endif
@if ($cita->citaOriginal)
    <div class="alerta alerta-info"><svg class="ico"><use href="#i-info"/></svg><div>Esta cita proviene de un reagendamiento. <a href="{{ route('citas.show', $cita->citaOriginal) }}">Ver la cita original</a>.</div></div>
@endif
<div class="rejilla rejilla-principal">
    <div>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Información administrativa</p><h2>Datos de la cita</h2></div><x-estado :valor="$cita->situacion()" :etiquetas="\App\Models\Cita::SITUACIONES" /></div>
            <dl class="datos">
                <dt>Paciente</dt><dd>@can('ver', $cita->paciente)<a href="{{ route('pacientes.show', $cita->paciente) }}">{{ $cita->paciente->nombre_completo }}</a>@else{{ $cita->paciente->nombre_completo }}@endcan · {{ $cita->paciente->folio }}</dd>
                <dt>Fecha</dt><dd>{{ ucfirst($cita->inicia_en->translatedFormat('l j \d\e F \d\e Y')) }}</dd>
                <dt>Horario</dt><dd>{{ $cita->inicia_en->format('H:i') }} – {{ $cita->termina_en->format('H:i') }} ({{ $cita->duracion_minutos }} min)</dd>
                <dt>Módulo</dt><dd><span class="chip-color" style="background:{{ $cita->area->color }}"></span>{{ $cita->area->nombre }}</dd>
                <dt>Terapeuta responsable</dt><dd>{{ $resp?->usuario->nombre_completo ?? '—' }}</dd>
                <dt>Co-terapeuta</dt><dd>{{ $co?->usuario->nombre_completo ?? ($cita->requiere_coterapeuta ? 'Requerido · sin asignar' : 'No requiere') }}</dd>
                <dt>Asistencia</dt><dd>@if ($cita->asistencia){{ $cita->asistencia->asistio ? 'Asistió' : 'No asistió' }} <span class="texto-suave texto-peq">· registró {{ $cita->asistencia->registrador->nombre_corto }} {{ $cita->asistencia->registrada_en->format('d/m H:i') }}</span>@else Sin registrar @endif</dd>
                <dt>Bitácora clínica</dt><dd>{{ $cita->bitacora?->estaRegistrada() ? 'Registrada' : ($cita->bitacora ? 'Borrador' : 'Pendiente') }}</dd>
                <dt>Observaciones administrativas</dt><dd style="font-weight:400">{{ $cita->observaciones_administrativas ?? '—' }}</dd>
                @if ($cita->motivo_cancelacion)<dt>Motivo de cancelación</dt><dd style="font-weight:400">{{ $cita->motivo_cancelacion }}</dd>@endif
                <dt>Agendó</dt><dd>{{ $cita->agendador->nombre_completo }} · {{ $cita->created_at->format('d/m/Y H:i') }}</dd>
            </dl>
            @if ($cita->paciente->tutores->isNotEmpty() && $yo->can('ver', $cita->paciente))
                <p class="texto-suave texto-peq" style="margin-top:12px">Contacto: {{ $cita->paciente->tutorPrincipal()?->nombre_completo }} ({{ $cita->paciente->tutorPrincipal()?->pivot->parentesco }}) · {{ $cita->paciente->tutorPrincipal()?->telefono_celular }}</p>
            @endif
        </section>

        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Trazabilidad</p><h2>Historial de estados</h2></div></div>
            <ul class="linea-tiempo">
                @foreach ($cita->historialEstados as $h)
                    <li><strong>{{ $h->estado_anterior ? \App\Models\Cita::ESTADOS[$h->estado_anterior].' → ' : '' }}{{ \App\Models\Cita::ESTADOS[$h->estado_nuevo] }}</strong>
                        <div class="texto-suave texto-peq">{{ $h->cambiado_en->format('d/m/Y H:i') }} · {{ $h->usuario->nombre_corto }}@if ($h->motivo) · {{ $h->motivo }}@endif</div></li>
                @endforeach
            </ul>
        </section>
    </div>

    <aside>
        @can('registrarAsistencia', $cita)
            @if ($cita->inicia_en->isToday() || $cita->inicia_en->isPast())
            @php($desdeInasistencia = $cita->inicia_en->copy()->addMinutes(\App\Models\Cita::TOLERANCIA_INASISTENCIA_MINUTOS))
            <section class="panel">
                <div class="panel-cabecera"><div><p class="etiqueta">Asistencia</p><h3>Asistencia del paciente</h3><p>Se distingue de la finalización: la cita se completa al registrar la bitácora.</p></div></div>
                @if ($cita->situacion() === 'sin_asistencia')
                    <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>El horario de la cita ya terminó y la asistencia no se registró. Puedes registrarla ahora; quedará marcada en la auditoría como registro posterior al horario.</div></div>
                @endif
                <form method="POST" action="{{ route('citas.asistencia', $cita) }}" class="formulario">
                    @csrf
                    <div class="campo"><label for="notas_asist">Nota (opcional)</label><input id="notas_asist" name="notas" maxlength="500" placeholder="Ej. llegó 10 min tarde"></div>
                    <div class="acciones">
                        @if ($cita->admiteRegistrarAsistio())<button class="btn" type="submit" name="asistio" value="1">Asistió</button>@endif
                        @if ($cita->admiteRegistrarInasistencia())<button class="btn-borde" type="submit" name="asistio" value="0" data-confirmar-envio="¿Registrar que {{ $cita->paciente->nombre_completo }} no asistió?">No asistió</button>@endif
                    </div>
                    @if ($cita->inicia_en->isFuture())
                        <p class="texto-suave texto-peq">«Asistió» se habilita a las {{ $cita->inicia_en->format('H:i') }}; «No asistió», a las {{ $desdeInasistencia->format('H:i') }} ({{ \App\Models\Cita::TOLERANCIA_INASISTENCIA_MINUTOS }} min de tolerancia).</p>
                    @elseif ($desdeInasistencia->isFuture() && $cita->estado === 'programada')
                        <p class="texto-suave texto-peq">«No asistió» se habilita a las {{ $desdeInasistencia->format('H:i') }} ({{ \App\Models\Cita::TOLERANCIA_INASISTENCIA_MINUTOS }} min de tolerancia).</p>
                    @endif
                </form>
            </section>
            @endif
        @endcan

        @can('editar', $cita)
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Gestión</p><h3>Especialistas y módulo</h3></div></div>
            <form method="POST" action="{{ route('citas.update', $cita) }}" class="formulario">
                @csrf @method('PUT')
                <div class="campo"><label for="e_area">Módulo</label><select id="e_area" name="area_clinica_id">@foreach ($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $cita->area_clinica_id)>{{ $a->nombre }}</option>@endforeach</select></div>
                <div class="campo"><label for="e_resp">Responsable</label><select id="e_resp" name="responsable_id">@foreach ($especialistas->filter->puedeSerResponsable() as $e)<option value="{{ $e->id }}" @selected($e->id === $resp?->usuario_id)>{{ $e->nombre_completo }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'responsable_id'])</div>
                <label class="casilla"><input type="checkbox" name="requiere_coterapeuta" value="1" @checked($cita->requiere_coterapeuta)><span>Requiere co-terapeuta</span></label>
                <div class="campo"><label for="e_co">Co-terapeuta</label><select id="e_co" name="coterapeuta_id"><option value="">Sin co-terapeuta</option>@foreach ($especialistas as $e)<option value="{{ $e->id }}" @selected($e->id === $co?->usuario_id)>{{ $e->nombre_completo }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'coterapeuta_id'])</div>
                <div class="campo"><label for="e_obs">Observaciones administrativas</label><textarea id="e_obs" name="observaciones_administrativas" style="min-height:70px">{{ $cita->observaciones_administrativas }}</textarea></div>
                <button class="btn-suave" type="submit">Guardar cambios</button>
            </form>
        </section>
        @endcan

        @if ($yo->can('reagendar', $cita) || $yo->can('cancelar', $cita) || $yo->can('corregir', $cita))
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Gestión</p><h3>Acciones</h3></div></div>
            <div class="formulario">
                @can('reagendar', $cita)<button type="button" class="btn" data-abrir-modal="dlgReagendar">Reagendar</button>@endcan
                @can('cancelar', $cita)<button type="button" class="btn-borde" data-abrir-modal="dlgCancelar">Cancelar cita</button>@endcan
                @can('corregir', $cita)
                    <a href="{{ route('citas.corregir', $cita) }}" class="btn-suave"><svg class="ico"><use href="#i-candado"/></svg>Corrección autorizada</a>
                    <p class="texto-suave texto-peq">La fecha, hora y especialistas de una cita pasada o completada solo se corrigen con autorización del coordinador (RN08).</p>
                @endcan
            </div>
        </section>
        @endif

        @if ($cita->observaciones->isNotEmpty())
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Sesión</p><h3>Observaciones de participantes</h3></div></div>
            <p class="texto-suave texto-peq">Visibles en la bitácora para el personal clínico autorizado ({{ $cita->observaciones->count() }}).</p>
        </section>
        @endif
    </aside>
</div>

@can('reagendar', $cita)
<dialog class="modal" id="dlgReagendar">
    <form method="POST" action="{{ route('citas.reagendar', $cita) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">Reagendamiento</p><h2>Nueva fecha y hora</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario">
            <p class="texto-suave">La cita actual quedará como «Reagendada» y se creará una nueva ligada a ella.</p>
            <div class="campos">
                <div class="campo"><label for="r_fecha" class="requerido">Fecha</label><input type="date" id="r_fecha" name="fecha" min="{{ today()->toDateString() }}" value="{{ old('fecha') }}" required>@include('parciales.error', ['campo' => 'fecha'])</div>
                <div class="campo"><label for="r_area">Módulo</label><select id="r_area" name="area_clinica_id">@foreach ($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $cita->area_clinica_id)>{{ $a->nombre }}</option>@endforeach</select></div>
                <div class="campo"><label for="r_ini" class="requerido">Inicio</label><input type="time" id="r_ini" name="hora_inicio" value="{{ old('hora_inicio', $cita->inicia_en->format('H:i')) }}" required></div>
                <div class="campo"><label for="r_fin" class="requerido">Término</label><input type="time" id="r_fin" name="hora_fin" value="{{ old('hora_fin', $cita->termina_en->format('H:i')) }}" required>@include('parciales.error', ['campo' => 'hora_fin'])</div>
                <div class="campo"><label for="r_resp" class="requerido">Responsable</label><select id="r_resp" name="responsable_id">@foreach ($especialistas->filter->puedeSerResponsable() as $e)<option value="{{ $e->id }}" @selected($e->id === $resp?->usuario_id)>{{ $e->nombre_completo }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'responsable_id'])</div>
                <div class="campo"><label for="r_co">Co-terapeuta</label><select id="r_co" name="coterapeuta_id"><option value="">Sin co-terapeuta</option>@foreach ($especialistas as $e)<option value="{{ $e->id }}" @selected($e->id === $co?->usuario_id)>{{ $e->nombre_completo }}</option>@endforeach</select></div>
            </div>
            <input type="hidden" name="requiere_coterapeuta" value="{{ $cita->requiere_coterapeuta ? 1 : 0 }}">
            <div class="campo"><label for="r_motivo">Motivo del reagendamiento</label><input id="r_motivo" name="motivo" maxlength="500" placeholder="Ej. a petición del tutor"></div>
        </div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Reagendar</button></div>
    </form>
</dialog>
@endcan
@can('cancelar', $cita)
<dialog class="modal" id="dlgCancelar">
    <form method="POST" action="{{ route('citas.cancelar', $cita) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">Cancelación</p><h2>Cancelar cita</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario"><div class="campo"><label for="c_motivo" class="requerido">Motivo</label><textarea id="c_motivo" name="motivo" required minlength="5"></textarea></div></div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Volver</button><button class="btn-peligro" type="submit">Cancelar cita</button></div>
    </form>
</dialog>
@endcan
@endsection