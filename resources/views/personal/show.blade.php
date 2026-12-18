@extends('layouts.app', ['tituloPagina' => $usuario->nombre_completo])
@section('encabezado')
    <x-encabezado :titulo="$usuario->nombre_completo" etiqueta="Personal · Expediente del colaborador" :descripcion="$usuario->correo.' · '.(\App\Models\Usuario::ESTADOS[$usuario->estado])">
        <a href="{{ route('personal.index') }}" class="btn-borde" data-regresar>‹ Equipo</a>
        @can('personal.gestionar')<a href="{{ route('personal.edit', $usuario) }}" class="btn-suave"><svg class="ico"><use href="#i-editar"/></svg>Editar perfil</a>@endcan
    </x-encabezado>
@endsection
@section('contenido')
@php($p = $usuario->perfil)
<div class="metricas">
    <x-metrica rotulo="Estado de la cuenta" :valor="\App\Models\Usuario::ESTADOS[$usuario->estado]" :detalle="$usuario->motivo_estado" :tono="$usuario->estado === 'activa' ? 'exito' : 'peligro'" />
    <x-metrica rotulo="Pacientes asignados" :valor="$estadisticas['pacientes']" />
    <x-metrica rotulo="Citas este mes" :valor="$estadisticas['citas_mes']" />
</div>

<div class="rejilla rejilla-principal">
    <div>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Información personal y profesional</p><h2>Datos del colaborador</h2></div>
                @can('personal.gestionar')<button type="button" class="btn-suave btn-peq" data-abrir-modal="dlgIdentidad"><svg class="ico"><use href="#i-candado"/></svg>Datos críticos</button>@endcan</div>
            <dl class="datos">
                <dt>Nombre</dt><dd>{{ $usuario->nombre_completo }}</dd>
                <dt>Correo de acceso</dt><dd>{{ $usuario->correo }}</dd>
                <dt>CURP</dt><dd>{{ $p?->curp ?? '—' }}</dd>
                <dt>Fecha de nacimiento</dt><dd>{{ $p?->fecha_nacimiento?->format('d/m/Y') ?? '—' }} @if ($p?->edad)({{ $p->edad }} años)@endif</dd>
                <dt>Sexo</dt><dd>{{ \App\Models\Paciente::SEXOS[$p?->sexo] ?? '—' }}</dd>
                <dt>Teléfono</dt><dd>{{ $p?->telefono ?? '—' }}</dd>
                <dt>Dirección</dt><dd>{{ $p?->direccion ?? '—' }}</dd>
                <dt>Licenciatura</dt><dd>{{ $p?->licenciatura ?? '—' }}</dd>
                <dt>Matrícula · Semestre</dt><dd>{{ $p?->matricula ?? '—' }} · {{ $p?->semestre ?? '—' }}</dd>
                <dt>Tipo de perfil · Modalidad</dt><dd>{{ \App\Models\PerfilPersonal::TIPOS[$p?->tipo_perfil] ?? '—' }} · {{ \App\Models\PerfilPersonal::MODALIDADES[$p?->modalidad] ?? '—' }}</dd>
                <dt>Áreas</dt><dd>{{ $p?->areas->pluck('nombre')->implode(', ') ?: '—' }}</dd>
                <dt>Antecedentes</dt><dd style="font-weight:400">{{ $p?->antecedentes ?? '—' }}</dd>
                <dt>Contactos de emergencia</dt><dd>@forelse ($p?->contactosEmergencia ?? [] as $c){{ $c->nombre_completo }} ({{ $c->parentesco }}) · {{ $c->telefono }}<br>@empty — @endforelse</dd>
            </dl>
        </section>

        @can('personal.gestionar')@include('parciales.contactos-emergencia', ['usuario' => $usuario])@endcan

        @can('personal.documentos.ver')
        <section class="panel" id="expediente">
            <div class="panel-cabecera"><div><p class="etiqueta">Confidencial · solo coordinación</p><h2>Expediente documental</h2><p>Cada consulta queda registrada en la auditoría. El colaborador puede enviar sus documentos pendientes desde «Mi perfil»; aquí se aprueban o rechazan.</p></div></div>
            @if ($p)@include('parciales.expediente-documental', ['perfil' => $p])@endif
            @if ($documentos->contains(fn ($d) => $d->estado_revision === 'en_revision' && ! $d->trashed()))
                @can('personal.documentos.gestionar')
                    <form id="aprobar-documentos" method="POST" action="{{ route('documentos.aprobar-lote', $usuario) }}" class="acciones fin" style="margin:14px 0" data-confirmar="Se aprobarán únicamente los PDF seleccionados.">
                        @csrf
                        <span class="texto-suave texto-peq">Selecciona uno o varios PDF en revisión.</span>
                        @include('parciales.error', ['campo' => 'documentos'])
                        <button class="btn" type="submit">Aprobar seleccionados</button>
                    </form>
                @endcan
            @endif
            <div class="tabla-contenedor">
                <table class="tabla">
                    <thead><tr><th>Documento</th><th>Archivo</th><th>Tamaño</th><th>Cargado</th><th>Revisión</th><th>Vigencia</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($documentos as $d)
                        <tr>
                            <td>
                                @if ($d->estado_revision === 'en_revision' && ! $d->trashed())
                                    @can('personal.documentos.gestionar')
                                        <input type="checkbox" name="documentos[]" value="{{ $d->id }}" form="aprobar-documentos" aria-label="Seleccionar {{ $d->tipo_legible }} para aprobación">
                                    @endcan
                                @endif
                                <strong>{{ $d->tipo_legible }}</strong>
                            </td>
                            <td class="texto-peq">{{ $d->nombre_original }}</td>
                            <td class="texto-peq">{{ number_format($d->tamano_bytes / 1024, 0) }} KB</td>
                            <td class="texto-peq">{{ $d->created_at->format('d/m/Y') }}@if ($d->subido_por === $usuario->id)<br>por el colaborador @endif</td>
                            <td><x-estado :valor="$d->estado_revision" :etiquetas="\App\Models\DocumentoPersonal::ESTADOS_REVISION" />
                                @if ($d->aprobacion_cancelada)<br><span class="texto-suave texto-peq">Motivo de cancelación: {{ $d->motivo_cancelacion }}</span>
                                @elseif ($d->estado_revision === 'rechazado')<br><span class="texto-suave texto-peq">{{ $d->motivo_rechazo }}</span>@endif</td>
                            <td>@if ($d->aprobacion_cancelada)<span class="estado estado-reagendada">Aprobación cancelada</span>@elseif ($d->trashed())<span class="estado estado-reagendada">Reemplazado</span>@elseif ($d->estado_revision === 'aprobado')<span class="estado estado-activa">Vigente</span>@else<span class="texto-suave">—</span>@endif</td>
                            <td class="acciones fin"><a href="{{ route('documentos.show', $d->id) }}" data-pdf-preview data-pdf-title="{{ $d->tipo_legible }}" class="btn-texto">Ver</a><a href="{{ route('documentos.show', [$d->id, 'descargar' => 1]) }}" class="btn-texto">Descargar</a>
                                @if ($d->estado_revision === 'en_revision' && ! $d->trashed())
                                    @can('personal.documentos.gestionar')
                                        <form method="POST" action="{{ route('documentos.aprobar', $d) }}" data-confirmar="¿Aprobar este documento? Reemplazará al vigente del mismo tipo.">@csrf<button class="btn-texto" type="submit">Aprobar</button></form>
                                        <details class="desplegable-en-linea"><summary class="btn-texto">Rechazar</summary>
                                            <form method="POST" action="{{ route('documentos.rechazar', $d) }}" class="formulario">@csrf
                                                <div class="campo"><label for="motivo-{{ $d->id }}">Motivo del rechazo</label><input id="motivo-{{ $d->id }}" name="motivo" placeholder="Indica qué debe corregirse" required minlength="5" maxlength="500"></div>
                                                <button class="btn-peligro btn-peq" type="submit">Rechazar documento</button></form></details>
                                    @endcan
                                @elseif ($d->estado_revision === 'aprobado' && ! $d->trashed())
                                    @can('personal.documentos.gestionar')
                                        <details class="desplegable-en-linea"><summary class="btn-texto">Cancelar aprobación</summary>
                                            <form method="POST" action="{{ route('documentos.cancelar-aprobacion', $d) }}" class="formulario" data-confirmar="¿Cancelar la aprobación? El PDF se conservará en el historial.">@csrf
                                                <div class="campo"><label for="motivo-cancelar-{{ $d->id }}">Motivo de cancelación</label><input id="motivo-cancelar-{{ $d->id }}" name="motivo" placeholder="Indica por qué se cancela" required minlength="5" maxlength="500"></div>
                                                <button class="btn-peligro btn-peq" type="submit">Cancelar aprobación</button></form></details>
                                    @endcan
                                @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="vacio">No hay documentos cargados.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($p)@can('personal.documentos.gestionar')
            @php($expedienteActual = $p->expedienteDocumental())
            <form method="POST" action="{{ route('documentos.store', $usuario) }}" enctype="multipart/form-data" class="barra-busqueda" style="margin-top:14px">
                @csrf
                <select name="tipo" required aria-label="Tipo de documento">
                    <option value="" disabled @selected(! old('tipo'))>Selecciona un apartado</option>
                    @foreach (config('clinica.documentos_requeridos') as $k => $t)
                        @php($bloqueado = $k !== 'constancia_curso' && ($expedienteActual[$k]['estado'] ?? null) === 'aprobado')
                        <option value="{{ $k }}" @disabled($bloqueado) @selected(old('tipo') === $k && ! $bloqueado)>{{ $t }}{{ $bloqueado ? ' · Aprobado' : '' }}</option>
                    @endforeach
                </select>
                <input type="file" name="archivo" accept="application/pdf" required aria-label="Archivo PDF" style="flex:1">
                <button class="btn-suave" type="submit">Incorporar documento</button>
            </form>
            @endcan @endif
            @include('parciales.error', ['campo' => 'archivo'])
            @include('parciales.error', ['campo' => 'documento'])
            @if ($p?->cursos->isNotEmpty())
                <h3 style="margin-top:18px">Cursos declarados</h3>
                <ul class="lista-limpia lista-items">
                    @foreach ($p->cursos as $c)<li><span>{{ $c->nombre }} <span class="texto-suave">· {{ $c->institucion ?? '—' }} · {{ $c->fecha_conclusion?->format('m/Y') ?? '—' }}</span></span>
                        @if ($c->documento)<a href="{{ route('documentos.show', $c->documento_personal_id) }}" data-pdf-preview data-pdf-title="Constancia: {{ $c->nombre }}" class="btn-texto">Constancia</a>@endif</li>@endforeach
                </ul>
            @endif
        </section>
        @endcan

        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Supervisión</p><h2>Actividad reciente</h2></div>
                @can('auditoria.ver')<a href="{{ route('auditoria.index', ['usuario' => $usuario->id]) }}" class="btn-suave btn-peq">Ver toda la actividad</a>@endcan</div>
            <ul class="lista-limpia lista-items">
                @forelse ($actividad as $m)<li><span>{{ $m->descripcion }}</span><span class="texto-suave texto-peq">{{ $m->created_at->format('d/m/Y H:i') }}</span></li>
                @empty<li class="texto-suave">Sin actividad registrada.</li>@endforelse
            </ul>
        </section>
    </div>

    <aside>
        @can('personal.roles')
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Control de acceso</p><h3>Roles asignados</h3><p>Una cuenta puede tener varios roles; sus permisos se suman.</p></div></div>
            <form method="POST" action="{{ route('personal.roles', $usuario) }}" class="formulario">
                @csrf @method('PUT')
                @foreach ($roles as $r)
                    <label class="casilla"><input type="checkbox" name="roles[]" value="{{ $r->id }}" @checked($usuario->roles->contains('id', $r->id)) @disabled($usuario->estado !== 'activa')>
                        <span><strong>{{ $r->nombre }}</strong><br><span class="texto-suave texto-peq">{{ $r->descripcion }}</span></span></label>
                @endforeach
                @include('parciales.error', ['campo' => 'roles'])
                <div class="campo"><label for="cs-roles">Tu contraseña de seguridad</label><input type="password" id="cs-roles" name="contrasena_seguridad" autocomplete="off"><span class="ayuda">Solo se pide si asignas o retiras el rol de Coordinador.</span>@include('parciales.error', ['campo' => 'contrasena_seguridad'])</div>
                @if ($usuario->estado === 'activa')<button class="btn" type="submit">Guardar roles</button>@else<p class="texto-suave texto-peq">Los roles se asignan a cuentas activas.</p>@endif
            </form>
        </section>
        @endcan

        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Cuenta</p><h3>Acciones</h3></div></div>
            <div class="formulario">
                @if ($usuario->estado === 'activa' && auth()->user()->can('personal.suspender') && $usuario->id !== auth()->id())
                    <button type="button" class="btn-peligro" data-abrir-modal="dlgSuspender">Suspender cuenta</button>
                @elseif ($usuario->estado === 'suspendida' && auth()->user()->can('personal.suspender'))
                    <button type="button" class="btn" data-abrir-modal="dlgReactivar">Reactivar cuenta</button>
                @endif
                @if ($usuario->estado === 'activa' && auth()->user()->can('personal.gestionar'))
                    <button type="button" class="btn-suave" data-abrir-modal="dlgRestablecer">Asignar contraseña temporal</button>
                @endif
                @foreach ($usuario->solicitudesRegistro as $s)
                    <a href="{{ route('solicitudes.show', $s) }}" class="btn-borde">Solicitud del {{ $s->enviada_en->format('d/m/Y') }} · {{ ucfirst($s->estado) }}</a>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Agenda</p><h3>Citas recientes</h3></div></div>
            <ul class="lista-limpia lista-items">
                @forelse ($citas as $c)<li><a href="{{ route('citas.show', $c) }}">{{ $c->paciente->nombre_completo }}</a><span class="texto-suave texto-peq">{{ $c->inicia_en->format('d/m H:i') }}</span></li>
                @empty<li class="texto-suave">Sin citas.</li>@endforelse
            </ul>
        </section>
    </aside>
</div>

{{-- Modales --}}
<dialog class="modal" id="dlgSuspender">
    <form method="POST" action="{{ route('personal.suspender', $usuario) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">RN07 · Baja laboral</p><h2>Suspender cuenta</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario">
            <p>La persona no podrá iniciar sesión y sus sesiones abiertas se cerrarán de inmediato. Se notificará a la coordinación y, si tiene citas futuras, a administración.</p>
            <div class="campo"><label for="motivo_susp" class="requerido">Motivo</label><textarea id="motivo_susp" name="motivo" placeholder="Explica brevemente el motivo de la suspensión" required minlength="5"></textarea></div>
        </div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn-peligro" type="submit">Suspender</button></div>
    </form>
</dialog>

<dialog class="modal" id="dlgReactivar">
    <form method="POST" action="{{ route('personal.reactivar', $usuario) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">Operación crítica</p><h2>Reactivar cuenta</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario">@include('parciales.autorizacion', ['prefijo' => 'react'])</div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Reactivar</button></div>
    </form>
</dialog>

<dialog class="modal" id="dlgRestablecer">
    <form method="POST" action="{{ route('personal.restablecer', $usuario) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">Acceso</p><h2>Contraseña temporal</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario">
            <p class="texto-suave">La persona deberá cambiarla al iniciar sesión. Sus sesiones abiertas se cerrarán.</p>
            <div class="campo"><label for="temporal" class="requerido">Contraseña temporal</label><input type="text" id="temporal" name="temporal" placeholder="Mínimo 10 caracteres" required minlength="10" autocomplete="off"></div>
        </div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Asignar</button></div>
    </form>
