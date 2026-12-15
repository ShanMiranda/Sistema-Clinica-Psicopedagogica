@extends('layouts.app', ['tituloPagina' => $paciente->nombre_completo])
@php($yo = auth()->user())
@section('encabezado')
    <x-encabezado :titulo="$paciente->nombre_completo" etiqueta="Expediente {{ $paciente->folio }}"
        :descripcion="$paciente->edad_legible.' · '.($paciente->area?->nombre ?? 'Área por definir').' · Registrado el '.$paciente->created_at->format('d/m/Y')">
        <a href="{{ route('pacientes.index') }}" class="btn-borde">‹ Directorio</a>
        @can('editar', $paciente)<a href="{{ route('pacientes.edit', $paciente) }}" class="btn-suave"><svg class="ico"><use href="#i-editar"/></svg>Editar</a>@endcan
    </x-encabezado>
@endsection
@section('contenido')
@if ($paciente->estado_expediente !== 'activo')
    <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>Expediente <strong>{{ \App\Models\Paciente::ESTADOS[$paciente->estado_expediente] }}</strong>. {{ $paciente->motivo_estado }}</div></div>
@endif

<nav class="pestanas" aria-label="Secciones del expediente">
    @php($pestanas = ['general' => 'Datos generales', 'tutores' => 'Tutores', 'citas' => 'Historial de citas', 'plan' => 'Plan de intervención'] + ($clinico ? ['seguimiento' => 'Seguimiento clínico', 'cuestionario' => 'Cuestionario inicial', 'evaluaciones' => 'Evaluaciones'] : []))
    @foreach ($pestanas as $k => $t)
        <a href="{{ $k === 'seguimiento' ? route('pacientes.seguimiento', $paciente) : route('pacientes.show', [$paciente, 'pestana' => $k]) }}" class="{{ $pestana === $k ? 'activa' : '' }}">{{ $t }}</a>
    @endforeach
</nav>

@if ($pestana === 'general')
<div class="rejilla rejilla-principal">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Información administrativa</p><h2>Datos del paciente</h2></div>
            <x-estado :valor="$paciente->estado_expediente" :etiquetas="\App\Models\Paciente::ESTADOS" /></div>
        <dl class="datos">
            <dt>Folio</dt><dd>{{ $paciente->folio }}</dd>
            <dt>Nombre completo</dt><dd>{{ $paciente->nombre_completo }}</dd>
            <dt>Fecha de nacimiento</dt><dd>{{ $paciente->fecha_nacimiento->format('d/m/Y') }} · {{ $paciente->edad_legible }}</dd>
            <dt>CURP</dt><dd>{{ $paciente->curp ?? '—' }}</dd>
            <dt>Sexo</dt><dd>{{ \App\Models\Paciente::SEXOS[$paciente->sexo] ?? '—' }}</dd>
            <dt>Escuela</dt><dd>{{ $paciente->escuela ?? '—' }}</dd>
            <dt>Nivel y grado</dt><dd>{{ $paciente->nivel_escolar ?? '—' }} · {{ $paciente->grado_escolar ?? '—' }}</dd>
            <dt>Área de atención</dt><dd>{{ $paciente->area?->nombre ?? 'Por definir' }}</dd>
            <dt>Motivo de consulta</dt><dd style="font-weight:400">{{ $paciente->motivo_consulta ?? '—' }}</dd>
            <dt>Datos generales</dt><dd style="font-weight:400">{{ $paciente->datos_generales ?? '—' }}</dd>
            <dt>Cuestionario inicial</dt><dd>{{ $paciente->cuestionario_completado ? 'Completado' : 'Pendiente' }}</dd>
            <dt>Registró</dt><dd>{{ $paciente->registrador?->nombre_completo }} · {{ $paciente->created_at->format('d/m/Y H:i') }}</dd>
        </dl>
    </section>
    <aside>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Atención</p><h3>Especialistas asignados</h3></div></div>
            <ul class="lista-limpia lista-items">
                @forelse ($paciente->asignaciones->where('estado', 'activa') as $a)
                    <li><span>{{ $a->usuario->nombre_completo }}<br><span class="texto-suave texto-peq">{{ $a->usuario->roles->filter(fn ($r) => $r->es_clinico || in_array($r->clave, config('clinica.roles_responsables'), true))->pluck('nombre')->implode(', ') }} · desde {{ $a->asignado_en->format('d/m/Y') }}</span></span>
                        @can('asignar', $paciente)<form method="POST" action="{{ route('asignaciones.finalizar', $a) }}" data-confirmar="¿Finalizar la asignación de {{ $a->usuario->nombre_corto }}? Perderá acceso al expediente clínico.">@csrf<button class="btn-texto" type="submit">Finalizar</button></form>@endcan</li>
                @empty
                    <li class="texto-suave">Sin especialistas asignados.</li>
                @endforelse
            </ul>
            @can('asignar', $paciente)
                <form method="POST" action="{{ route('pacientes.asignar', $paciente) }}" class="acciones" style="margin-top:12px">
                    @csrf
                    <select name="usuario_id" required aria-label="Especialista" style="flex:1"><option value="">Asignar especialista…</option>@foreach ($especialistas as $e)<option value="{{ $e->id }}">{{ $e->nombre_completo }}</option>@endforeach</select>
                    <button class="btn-suave btn-peq" type="submit">Asignar</button>
                </form>
            @endcan
        </section>
        @can('cambiarEstado', $paciente)
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Coordinación</p><h3>Estado del expediente</h3><p>Suspender o dar de baja cancela sus citas futuras.</p></div></div>
            <button class="btn-borde" type="button" data-abrir-modal="dlgEstado">Cambiar estado</button>
        </section>
        @endcan
    </aside>
