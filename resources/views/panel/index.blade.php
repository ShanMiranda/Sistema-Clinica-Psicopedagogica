@extends('layouts.app', ['tituloPagina' => 'Panel'])

@section('encabezado')
    <x-encabezado titulo="Hola, {{ $yo->perfil?->nombre ?? 'bienvenido' }}" etiqueta="Panel principal"
        descripcion="{{ ucfirst(now()->translatedFormat('l j \d\e F \d\e Y')) }} · Resumen según el rol activo: {{ $yo->rolActivo()?->nombre }}." />
@endsection

@section('contenido')
    @if (count($resumenesRoles) > 1)
        <nav class="pestanas pestanas-rol" role="tablist" aria-label="Resumen por rol">
            @foreach ($resumenesRoles as $clave => $resumen)
                <form method="POST" action="{{ route('contexto.cambiar') }}">
                    @csrf
                    <input type="hidden" name="rol" value="{{ $clave }}">
                    <button class="{{ $clave === $rolActivoClave ? 'activa' : '' }}" type="submit" role="tab"
                        aria-selected="{{ $clave === $rolActivoClave ? 'true' : 'false' }}"
                        aria-controls="resumen-rol-{{ $clave }}">
                        {{ $resumen['rol']->nombre }}
                    </button>
                </form>
            @endforeach
        </nav>
        @foreach ($resumenesRoles as $clave => $resumen)
            <section class="panel resumen-rol" id="resumen-rol-{{ $clave }}" role="tabpanel"
                aria-label="Resumen de {{ $resumen['rol']->nombre }}" @if ($clave !== $rolActivoClave) hidden @endif>
                <div class="metricas">
                    @forelse ($resumen['metricas'] as $metrica)
                        <x-metrica :rotulo="$metrica['rotulo']" :valor="$metrica['valor']" :tono="$metrica['tono'] ?? null" />
                    @empty
                        <p class="texto-suave">No hay indicadores disponibles para este rol.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    @endif

    {{-- ======================= Coordinación ======================= --}}
    @if (isset($s['supervision']) || isset($s['agenda']))
        <h2 class="grupo-titulo">{{ isset($s['supervision']) ? 'Coordinación' : 'Agenda de la clínica' }}</h2>
    @endif
    @isset($s['supervision'])
        <div class="metricas" aria-label="Mi agenda">
            <x-metrica rotulo="Especialistas activos" :valor="$s['supervision']['terapeutas_activos']" detalle="Ver equipo" :href="route('personal.index')" />
            <x-metrica rotulo="Pacientes registrados" :valor="$s['supervision']['pacientes']" detalle="Ver directorio" :href="route('pacientes.index')" />
            <x-metrica rotulo="Solicitudes pendientes" :valor="$s['supervision']['solicitudes']" detalle="Revisar solicitudes" :href="route('solicitudes.index')" :tono="$s['supervision']['solicitudes'] ? 'aviso' : null" />
            <x-metrica rotulo="Autorizaciones pendientes" :valor="$s['supervision']['autorizaciones']" detalle="Atender autorizaciones" :href="route('autorizaciones.index')" :tono="$s['supervision']['autorizaciones'] ? 'aviso' : null" />
        </div>
    @endisset

    {{-- ======================= Agenda (Administrativo / Coordinador) ======================= --}}
    @isset($s['agenda'])
        <div class="metricas">
            <x-metrica rotulo="Citas de hoy" :valor="$s['agenda']['citas_hoy']->count()" detalle="Abrir calendario" :href="route('calendario')" />
            <x-metrica rotulo="Pendientes de hoy" :valor="$s['agenda']['pendientes']" detalle="Programadas sin asistencia" tono="aviso" />
            <x-metrica rotulo="Atendidas hoy" :valor="$s['agenda']['completadas']" detalle="Con bitácora registrada" tono="exito" />
            <x-metrica rotulo="Inasistencias hoy" :valor="$s['agenda']['inasistencias']" detalle="Pacientes que no asistieron" tono="peligro" />
            @if (! is_null($s['agenda']['sin_asistencia']))
                <x-metrica rotulo="Asistencias sin registrar" :valor="$s['agenda']['sin_asistencia']->count()" detalle="Citas ya terminadas" :tono="$s['agenda']['sin_asistencia']->isNotEmpty() ? 'peligro' : 'exito'" />
            @endif
        </div>

        @if ($s['agenda']['sin_asistencia']?->isNotEmpty())
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Pendiente</p><h2>Asistencias sin registrar</h2><p>Citas cuyo horario ya terminó sin que se registrara si el paciente asistió. El registro posterior queda auditado.</p></div></div>
            <div class="tabla-contenedor">
                <table class="tabla">
                    <thead><tr><th>Fecha</th><th>Paciente</th><th>Responsable</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($s['agenda']['sin_asistencia']->take(10) as $c)
                        <tr><td>{{ $c->inicia_en->translatedFormat('D d/m/Y H:i') }}</td><td>{{ $c->paciente->nombre_completo }}</td>
                            <td>{{ $c->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_corto }}</td>
                            <td class="acciones fin"><a href="{{ route('citas.show', $c) }}" class="btn btn-peq">Registrar</a></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($s['agenda']['sin_asistencia']->count() > 10)<p class="texto-suave texto-peq">Se muestran las 10 más antiguas de {{ $s['agenda']['sin_asistencia']->count() }}.</p>@endif
        </section>
        @endif

        <div class="rejilla rejilla-principal">
            <section class="panel">
                <div class="panel-cabecera">
                    <div><p class="etiqueta">Recepción</p><h2>Citas del día</h2><p>Registra la asistencia conforme llegan los pacientes.</p></div>
                    <div class="acciones">
                        @can('citas.agendar')<a href="{{ route('calendario', ['agendar' => 1]) }}" class="btn btn-peq"><svg class="ico"><use href="#i-mas"/></svg>Agendar</a>@endcan
                        @can('reportes.mensual')<a href="{{ route('reportes.index') }}" class="btn-suave btn-peq">Reporte mensual</a>@endcan
                    </div>
                </div>
                <div class="tabla-contenedor">
                    <table class="tabla">
                        <thead><tr><th>Hora</th><th>Paciente</th><th>Especialista</th><th>Módulo</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($s['agenda']['citas_hoy'] as $c)
                            <tr>
                                <td><strong>{{ $c->inicia_en->format('H:i') }}</strong>–{{ $c->termina_en->format('H:i') }}</td>
                                <td>{{ $c->paciente->nombre_completo }}</td>
                                <td>{{ $c->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_corto }}
                                    @if ($co = $c->participantes->firstWhere('papel', 'co_terapeuta'))<br><span class="texto-suave texto-peq">+ {{ $co->usuario->nombre_corto }}</span>@endif</td>
                                <td><span class="chip-color" style="background:{{ $c->area->color }}"></span>{{ $c->area->nombre }}</td>
                                <td><x-estado :valor="$c->situacion()" :etiquetas="\App\Models\Cita::SITUACIONES" /></td>
                                <td class="acciones fin">
                                    @if ($c->estado === 'programada' && $yo->can('registrarAsistencia', $c))
                                        @if ($c->admiteRegistrarAsistio())
                                            <form method="POST" action="{{ route('citas.asistencia', $c) }}" class="en-linea">@csrf<input type="hidden" name="asistio" value="1"><button class="btn btn-peq" type="submit">Asistió</button></form>
                                        @endif
                                        @if ($c->admiteRegistrarInasistencia())
                                            <form method="POST" action="{{ route('citas.asistencia', $c) }}" class="en-linea" data-confirmar="¿Registrar inasistencia de {{ $c->paciente->nombre_completo }}?">@csrf<input type="hidden" name="asistio" value="0"><button class="btn-borde btn-peq" type="submit">No asistió</button></form>
                                        @endif
                                    @endif
                                    <a href="{{ route('citas.show', $c) }}" class="btn-texto">Ver</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="vacio">No hay citas programadas para hoy.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <div>
                @isset($s['disponibilidad'])
                <section class="panel">
                    <div class="panel-cabecera"><div><p class="etiqueta">En este momento</p><h3>Disponibilidad</h3></div></div>
                    <ul class="lista-limpia lista-items">
                        @forelse ($s['disponibilidad'] as $d)
                            <li><span>{{ $d['usuario']->nombre_corto }}</span>
                                @if ($d['ocupado'])<span class="estado estado-en_curso">En sesión</span>@else<span class="estado estado-activa">Libre</span>@endif</li>
                        @empty
                            <li class="texto-suave">Aún no hay especialistas activos.</li>
                        @endforelse
                    </ul>
                </section>
                @endisset
                <section class="panel">
                    <div class="panel-cabecera"><div><p class="etiqueta">Agenda</p><h3>Próximas citas</h3></div></div>
                    <ul class="lista-limpia lista-items">
                        @forelse ($s['agenda']['proximas'] as $c)
                            <li><a href="{{ route('citas.show', $c) }}">{{ $c->paciente->nombre_completo }}</a><span class="texto-suave texto-peq">{{ $c->inicia_en->translatedFormat('D d/m H:i') }}</span></li>
                        @empty
                            <li class="texto-suave">Sin próximas citas.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    @endisset

    {{-- ======================= Mi práctica clínica ======================= --}}
    @isset($s['clinico'])
        <h2 class="grupo-titulo" @if ($yo->esCoordinador()) aria-label="Mi práctica clínica" @endif>Mi práctica clínica</h2>
        <div class="metricas">
            <x-metrica rotulo="Mis citas de hoy" :valor="$s['clinico']['hoy']->count()" detalle="Ver mi calendario" :href="route('calendario', ['ambito' => 'mias'])" />
            @if (! is_null($s['clinico']['pacientes']))
                <x-metrica rotulo="Mis pacientes asignados" :valor="$s['clinico']['pacientes']" detalle="Con asignación activa" :href="route('pacientes.index', ['asignados' => 1])" />
            @endif
            @if ($s['clinico']['sin_asistencia'])
                <x-metrica rotulo="Asistencias sin registrar" :valor="$s['clinico']['sin_asistencia']" detalle="De citas en que soy responsable" tono="peligro" />
            @endif
            @can('bitacora.registrar')
                <x-metrica rotulo="Bitácoras pendientes" :valor="$s['clinico']['pendientes_bitacora']->count()" detalle="Sesiones sin cerrar" :tono="$s['clinico']['pendientes_bitacora']->count() ? 'aviso' : 'exito'" />
                <x-metrica rotulo="Sesiones registradas" :valor="$s['clinico']['sesiones_registradas']" detalle="Historial de seguimiento" />
            @endcan
        </div>

        <div class="rejilla rejilla-2">
            <section class="panel">
                <div class="panel-cabecera"><div><p class="etiqueta">Intervenciones</p><h2>Mis sesiones de hoy</h2></div>
                    <a href="{{ route('calendario', ['ambito' => 'mias']) }}" class="btn-suave btn-peq">Calendario personal</a></div>
                <ul class="lista-limpia lista-items">
                    @forelse ($s['clinico']['hoy'] as $c)
                        <li>
                            <div>
                                <strong>{{ $c->inicia_en->format('H:i') }}</strong> · {{ $c->paciente->nombre_completo }}
                                <div class="texto-suave texto-peq">{{ $c->area->nombre }} · {{ $c->idResponsable() === $yo->id ? 'Responsable' : 'Co-terapeuta' }}</div>
                            </div>
                            <div class="acciones">
                                <x-estado :valor="$c->situacion()" :etiquetas="\App\Models\Cita::SITUACIONES" />
                                @if ($yo->can('registrarBitacora', $c) && $c->inicia_en->isPast() && ! $c->bitacora?->estaRegistrada())
                                    <a href="{{ route('bitacoras.show', $c) }}" class="btn btn-peq">Bitácora</a>
                                @else
                                    <a href="{{ route('citas.show', $c) }}" class="btn-texto">Ver</a>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="texto-suave">No tienes sesiones hoy.</li>
                    @endforelse
                </ul>
            </section>

            @can('bitacora.registrar')
            <section class="panel">
                <div class="panel-cabecera"><div><p class="etiqueta">Seguimiento</p><h2>Bitácoras pendientes de registrar</h2><p>Sesiones ya iniciadas sin bitácora registrada.</p></div></div>
                <ul class="lista-limpia lista-items">
                    @forelse ($s['clinico']['pendientes_bitacora'] as $c)
                        <li><div>{{ $c->paciente->nombre_completo }}<div class="texto-suave texto-peq">{{ $c->inicia_en->translatedFormat('l d/m H:i') }} · {{ $c->etiquetaSituacion() }} · {{ $c->bitacora ? 'Borrador guardado' : 'Sin iniciar' }}</div></div>
                            <a href="{{ route('bitacoras.show', $c) }}" class="btn btn-peq">Registrar</a></li>
                    @empty
                        <li class="texto-suave">¡Todo al día! No tienes bitácoras pendientes.</li>
                    @endforelse
                </ul>
            </section>
            @else
            <section class="panel">
                <div class="panel-cabecera"><div><p class="etiqueta">Agenda</p><h2>Próximas intervenciones</h2></div></div>
                <ul class="lista-limpia lista-items">
                    @forelse ($s['clinico']['proximas'] as $c)
                        <li><a href="{{ route('citas.show', $c) }}">{{ $c->paciente->nombre_completo }}</a><span class="texto-suave texto-peq">{{ $c->inicia_en->translatedFormat('D d/m H:i') }}</span></li>
                    @empty
                        <li class="texto-suave">Sin próximas intervenciones.</li>
                    @endforelse
                </ul>
            </section>
            @endcan
        </div>

        @can('bitacora.registrar')
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Agenda</p><h2>Próximas intervenciones</h2></div></div>
            <div class="tabla-contenedor">
                <table class="tabla">
                    <thead><tr><th>Fecha</th><th>Paciente</th><th>Módulo</th><th>Mi papel</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($s['clinico']['proximas'] as $c)
                        <tr><td>{{ $c->inicia_en->translatedFormat('D d/m/Y H:i') }}</td><td>{{ $c->paciente->nombre_completo }}</td><td>{{ $c->area->nombre }}</td>
                            <td>{{ $c->idResponsable() === $yo->id ? 'Responsable' : 'Co-terapeuta' }}</td><td><a href="{{ route('citas.show', $c) }}" class="btn-texto">Ver</a></td></tr>
                    @empty
                        <tr><td colspan="5" class="vacio">Sin próximas intervenciones.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endcan
    @endisset

    {{-- ======================= Actividad y notificaciones ======================= --}}
    <h2 class="grupo-titulo">{{ isset($s['actividad']) ? 'Actividad y avisos' : 'Avisos' }}</h2>
    <div class="rejilla {{ isset($s['actividad']) ? 'rejilla-2' : '' }}">
        @isset($s['actividad'])
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Supervisión</p><h2>Actividad reciente del personal</h2></div>
                <a href="{{ route('auditoria.index') }}" class="btn-suave btn-peq">Auditoría completa</a></div>
            <ul class="lista-limpia lista-items">
                @forelse ($s['actividad'] as $m)
                    <li><div>{{ $m->descripcion }}<div class="texto-suave texto-peq">{{ $m->usuario?->nombre_corto ?? 'Sistema' }} · {{ $m->rol?->nombre ?? '—' }} · {{ $m->created_at->diffForHumans() }}</div></div></li>
                @empty
                    <li class="texto-suave">Sin movimientos registrados.</li>
                @endforelse
            </ul>
        </section>
        @endisset
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Centro de notificaciones</p><h2>Notificaciones recientes</h2></div>
                <a href="{{ route('notificaciones.index') }}" class="btn-suave btn-peq">Ver todas</a></div>
            <ul class="lista-limpia lista-items">
                @forelse ($s['notificaciones'] as $n)
                    <li>
                        <div>@if (! $n->leida_en)<span class="chip-color" style="background:var(--primario)"></span>@endif<strong>{{ $n->titulo }}</strong><div class="texto-suave texto-peq">{{ $n->mensaje }}</div></div>
                        <span class="texto-suave texto-peq">{{ $n->created_at->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="texto-suave">No tienes notificaciones.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection