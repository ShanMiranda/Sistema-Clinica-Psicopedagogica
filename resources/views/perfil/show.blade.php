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
    <aside class="panel" style="text-align:center">
        <div class="avatar grande" style="margin:6px auto 14px">
            @if ($yo->perfil?->foto_ruta)<img src="{{ route('perfil.foto', $yo) }}" alt="">@else{{ $yo->iniciales }}@endif
        </div>
        <h3>{{ $yo->nombre_completo }}</h3>
        <p class="texto-suave texto-peq">{{ $yo->perfil?->matricula ? 'Matrícula '.$yo->perfil->matricula : $yo->correo }}</p>
        <div class="acciones" style="justify-content:center">
            @foreach ($yo->roles->sortBy('prioridad') as $r)<span class="pildora">{{ $r->nombre }}</span>@endforeach
        </div>
        <hr>
        <form method="POST" action="{{ route('perfil.update') }}" class="formulario" style="text-align:left">
            @csrf @method('PUT')
            <div class="campo"><label for="telefono">Teléfono</label><input id="telefono" name="telefono" value="{{ old('telefono', $yo->perfil?->telefono) }}"></div>
            <div class="campo"><label for="direccion">Dirección</label><textarea id="direccion" name="direccion" style="min-height:70px">{{ old('direccion', $yo->perfil?->direccion) }}</textarea></div>
            <button class="btn-suave" type="submit">Actualizar contacto</button>
        </form>
    </aside>

    <div>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Información personal</p><h2>Datos registrados</h2><p>Nombre, correo, CURP y fecha de nacimiento se corrigen con autorización de la coordinación.</p></div></div>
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
                    <details class="desplegable-en-linea" @if ($errors->hasAny(['campos.nombre', 'campos.apellido_paterno', 'campos.correo', 'correo', 'curp', 'fecha_nacimiento', 'autorizacion.justificacion', 'autorizacion.contrasena', 'autorizacion.modo'])) open @endif style="margin-top:12px">
                        <summary class="btn-suave btn-peq">Solicitar corrección de mis datos</summary>
                        <form method="POST" action="{{ route('perfil.datos.solicitar') }}" class="formulario" style="margin-top:12px">
                            @csrf
                            <div class="campos">
                                <div class="campo"><label for="pc_nombre" class="requerido">Nombre(s)</label><input id="pc_nombre" name="campos[nombre]" value="{{ old('campos.nombre', $p->nombre) }}" required maxlength="80">@include('parciales.error', ['campo' => 'campos.nombre'])</div>
                                <div class="campo"><label for="pc_ap" class="requerido">Apellido paterno</label><input id="pc_ap" name="campos[apellido_paterno]" value="{{ old('campos.apellido_paterno', $p->apellido_paterno) }}" required maxlength="80">@include('parciales.error', ['campo' => 'campos.apellido_paterno'])</div>
                                <div class="campo"><label for="pc_am">Apellido materno</label><input id="pc_am" name="campos[apellido_materno]" value="{{ old('campos.apellido_materno', $p->apellido_materno) }}" maxlength="80"></div>
                                <div class="campo"><label for="pc_correo" class="requerido">Correo de acceso</label><input type="email" id="pc_correo" name="campos[correo]" value="{{ old('campos.correo', $yo->correo) }}" required maxlength="160">@include('parciales.error', ['campo' => 'campos.correo'])@include('parciales.error', ['campo' => 'correo'])</div>
                                <div class="campo"><label for="pc_curp">CURP</label><input id="pc_curp" name="campos[curp]" value="{{ old('campos.curp', $p->curp) }}" maxlength="24">@include('parciales.error', ['campo' => 'curp'])</div>
                                <div class="campo"><label for="pc_fn">Fecha de nacimiento</label><input type="date" id="pc_fn" name="campos[fecha_nacimiento]" value="{{ old('campos.fecha_nacimiento', $p->fecha_nacimiento?->format('Y-m-d')) }}">@include('parciales.error', ['campo' => 'fecha_nacimiento'])</div>
                            </div>
                            @include('parciales.autorizacion', ['prefijo' => 'pc', 'explicacion' => 'Indica qué dato está mal y por qué. La coordinación revisará la solicitud; al aprobarla, el cambio se aplica y quedas notificado.'])
                            <button class="btn" type="submit">Enviar solicitud</button>
                        </form>
                    </details>
                    @endif
                @endif
            @endif
        </section>

        @include('parciales.contactos-emergencia', ['usuario' => $yo])

        @if ($yo->perfil)
        <section class="panel" id="expediente">
            <div class="panel-cabecera"><div><p class="etiqueta">Expediente</p><h2>Mis documentos</h2><p>Envía en PDF (máximo 5 MB) los documentos que te falten o necesites actualizar. La coordinación los revisará; solo ella puede abrir los archivos.</p></div></div>
            @include('parciales.expediente-documental', ['perfil' => $yo->perfil])
            <form method="POST" action="{{ route('perfil.documentos.store') }}" enctype="multipart/form-data" class="barra-busqueda" style="margin-top:14px">
                @csrf
                <select name="tipo" required aria-label="Tipo de documento">@foreach (config('clinica.documentos_requeridos') as $k => $t)<option value="{{ $k }}" @selected(old('tipo') === $k)>{{ $t }}</option>@endforeach</select>
                <input type="file" name="archivo" accept="application/pdf" required aria-label="Archivo PDF" style="flex:1">
                <button class="btn-suave" type="submit">Enviar para revisión</button>
            </form>
            @include('parciales.error', ['campo' => 'archivo'])
        </section>
        @endif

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