</div>
@endif

@if ($pestana === 'tutores')
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Responsables</p><h2>Tutores y contactos</h2></div>
        @can('editar', $paciente)<div class="acciones">
            <button type="button" class="btn-borde btn-peq" data-abrir-modal="dlgTutorVincular">Vincular tutor registrado</button>
            <button type="button" class="btn-suave btn-peq" data-abrir-modal="dlgTutorNuevo"><svg class="ico"><use href="#i-mas"/></svg>Agregar tutor</button>
        </div>@endcan</div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Parentesco</th><th>Celular</th><th>Casa</th><th>Correo</th><th>Indicadores</th><th></th></tr></thead>
            <tbody>
            @forelse ($paciente->tutores as $t)
                <tr>
                    <td><strong>{{ $t->nombre_completo }}</strong>@if ($t->direccion)<br><span class="texto-suave texto-peq">{{ $t->direccion }}</span>@endif</td>
                    <td>{{ $t->pivot->parentesco }}</td><td>{{ $t->telefono_celular }}</td><td>{{ $t->telefono_casa ?? '—' }}</td><td>{{ $t->correo ?? '—' }}</td>
                    <td>@if ($t->pivot->es_principal)<span class="pildora">Principal</span>@endif @if ($t->pivot->es_contacto_emergencia)<span class="pildora">Emergencia</span>@endif</td>
                    <td class="acciones fin">@can('editar', $paciente)
                        <button type="button" class="btn-texto" data-abrir-modal="dlgTutor{{ $t->id }}">Editar</button>
                        <form method="POST" action="{{ route('tutores.destroy', [$paciente, $t]) }}" data-confirmar="¿Desvincular a {{ $t->nombre_completo }} de este expediente?">@csrf @method('DELETE')<button class="btn-texto" type="submit">Desvincular</button></form>
                    @endcan</td>
                </tr>
            @empty
                <tr><td colspan="7" class="vacio">Sin tutores registrados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@can('editar', $paciente)
    @foreach ($paciente->tutores->concat([null]) as $t)
        <dialog class="modal ancho" id="{{ $t ? 'dlgTutor'.$t->id : 'dlgTutorNuevo' }}">
            <form method="POST" action="{{ $t ? route('tutores.update', [$paciente, $t]) : route('tutores.store', $paciente) }}">
                @csrf @if ($t) @method('PUT') @endif
                <div class="modal-cabecera"><div><p class="etiqueta">Tutor</p><h2>{{ $t ? 'Editar tutor' : 'Agregar tutor' }}</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
                <div class="modal-cuerpo">
                    @php($compartido = $t ? $t->pacientes()->count() : 0)
                    @if ($compartido > 1)
                        <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>Este tutor está vinculado a {{ $compartido }} expedientes. Si cambias sus datos de contacto, el cambio se verá en todos.
                            <label class="casilla" style="margin-top:8px"><input type="checkbox" name="confirmar_compartido" value="1"><span>Confirmo que el cambio aplica para todos los expedientes</span></label></div></div>
                    @endif
                    <div class="campos">
                        @foreach (['nombre' => 'Nombre(s)', 'apellido_paterno' => 'Apellido paterno', 'apellido_materno' => 'Apellido materno', 'telefono_celular' => 'Teléfono celular', 'telefono_casa' => 'Teléfono de casa', 'correo' => 'Correo', 'direccion' => 'Dirección', 'contacto_adicional' => 'Contacto adicional'] as $c => $l)
                            <div class="campo"><label @class(['requerido' => in_array($c, ['nombre', 'apellido_paterno', 'telefono_celular'])])>{{ $l }}</label><input name="{{ $c }}" value="{{ $t?->{$c} }}" @required(in_array($c, ['nombre', 'apellido_paterno', 'telefono_celular']))></div>
                        @endforeach
                        <div class="campo"><label class="requerido">Parentesco</label><input name="parentesco" value="{{ $t?->pivot->parentesco }}" required list="parentescosT"></div>
                    </div>
                    <div class="acciones" style="margin-top:12px">
                        <label class="casilla"><input type="hidden" name="es_principal" value="0"><input type="checkbox" name="es_principal" value="1" @checked($t?->pivot->es_principal)><span>Tutor principal</span></label>
                        <label class="casilla"><input type="hidden" name="es_contacto_emergencia" value="0"><input type="checkbox" name="es_contacto_emergencia" value="1" @checked($t ? $t->pivot->es_contacto_emergencia : true)><span>Contacto de emergencia</span></label>
                    </div>
                </div>
                <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Guardar</button></div>
            </form>
        </dialog>
    @endforeach
    <dialog class="modal ancho" id="dlgTutorVincular">
        <form method="POST" action="{{ route('tutores.vincular', $paciente) }}">
            @csrf
            <div class="modal-cabecera"><div><p class="etiqueta">Tutor</p><h2>Vincular tutor registrado</h2><p>Para hermanos u otros pacientes con el mismo tutor: no se duplica su registro ni se cambian sus datos de contacto.</p></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
            <div class="modal-cuerpo">
                <div class="buscador-tutor" data-buscador-tutor>
                    <input type="hidden" name="tutor_id" data-tutor-id>
                    <div class="campo buscar"><label for="buscarTutorV" class="requerido">Busca por nombre o teléfono</label><input type="search" id="buscarTutorV" data-buscar-tutor data-url="{{ route('tutores.buscar') }}" autocomplete="off"></div>
                    <ul data-resultados-tutor></ul>
                    <div class="vinculo"><span class="pildora">Elegido</span><strong data-tutor-elegido></strong><button type="button" class="btn-texto" data-quitar-vinculo>Cambiar</button></div>
                </div>
                @include('parciales.error', ['campo' => 'tutor_id'])
                <div class="campos">
                    <div class="campo"><label for="parentescoV" class="requerido">Parentesco con {{ $paciente->nombre }}</label><input id="parentescoV" name="parentesco" required list="parentescosT" maxlength="40"></div>
                </div>
                <div class="acciones" style="margin-top:12px">
                    <label class="casilla"><input type="hidden" name="es_principal" value="0"><input type="checkbox" name="es_principal" value="1"><span>Tutor principal</span></label>
                    <label class="casilla"><input type="hidden" name="es_contacto_emergencia" value="0"><input type="checkbox" name="es_contacto_emergencia" value="1" checked><span>Contacto de emergencia</span></label>
                </div>
            </div>
            <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Vincular</button></div>
        </form>
    </dialog>
    <datalist id="parentescosT"><option>Madre</option><option>Padre</option><option>Abuela</option><option>Abuelo</option><option>Tutor legal</option></datalist>