</dialog>

<dialog class="modal ancho" id="dlgIdentidad">
    <form method="POST" action="{{ route('personal.identidad', $usuario) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">Operación crítica</p><h2>Modificar datos críticos</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario">
            <div class="campos">
                <div class="campo"><label for="i_correo" class="requerido">Correo de acceso</label><input type="email" id="i_correo" name="campos[correo]" value="{{ old('campos.correo', $usuario->correo) }}" placeholder="correo@ejemplo.com" required></div>
                <div class="campo"><label for="i_curp">CURP</label><input id="i_curp" name="campos[curp]" value="{{ old('campos.curp', $p?->curp) }}" placeholder="18 caracteres" maxlength="18"></div>
                <div class="campo"><label for="i_nombre" class="requerido">Nombre(s)</label><input id="i_nombre" name="campos[nombre]" value="{{ old('campos.nombre', $p?->nombre) }}" placeholder="Nombre(s) del colaborador" required></div>
                <div class="campo"><label for="i_paterno" class="requerido">Apellido paterno</label><input id="i_paterno" name="campos[apellido_paterno]" value="{{ old('campos.apellido_paterno', $p?->apellido_paterno) }}" placeholder="Apellido paterno" required></div>
                <div class="campo"><label for="i_materno">Apellido materno</label><input id="i_materno" name="campos[apellido_materno]" value="{{ old('campos.apellido_materno', $p?->apellido_materno) }}" placeholder="Apellido materno"></div>
                <div class="campo"><label for="i_nac">Fecha de nacimiento</label><input type="date" id="i_nac" name="campos[fecha_nacimiento]" value="{{ old('campos.fecha_nacimiento', $p?->fecha_nacimiento?->toDateString()) }}"></div>
            </div>
            @include('parciales.autorizacion', ['prefijo' => 'ident'])
        </div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Guardar con autorización</button></div>
    </form>
</dialog>
@endsection
