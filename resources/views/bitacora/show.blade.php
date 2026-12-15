@extends('layouts.app', ['tituloPagina' => 'Bitácora clínica'])
@php($yo = auth()->user())
@php($registrada = $bitacora?->estaRegistrada())
@section('encabezado')
    <x-encabezado titulo="Bitácora de intervención" etiqueta="Bitácora clínica · Confidencial"
        :descripcion="$cita->paciente->nombre_completo.' · '.ucfirst($cita->inicia_en->translatedFormat('l j \d\e F')).' · '.$cita->inicia_en->format('H:i').'–'.$cita->termina_en->format('H:i').' · '.$cita->area->nombre">
        <a href="{{ route('citas.show', $cita) }}" class="btn-borde">‹ Cita</a>
        @can('verClinico', $cita->paciente)<a href="{{ route('pacientes.seguimiento', $cita->paciente) }}" class="btn-suave">Historial de seguimiento</a>@endcan
    </x-encabezado>
@endsection
@section('contenido')
<div class="rejilla rejilla-principal">
    <div>
    @if ($puedeEditar && ! $registrada)
        @if ($cita->inicia_en->isFuture())
            <div class="alerta alerta-info"><svg class="ico"><use href="#i-reloj"/></svg><div>La bitácora se llena después de realizar la intervención. Estará disponible a partir de las {{ $cita->inicia_en->format('H:i') }}.</div></div>
        @elseif (in_array($cita->estado, ['cancelada', 'reagendada', 'inasistencia']))
            <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>La cita está {{ mb_strtolower(\App\Models\Cita::ESTADOS[$cita->estado]) }}; no requiere bitácora.</div></div>
        @else
        <form method="POST" action="{{ route('bitacoras.store', $cita) }}" enctype="multipart/form-data" class="panel formulario" novalidate>
            @csrf
            <div class="panel-cabecera"><div><p class="etiqueta">{{ $bitacora ? 'Borrador guardado' : 'Nueva bitácora' }}</p><h2>Registro de la sesión</h2><p>Los cinco campos son obligatorios para registrar y cerrar la sesión.</p></div></div>
            <div class="campos">
                <div class="campo ancho"><label for="objetivo" class="requerido">1. Objetivo</label><span class="ayuda">Propósito que se busca alcanzar durante la intervención.</span><textarea id="objetivo" name="objetivo" required>{{ old('objetivo', $bitacora?->objetivo) }}</textarea>@include('parciales.error', ['campo' => 'objetivo'])</div>
                <div class="campo ancho"><label for="descripcion_actividad" class="requerido">2. Descripción de la actividad</label><span class="ayuda">Actividades realizadas durante la sesión.</span><textarea id="descripcion_actividad" name="descripcion_actividad" required style="min-height:130px">{{ old('descripcion_actividad', $bitacora?->descripcion_actividad) }}</textarea>@include('parciales.error', ['campo' => 'descripcion_actividad'])</div>
                <div class="campo ancho"><label for="observaciones" class="requerido">3. Observaciones</label><span class="ayuda">Comportamiento, respuestas, avances, dificultades o aspectos relevantes.</span><textarea id="observaciones" name="observaciones" required style="min-height:130px">{{ old('observaciones', $bitacora?->observaciones) }}</textarea>@include('parciales.error', ['campo' => 'observaciones'])</div>
                <div class="campo"><label for="hora_inicio" class="requerido">4. Hora real de inicio</label><input type="time" id="hora_inicio" name="hora_inicio" value="{{ old('hora_inicio', $bitacora?->hora_inicio ? substr($bitacora->hora_inicio, 0, 5) : $cita->inicia_en->format('H:i')) }}" required>@include('parciales.error', ['campo' => 'hora_inicio'])</div>
                <div class="campo"><label for="hora_termino" class="requerido">5. Hora real de término</label><input type="time" id="hora_termino" name="hora_termino" value="{{ old('hora_termino', $bitacora?->hora_termino ? substr($bitacora->hora_termino, 0, 5) : $cita->termina_en->format('H:i')) }}" required>@include('parciales.error', ['campo' => 'hora_termino'])</div>
                <div class="campo ancho">
                    <label for="evidencias">Evidencia fotográfica (opcional)</label>
                    <input type="file" id="evidencias" name="evidencias[]" accept="image/jpeg,image/png" multiple data-vista-previa="vistaEvidencias">
                    <span class="ayuda">JPG o PNG · máximo 5 imágenes de 5 MB por bitácora.</span>
                    @include('parciales.error', ['campo' => 'evidencias'])@include('parciales.error', ['campo' => 'evidencias.0'])
                    <div id="vistaEvidencias" class="acciones" style="margin-top:8px"></div>
                </div>
            </div>
            @unless ($cita->asistencia?->asistio)
                <label class="casilla seccion-form"><input type="checkbox" name="confirmar_asistencia" value="1" @checked(old('confirmar_asistencia'))>
                    <span>La asistencia aún no se registra en recepción. <strong>Confirmo que el paciente asistió</strong> (quedará registrado a mi nombre).</span></label>
                @include('parciales.error', ['campo' => 'confirmar_asistencia'])
            @endunless
            <div class="acciones fin">
                <button class="btn-borde" type="submit" name="accion" value="borrador" formnovalidate>Guardar borrador</button>
                <button class="btn" type="submit" name="accion" value="registrar" data-confirmar-envio>Registrar y cerrar sesión</button>
            </div>
        </form>
        @endif
    @endif

    @if ($registrada || ($bitacora && ! $puedeEditar))
        <section class="panel">
            <div class="panel-cabecera">
                <div><p class="etiqueta">Versión {{ $bitacora->version }} · {{ $registrada ? 'registrada el '.$bitacora->registrada_en->format('d/m/Y H:i') : 'borrador' }}</p><h2>Registro de la sesión</h2>
                    <p>Responsable: {{ $bitacora->autor->nombre_completo }}</p></div>
                @if ($puedeEditar && $registrada)
                    <a href="{{ route('bitacoras.corregir', $cita) }}" class="btn-suave btn-peq"><svg class="ico"><use href="#i-editar"/></svg>Corregir</a>
                @endif
            </div>
            <dl class="datos">
                <dt>Fecha de intervención</dt><dd>{{ $cita->inicia_en->format('d/m/Y') }}</dd>
                <dt>Horario real</dt><dd>{{ substr($bitacora->hora_inicio, 0, 5) }} – {{ substr($bitacora->hora_termino, 0, 5) }}</dd>
                <dt>Objetivo</dt><dd style="font-weight:400;white-space:pre-line">{{ $bitacora->objetivo }}</dd>
                <dt>Descripción de la actividad</dt><dd style="font-weight:400;white-space:pre-line">{{ $bitacora->descripcion_actividad }}</dd>
                <dt>Observaciones</dt><dd style="font-weight:400;white-space:pre-line">{{ $bitacora->observaciones }}</dd>
            </dl>
        </section>
    @elseif (! $puedeEditar)
        <div class="vacio-bloque">La bitácora de esta sesión aún no se ha registrado.</div>
    @endif

    @if ($bitacora)
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Evidencia</p><h3>Imágenes adjuntas ({{ $bitacora->evidencias->count() }})</h3></div></div>
            <div class="acciones">
                @forelse ($bitacora->evidencias as $e)
                    <figure style="margin:0;width:160px">
                        <a href="{{ route('evidencias.show', $e) }}" target="_blank" rel="noopener"><img src="{{ route('evidencias.show', $e) }}" alt="Evidencia {{ $loop->iteration }}" style="width:160px;height:120px;object-fit:cover;border-radius:10px;border:1px solid var(--borde)"></a>
                        @can('eliminar', $e)<form method="POST" action="{{ route('evidencias.destroy', $e) }}" data-confirmar="¿Retirar esta imagen de la bitácora?">@csrf @method('DELETE')<button class="btn-texto texto-peq" type="submit">Retirar</button></form>@endcan
                    </figure>
                @empty
                    <p class="texto-suave">Sin evidencia fotográfica.</p>
                @endforelse
            </div>
            @if ($puedeEditar && $registrada && $bitacora->evidencias->count() < config('clinica.limites.evidencias_por_bitacora'))
                <form method="POST" action="{{ route('bitacoras.evidencias', $cita) }}" enctype="multipart/form-data" class="barra-busqueda" style="margin-top:14px">
                    @csrf<input type="file" name="evidencias[]" accept="image/jpeg,image/png" multiple required style="flex:1"><button class="btn-suave" type="submit">Agregar evidencia</button>
                </form>
            @endif
        </section>
    @endif

    @if ($bitacora?->versiones->isNotEmpty())
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Integridad</p><h3>Versiones anteriores</h3><p>Ninguna corrección sobrescribe en silencio el registro original.</p></div></div>
            @foreach ($bitacora->versiones as $v)
                <details class="seccion-form" style="margin-bottom:10px">
                    <summary><strong>Versión {{ $v->version }}</strong> · reemplazada el {{ $v->created_at->format('d/m/Y H:i') }} por {{ $v->editor->nombre_corto }}@if ($v->solicitud_autorizacion_id) · <span class="pildora">con autorización</span>@endif</summary>
                    <p class="texto-peq" style="margin-top:8px"><strong>Justificación:</strong> {{ $v->justificacion }}</p>
                    <dl class="datos" style="margin-top:8px">
                        <dt>Horario</dt><dd>{{ substr($v->hora_inicio, 0, 5) }} – {{ substr($v->hora_termino, 0, 5) }}</dd>
                        <dt>Objetivo</dt><dd style="font-weight:400">{{ $v->objetivo }}</dd>
                        <dt>Actividad</dt><dd style="font-weight:400">{{ $v->descripcion_actividad }}</dd>
                        <dt>Observaciones</dt><dd style="font-weight:400">{{ $v->observaciones }}</dd>
                    </dl>
                </details>
            @endforeach
        </section>
    @endif
    </div>

    <aside>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Participantes</p><h3>Equipo de la sesión</h3></div></div>
            <ul class="lista-limpia lista-items">
                @foreach ($cita->participantes as $p)
                    <li><span>{{ $p->usuario->nombre_completo }}</span><span class="pildora">{{ $p->papel === 'responsable' ? 'Responsable' : 'Co-terapeuta' }}</span></li>
                @endforeach
                <li><span>Asistencia</span><span>{{ $cita->asistencia ? ($cita->asistencia->asistio ? 'Asistió' : 'No asistió') : 'Sin registrar' }}</span></li>
            </ul>
        </section>
@if ($cita->idCoterapeuta() !== null || $cita->observaciones->isNotEmpty())
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Colaboración</p><h3>Observaciones de la sesión</h3><p>El co-terapeuta documenta aquí sin modificar la bitácora del responsable.</p></div></div>
            <ul class="lista-limpia lista-items">
                @forelse ($cita->observaciones as $o)
                    <li style="display:block"><strong>{{ $o->autor->nombre_corto }}</strong> <span class="texto-suave texto-peq">· {{ $o->created_at->format('d/m/Y H:i') }}</span><p style="margin:4px 0 0;white-space:pre-line">{{ $o->contenido }}</p></li>
                @empty
                    <li class="texto-suave">Sin observaciones.</li>
                @endforelse
            </ul>
            @can('observar', $cita)
                <form method="POST" action="{{ route('bitacoras.observar', $cita) }}" class="formulario" style="margin-top:12px">
                    @csrf
                    <div class="campo"><label for="contenido">Agregar observación</label><textarea id="contenido" name="contenido" required minlength="3" style="min-height:80px"></textarea></div>
                    <button class="btn-suave" type="submit">Guardar observación</button>
                </form>
            @endcan
        </section>
@endif
    </aside>
</div>
@endsection