@endcan
@endif

@if ($pestana === 'plan')
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Plan</p><h2>Plan de intervención</h2><p>Solo una versión está vigente. Las anteriores se conservan para consulta.</p></div></div>
    @include('parciales.error', ['campo' => 'plan'])
    @if ($planVigente)
        <div class="alerta alerta-info"><svg class="ico"><use href="#i-info"/></svg><div>
            <strong>Versión vigente: {{ $planVigente->version }}</strong> · cargada el {{ $planVigente->created_at->format('d/m/Y H:i') }} por {{ $planVigente->subidoPor?->nombre_corto ?? '—' }}.
            @if ($planVigente->nota)<br><span class="texto-peq">{{ $planVigente->nota }}</span>@endif
            <br><a class="btn-texto" href="{{ route('planes.ver', [$paciente, $planVigente]) }}" data-pdf-preview data-pdf-title="Plan de intervención · Versión {{ $planVigente->version }}">Ver PDF</a>
            <a class="btn-texto" href="{{ route('planes.ver', [$paciente, $planVigente, 'descargar' => 1]) }}">Descargar</a>
        </div></div>
    @else
        <p class="texto-suave">No hay un plan de intervención cargado.</p>
    @endif

    @if ($planes->count() > 1)
        <h3>Historial de versiones</h3>
        <ul class="lista-limpia lista-items">
            @foreach ($planes as $v)
                <li><div><strong>Versión {{ $v->version }}</strong> <span class="texto-suave texto-peq">· {{ $v->created_at->format('d/m/Y H:i') }} · {{ $v->subidoPor?->nombre_corto ?? '—' }}</span>
                    @if ($v->vigente)<span class="pildora">vigente</span>@else<span class="texto-suave texto-peq">Sustituida el {{ $v->reemplazado_en?->format('d/m/Y H:i') }}</span>@endif</div>
                    <a class="btn-texto" href="{{ route('planes.ver', [$paciente, $v]) }}" data-pdf-preview data-pdf-title="Plan de intervención · Versión {{ $v->version }}">Ver PDF</a></li>
            @endforeach
        </ul>
    @endif

    @if ($puedeSubirPlan)
        <form method="POST" action="{{ route('planes.store', $paciente) }}" enctype="multipart/form-data" class="formulario" style="margin-top:14px">
            @csrf
            <div class="campo"><label for="plan_pdf" class="requerido">{{ $planVigente ? 'Sustituir por una nueva versión' : 'Cargar el plan (PDF)' }}</label>
                <input type="file" id="plan_pdf" name="plan" accept="application/pdf" required>@include('parciales.error', ['campo' => 'plan'])
                <span class="ayuda">PDF de hasta {{ config('clinica.limites.plan_intervencion_kb') / 1024 }} MB. La versión anterior no se borra.</span></div>
            <div class="campo"><label for="plan_nota">Nota (opcional)</label><input id="plan_nota" name="nota" maxlength="300" placeholder="Qué cambió en esta versión">@include('parciales.error', ['campo' => 'nota'])</div>
            <button class="btn" type="submit">{{ $planVigente ? 'Guardar nueva versión' : 'Cargar plan' }}</button>
        </form>
    @else
        <p class="texto-suave texto-peq" style="margin-top:12px">Solo la coordinación y los especialistas asignados pueden cargar o sustituir el plan.</p>
    @endif
