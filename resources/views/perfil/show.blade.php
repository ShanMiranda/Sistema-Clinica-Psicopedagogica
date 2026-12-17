@extends('layouts.app', ['tituloPagina' => 'Mi perfil'])
@section('encabezado')
    <x-encabezado titulo="Mi perfil" :descripcion="$citas ? 'Consulta tus datos personales, tu expediente y el seguimiento de tus citas.' : 'Consulta tus datos personales y tu expediente.'">
        <div class="seccion-form" style="padding:10px 14px;border-style:solid">
            <p class="texto-peq" style="margin:0 0 6px;font-weight:700;color:var(--texto-suave)">Personaliza el color</p>
            <div class="paleta" data-paleta>
                @foreach (config('clinica.paletas') as $clave => $colores)
                    <button type="button" style="--muestra: {{ $colores[0] }}" data-color="{{ $clave }}" data-colores='@json($colores)' aria-pressed="{{ ($yo->color_tema ?? 'morado') === $clave ? 'true' : 'false' }}" aria-label="Color {{ $clave }}" title="{{ ucfirst($clave) }}"></button>
                @endforeach
            </div>
        </div>
    </x-encabezado>
@endsection
@section('contenido')
<div class="rejilla rejilla-lateral">
    {{-- Columna izquierda: identidad, fotografía y contacto --}}
    <div>
        <section class="panel" style="text-align:center">
            <div class="avatar grande" style="margin:6px auto 14px">
                @if ($yo->perfil?->foto_ruta)<img src="{{ route('perfil.foto', $yo) }}" alt="Tu fotografía de perfil">@else{{ $yo->iniciales }}@endif
            </div>
            <h3>{{ $yo->nombre_completo }}</h3>
            <p class="texto-suave texto-peq">{{ $yo->perfil?->matricula ? 'Matrícula '.$yo->perfil->matricula : $yo->correo }}</p>
            <div class="acciones" style="justify-content:center">
                @foreach ($yo->roles->sortBy('prioridad') as $r)<span class="pildora">{{ $r->nombre }}</span>@endforeach
            </div>
        </section>

        @if ($yo->perfil)
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Fotografía</p><h3>Foto de perfil</h3></div></div>
            <form method="POST" action="{{ route('perfil.foto.guardar') }}" enctype="multipart/form-data" class="formulario">
                @csrf
                <div class="campo"><label for="foto">Nueva fotografía</label><input type="file" id="foto" name="foto" accept="image/jpeg,image/png" required data-vista-previa="fotoPrevia">@include('parciales.error', ['campo' => 'foto'])</div>
                <div id="fotoPrevia" class="vista-previa-foto"></div>
                <div class="acciones">
                    <button class="btn-suave" type="submit">{{ $yo->perfil->foto_ruta ? 'Cambiar fotografía' : 'Subir fotografía' }}</button>
                </div>
            </form>
            @if ($yo->perfil->foto_ruta)
                <form method="POST" action="{{ route('perfil.foto.eliminar') }}" data-confirmar="Se quitará tu fotografía de perfil." style="margin-top:8px">
                    @csrf @method('DELETE')
                    <button class="btn-texto" type="submit">Quitar fotografía</button>
                </form>
            @endif
        </section>
        @endif

        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Contacto</p><h3>Teléfono y dirección</h3><p>Puedes cambiarlos en cualquier momento, sin autorización.</p></div></div>
            <form method="POST" action="{{ route('perfil.update') }}" class="formulario">
                @csrf @method('PUT')
                <div class="campo"><label for="telefono">Teléfono</label><input id="telefono" name="telefono" value="{{ old('telefono', $yo->perfil?->telefono) }}" placeholder="Teléfono con lada">@include('parciales.error', ['campo' => 'telefono'])</div>
                <div class="campo"><label for="direccion">Dirección</label><textarea id="direccion" name="direccion" placeholder="Calle, número y colonia" style="min-height:70px">{{ old('direccion', $yo->perfil?->direccion) }}</textarea>@include('parciales.error', ['campo' => 'direccion'])</div>
                <button class="btn-suave" type="submit">Actualizar contacto</button>
            </form>
        </section>

    </div>

    {{-- Columna derecha: datos registrados, expediente y apartados complementarios. --}}
    <div>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Información personal</p><h2>Datos registrados</h2><p>Los datos personales y profesionales se corrigen con autorización de la coordinación.</p></div></div>
            @php($p = $yo->perfil)
            <dl class="datos">
                <dt>Nombre completo</dt><dd>{{ $yo->nombre_completo }}</dd>
                <dt>Correo electrónico</dt><dd>{{ $yo->correo }}</dd>
                <dt>Teléfono</dt><dd>{{ $p?->telefono ?? 'No registrado' }}</dd>
                <dt>Fecha de nacimiento</dt><dd>{{ $p?->fecha_nacimiento?->format('d/m/Y') ?? 'No registrada' }} @if($p?->edad) ({{ $p->edad }} años) @endif</dd>
                <dt>Sexo</dt><dd>{{ $p?->sexo ? ucfirst($p->sexo) : 'No registrado' }}</dd>
                <dt>CURP</dt><dd>{{ $p?->curp ?? 'No registrada' }}</dd>
                <dt>Licenciatura</dt><dd>{{ $p?->licenciatura ?? 'No registrada' }}</dd>
                <dt>Tipo de perfil · Modalidad</dt><dd>{{ \App\Models\PerfilPersonal::TIPOS[$p?->tipo_perfil] ?? '—' }} · {{ \App\Models\PerfilPersonal::MODALIDADES[$p?->modalidad] ?? '—' }}</dd>
                <dt>Áreas de interés</dt><dd>{{ $p?->areas->pluck('nombre')->implode(', ') ?: '—' }}</dd>
            </dl>
            @if ($p)
                @if ($yo->tienePermiso('personal.gestionar'))
                    <p class="texto-suave texto-peq" style="margin-top:12px">Como coordinador, corrige tus datos críticos desde <a href="{{ route('personal.show', $yo) }}">tu expediente en Personal</a>.</p>
                @else
                    @php($pendiente = $solicitudDatosPendiente ?? null)
                    @if ($pendiente)
                        <div class="alerta alerta-info" style="margin-top:12px"><svg class="ico"><use href="#i-info"/></svg><div>Tienes una solicitud de corrección pendiente desde el {{ $pendiente->created_at->format('d/m/Y H:i') }}. <a href="{{ route('autorizaciones.show', $pendiente) }}">Ver solicitud</a></div></div>
                    @else
                    <details class="desplegable-en-linea" @if ($errors->hasAny(['campos.nombre', 'campos.apellido_paterno', 'campos.correo', 'campos.sexo', 'campos.licenciatura', 'campos.modalidad', 'campos.tipo_perfil', 'campos.areas', 'correo', 'curp', 'fecha_nacimiento', 'autorizacion.justificacion', 'autorizacion.contrasena', 'autorizacion.modo'])) open @endif style="margin-top:12px">
                        <summary class="btn-suave btn-peq">Solicitar corrección de mis datos</summary>
                        <form method="POST" action="{{ route('perfil.datos.solicitar') }}" class="formulario" style="margin-top:12px">
                            @csrf
                            <h3>Datos personales</h3>
                            <div class="campos">
                                <div class="campo"><label for="pc_nombre" class="requerido">Nombre(s)</label><input id="pc_nombre" name="campos[nombre]" value="{{ old('campos.nombre', $p->nombre) }}" placeholder="Nombre(s)" required maxlength="80">@include('parciales.error', ['campo' => 'campos.nombre'])</div>
                                <div class="campo"><label for="pc_ap" class="requerido">Apellido paterno</label><input id="pc_ap" name="campos[apellido_paterno]" value="{{ old('campos.apellido_paterno', $p->apellido_paterno) }}" placeholder="Apellido paterno" required maxlength="80">@include('parciales.error', ['campo' => 'campos.apellido_paterno'])</div>
                                <div class="campo"><label for="pc_am">Apellido materno</label><input id="pc_am" name="campos[apellido_materno]" value="{{ old('campos.apellido_materno', $p->apellido_materno) }}" placeholder="Apellido materno" maxlength="80"></div>
                                <div class="campo"><label for="pc_correo" class="requerido">Correo de acceso</label><input type="email" id="pc_correo" name="campos[correo]" value="{{ old('campos.correo', $yo->correo) }}" placeholder="correo@ejemplo.com" required maxlength="160">@include('parciales.error', ['campo' => 'campos.correo'])@include('parciales.error', ['campo' => 'correo'])</div>
                                <div class="campo"><label for="pc_curp">CURP</label><input id="pc_curp" name="campos[curp]" value="{{ old('campos.curp', $p->curp) }}" placeholder="CURP (opcional)" maxlength="24">@include('parciales.error', ['campo' => 'curp'])</div>
                                <div class="campo"><label for="pc_fn">Fecha de nacimiento</label><input type="date" id="pc_fn" name="campos[fecha_nacimiento]" value="{{ old('campos.fecha_nacimiento', $p->fecha_nacimiento?->format('Y-m-d')) }}">@include('parciales.error', ['campo' => 'fecha_nacimiento'])</div>
                                <div class="campo"><label for="pc_sexo">Sexo</label><select id="pc_sexo" name="campos[sexo]"><option value="">—</option>@foreach (['femenino' => 'Femenino', 'masculino' => 'Masculino', 'otro' => 'Otro'] as $k => $t)<option value="{{ $k }}" @selected(old('campos.sexo', $p->sexo) === $k)>{{ $t }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'campos.sexo'])</div>
                            </div>
                            <h3>Datos profesionales</h3>
                            <div class="campos">
                                <div class="campo"><label for="pc_lic">Licenciatura</label><input id="pc_lic" name="campos[licenciatura]" value="{{ old('campos.licenciatura', $p->licenciatura) }}" placeholder="Nombre de la licenciatura" maxlength="120">@include('parciales.error', ['campo' => 'campos.licenciatura'])</div>
                                <div class="campo"><label for="pc_tipo">Tipo de perfil</label><select id="pc_tipo" name="campos[tipo_perfil]"><option value="">—</option>@foreach (\App\Models\PerfilPersonal::TIPOS as $k => $t)<option value="{{ $k }}" @selected(old('campos.tipo_perfil', $p->tipo_perfil) === $k)>{{ $t }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'campos.tipo_perfil'])</div>
                                <div class="campo"><label for="pc_mod">Modalidad</label><select id="pc_mod" name="campos[modalidad]"><option value="">—</option>@foreach (\App\Models\PerfilPersonal::MODALIDADES as $k => $t)<option value="{{ $k }}" @selected(old('campos.modalidad', $p->modalidad) === $k)>{{ $t }}</option>@endforeach</select>@include('parciales.error', ['campo' => 'campos.modalidad'])</div>
                            </div>
                            <span class="rotulo-campo">Áreas de interés</span>
                            <div class="opciones-pildora">
                                @foreach ($areas as $a)
                                    <label><input type="checkbox" name="campos[areas][]" value="{{ $a->id }}" @checked(in_array($a->id, old('campos.areas', $p->areas->pluck('id')->all())))><span>{{ $a->nombre }}</span></label>
                                @endforeach
                            </div>
                            @include('parciales.error', ['campo' => 'campos.areas'])
                            @include('parciales.autorizacion', ['prefijo' => 'pc', 'explicacion' => 'Indica qué dato está mal y por qué. La coordinación revisará la solicitud; al aprobarla, el cambio se aplica y quedas notificado.'])
                            <button class="btn" type="submit">Enviar solicitud</button>
                        </form>
                    </details>
                    @endif
                @endif
            @endif
        </section>

        @if ($yo->perfil)
        <section class="panel" id="expediente">
            <div class="panel-cabecera"><div><p class="etiqueta">Expediente</p><h2>Mis documentos</h2><p>Envía en PDF (máximo 5 MB) los documentos que te falten o hayan sido rechazados. Cada apartado requiere un archivo distinto; los documentos aprobados ya no se pueden volver a cargar.</p></div></div>
            @include('parciales.expediente-documental', ['perfil' => $yo->perfil])
            @php($expedienteActual = $yo->perfil->expedienteDocumental())
            <form method="POST" action="{{ route('perfil.documentos.store') }}" enctype="multipart/form-data" class="barra-busqueda" style="margin-top:14px">
                @csrf
                <select name="tipo" required aria-label="Tipo de documento">
                    <option value="" disabled @selected(! old('tipo'))>Selecciona un apartado</option>
                    @foreach (config('clinica.documentos_requeridos') as $k => $t)
                        @php($bloqueado = $k !== 'constancia_curso' && ($expedienteActual[$k]['estado'] ?? null) === 'aprobado')
                        <option value="{{ $k }}" @disabled($bloqueado) @selected(old('tipo') === $k && ! $bloqueado)>{{ $t }}{{ $bloqueado ? ' · Aprobado' : '' }}</option>
                    @endforeach
                </select>
                <input type="file" name="archivo" accept="application/pdf" required aria-label="Archivo PDF" style="flex:1">
                <button class="btn-suave" type="submit">Enviar para revisión</button>
            </form>
            @include('parciales.error', ['campo' => 'archivo'])
        </section>
        @endif

        <div class="rejilla rejilla-2">
            @include('parciales.contactos-emergencia', ['usuario' => $yo])

            <section class="panel">
                <div class="panel-cabecera"><div><p class="etiqueta">Seguridad</p><h2>Contraseñas</h2></div></div>
                <div class="acciones">
                    <a href="{{ route('cuenta.contrasena') }}" class="btn-suave">Cambiar contraseña de acceso</a>
                    @if ($yo->esCoordinador())
                        <a href="{{ route('cuenta.seguridad') }}" class="btn-suave">Cambiar contraseña de seguridad</a>
                        <a href="{{ route('perfil.dos_factores') }}" class="btn-suave">Verificación en dos pasos: {{ $yo->tieneDosFactores() ? 'activa' : 'inactiva' }}</a>
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>

@if ($citas)
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Seguimiento</p><h2>Historial de citas</h2></div><span class="pildora">Citas realizadas</span></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Paciente</th><th>Fecha de la cita</th><th>Hora de inicio</th><th>Hora de culminación</th><th>Mi papel</th><th>Estado</th></tr></thead>
            <tbody>
            @forelse ($citas as $c)
                <tr><td>{{ $c->paciente->nombre_completo }}</td><td>{{ $c->inicia_en->format('d/m/Y') }}</td><td>{{ $c->inicia_en->format('H:i') }}</td><td>{{ $c->termina_en->format('H:i') }}</td>
                    <td>{{ $c->idResponsable() === $yo->id ? 'Responsable' : 'Co-terapeuta' }}</td><td><x-estado :valor="$c->situacion()" :etiquetas="\App\Models\Cita::SITUACIONES" /></td></tr>
            @empty
                <tr><td colspan="6" class="vacio">No hay citas registradas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $citas->links() }}
</section>
@endif
@endsection