</section>
@endif

@if ($pestana === 'citas')
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Agenda</p><h2>Historial de citas</h2></div><span class="pildora">{{ $citas->count() }} citas</span></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Horario</th><th>Módulo</th><th>Responsable</th><th>Co-terapeuta</th><th>Asistencia</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($citas as $c)
                <tr>
                    <td>{{ $c->inicia_en->translatedFormat('D d/m/Y') }}@if ($c->citaOriginal)<br><small class="texto-suave">Reagendada desde {{ $c->citaOriginal->inicia_en->format('d/m/Y H:i') }}</small>@endif</td><td>{{ $c->inicia_en->format('H:i') }}–{{ $c->termina_en->format('H:i') }}</td>
                    <td>{{ $c->area->nombre }}</td>
                    <td>{{ $c->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_corto }}</td>
                    <td>{{ $c->participantes->firstWhere('papel', 'co_terapeuta')?->usuario->nombre_corto ?? '—' }}</td>
                    <td>{{ $c->asistencia ? ($c->asistencia->asistio ? 'Asistió' : 'No asistió') : '—' }}</td>
                    <td><x-estado :valor="$c->situacion()" :etiquetas="\App\Models\Cita::SITUACIONES" /></td>
                    <td><a class="btn-texto" href="{{ route('citas.show', $c) }}">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="vacio">Sin citas registradas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if ($pestana === 'cuestionario' && $clinico)
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Pre-diagnóstico</p><h2>Cuestionario psicopedagógico inicial</h2>
        <p>{{ $plantillaActiva ? 'Cuestionario vigente: '.$plantillaActiva->nombre.' (versión '.$plantillaActiva->version.')' : 'No hay un cuestionario vigente. Un coordinador puede activar uno en Ajustes.' }}</p></div>
        @can('registrarCuestionario', $paciente)@if ($plantillaActiva)<a href="{{ route('cuestionarios.create', $paciente) }}" class="btn btn-peq">Aplicar cuestionario</a>@endif @endcan</div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha de aplicación</th><th>Cuestionario</th><th>Informante</th><th>Registró</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($cuestionarios as $q)
                <tr><td>{{ $q->aplicado_en->format('d/m/Y') }}</td><td>{{ $q->plantilla->nombre }} v{{ $q->plantilla->version }}</td><td>{{ $q->informante ?? '—' }}</td><td>{{ $q->registrador->nombre_corto }}</td>
                    <td><x-estado :valor="$q->estado" /></td>
                    <td class="acciones fin"><a href="{{ route('cuestionarios.show', $q) }}" class="btn-texto">Ver</a>
                        @if ($q->estado === 'borrador')@can('registrarCuestionario', $paciente)<a href="{{ route('cuestionarios.edit', $q) }}" class="btn-texto">Continuar</a>@endcan @endif</td></tr>
            @empty
                <tr><td colspan="6" class="vacio">No se ha aplicado el cuestionario inicial.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if ($pestana === 'evaluaciones' && $clinico)
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Segunda etapa · estructura lista</p><h2>Evaluaciones psicopedagógicas</h2><p>Las pruebas se integran en el catálogo cuando la clínica las proporcione.</p></div>
        @can('aplicarEvaluacion', $paciente)<a href="{{ route('evaluaciones.create', $paciente) }}" class="btn btn-peq">Nueva evaluación</a>@endcan</div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Prueba</th><th>Aplicó</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($evaluaciones as $e)
                <tr><td>{{ $e->created_at->format('d/m/Y') }}</td><td>{{ $e->prueba->nombre }} v{{ $e->prueba->version }}</td><td>{{ $e->aplicador->nombre_corto }}</td><td><x-estado :valor="$e->estado" :etiquetas="\App\Models\Evaluacion::ESTADOS" /></td>
                    <td><a href="{{ route('evaluaciones.show', $e) }}" class="btn-texto">Abrir</a></td></tr>
            @empty
                <tr><td colspan="5" class="vacio">Sin evaluaciones registradas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Conclusiones</p><h2>Diagnósticos y canalización</h2></div>
        @can('aplicarEvaluacion', $paciente)<a href="{{ route('diagnosticos.create', $paciente) }}" class="btn-suave btn-peq">Registrar diagnóstico</a>@endcan</div>
    <ul class="linea-tiempo">
        @forelse ($diagnosticos as $d)
            <li><strong>{{ $d->fecha_diagnostico->format('d/m/Y') }}</strong> · {{ $d->especialista->nombre_completo }}
                <p style="margin:6px 0">{{ $d->conclusion_diagnostica }}</p>
                <div class="texto-suave texto-peq">Canalización: {{ $d->area_canalizacion ?? '—' }} · Evaluaciones: {{ $d->evaluaciones->map(fn ($e) => $e->prueba->nombre)->implode(', ') ?: '—' }}</div>
                @if ($d->observaciones)<div class="texto-suave texto-peq">Observaciones: {{ $d->observaciones }}</div>@endif</li>
        @empty
            <li class="texto-suave">Sin diagnósticos registrados.</li>
        @endforelse
    </ul>
</section>
@endif

@can('cambiarEstado', $paciente)
<dialog class="modal" id="dlgEstado">
    <form method="POST" action="{{ route('pacientes.estado', $paciente) }}">
        @csrf
        <div class="modal-cabecera"><div><p class="etiqueta">Operación crítica</p><h2>Estado del expediente</h2></div><button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">&times;</button></div>
        <div class="modal-cuerpo formulario">
            <div class="campo"><label for="estado_exp" class="requerido">Nuevo estado</label><select id="estado_exp" name="estado" required>@foreach (\App\Models\Paciente::ESTADOS as $k => $t)<option value="{{ $k }}" @selected($k !== $paciente->estado_expediente && $k === 'suspendido')>{{ $t }}</option>@endforeach</select></div>
            <div class="campo"><label for="motivo_exp" class="requerido">Motivo</label><textarea id="motivo_exp" name="motivo" required minlength="5"></textarea></div>
            @include('parciales.autorizacion', ['prefijo' => 'estado'])
        </div>
        <div class="modal-pie"><button type="button" class="btn-borde" data-cerrar-modal>Cancelar</button><button class="btn" type="submit">Aplicar</button></div>
    </form>
</dialog>
@endcan
@endsection
@push('scripts')<script src="{{ asset('js/pacientes.js') }}?v={{ config('app.version_recursos') }}"></script>@endpush
