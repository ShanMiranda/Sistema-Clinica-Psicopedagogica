@extends('layouts.app', ['tituloPagina' => 'Revisión de solicitud'])
@php($u = $solicitud->usuario)
@php($p = $u->perfil)
@section('encabezado')
    <x-encabezado :titulo="$u->nombre_completo" etiqueta="Solicitud de registro · {{ $solicitud->rolSolicitado->nombre }}" :descripcion="'Enviada el '.$solicitud->enviada_en->format('d/m/Y H:i')">
        <a href="{{ route('solicitudes.index') }}" class="btn-borde" data-regresar>‹ Solicitudes</a>
    </x-encabezado>
@endsection
@section('contenido')
@if ($solicitud->estado !== 'pendiente')
    <div class="alerta {{ $solicitud->estado === 'aprobada' ? 'alerta-exito' : 'alerta-error' }}"><svg class="ico"><use href="#i-info"/></svg>
        <div>Solicitud <strong>{{ $solicitud->estado }}</strong> por {{ $solicitud->revisor?->nombre_completo }} el {{ $solicitud->revisada_en?->format('d/m/Y H:i') }}.
            @if ($solicitud->motivo_rechazo)<br>Motivo: {{ $solicitud->motivo_rechazo }}@endif
            @if ($solicitud->notas_revision)<br>Notas: {{ $solicitud->notas_revision }}@endif</div></div>
@endif
@if ($faltantes->isNotEmpty())
    <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>Documentos faltantes: {{ $faltantes->map(fn ($t) => config('clinica.documentos_requeridos')[$t])->implode(', ') }}.</div></div>
@endif
<div class="rejilla rejilla-principal">
    <div>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Datos capturados</p><h2>Información del solicitante</h2></div></div>
            <dl class="datos">
                <dt>Correo</dt><dd>{{ $u->correo }}</dd>
                <dt>CURP</dt><dd>{{ $p?->curp ?? '—' }}</dd>
                <dt>Nacimiento · Sexo</dt><dd>{{ $p?->fecha_nacimiento?->format('d/m/Y') ?? '—' }} · {{ ucfirst($p?->sexo ?? '—') }}</dd>
                <dt>Teléfono</dt><dd>{{ $p?->telefono ?? '—' }}</dd>
                <dt>Dirección</dt><dd>{{ $p?->direccion ?? '—' }}</dd>
                <dt>Licenciatura</dt><dd>{{ $p?->licenciatura ?? '—' }}</dd>
                <dt>Matrícula · Semestre</dt><dd>{{ $p?->matricula ?? '—' }} · {{ $p?->semestre ?? '—' }}</dd>
                <dt>Tipo de perfil · Modalidad</dt><dd>{{ \App\Models\PerfilPersonal::TIPOS[$p?->tipo_perfil] ?? '—' }} · {{ \App\Models\PerfilPersonal::MODALIDADES[$p?->modalidad] ?? '—' }}</dd>
                <dt>Áreas de interés</dt><dd>{{ $p?->areas->pluck('nombre')->implode(', ') ?: '—' }}</dd>
                <dt>Antecedentes</dt><dd style="font-weight:400">{{ $p?->antecedentes ?? '—' }}</dd>
                <dt>Contacto de emergencia</dt><dd>@forelse ($p?->contactosEmergencia ?? [] as $c){{ $c->nombre_completo }} ({{ $c->parentesco }}) · {{ $c->telefono }}<br>@empty — @endforelse</dd>
                <dt>Cursos</dt><dd>@forelse ($p?->cursos ?? [] as $c){{ $c->nombre }} · {{ $c->institucion }}<br>@empty — @endforelse</dd>
            </dl>
        </section>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Confidencial</p><h2>Documentación</h2><p>Revisa cada PDF antes de resolver. Las consultas quedan registradas.</p></div></div>
            <ul class="lista-limpia lista-items">
                @forelse ($solicitud->documentos as $d)
                    <li><span><svg class="ico"><use href="#i-documento"/></svg> <strong>{{ $d->tipo_legible }}</strong> <span class="texto-suave texto-peq">· {{ $d->nombre_original }}</span></span>
                        <a href="{{ route('documentos.show', $d->id) }}" data-pdf-preview data-pdf-title="{{ $d->tipo_legible }}" class="btn-suave btn-peq">Abrir PDF</a></li>
                @empty
                    <li class="texto-suave">Esta solicitud no tiene documentos adjuntos.</li>
                @endforelse
            </ul>
        </section>
    </div>
    @if ($solicitud->estado === 'pendiente')
    <aside>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Resolución</p><h3>Aprobar y activar</h3></div></div>
            <form method="POST" action="{{ route('solicitudes.aprobar', $solicitud) }}" class="formulario" data-confirmar="Se activará la cuenta de {{ $u->nombre_completo }} con los roles elegidos.">
                @csrf
                <span class="rotulo-campo">Roles de la cuenta</span>
                @foreach ($roles as $r)
                    <label class="casilla"><input type="checkbox" name="roles[]" value="{{ $r->id }}" @checked(old('roles') ? in_array($r->id, old('roles')) : $r->id === $solicitud->rol_solicitado_id)><span>{{ $r->nombre }}</span></label>
                @endforeach
                @include('parciales.error', ['campo' => 'roles'])
                <div class="campo"><label for="cs-aprobar">Tu contraseña de seguridad</label><input type="password" id="cs-aprobar" name="contrasena_seguridad" autocomplete="off"><span class="ayuda">Solo se pide si asignas o retiras el rol de Coordinador.</span>@include('parciales.error', ['campo' => 'contrasena_seguridad'])</div>
                <div class="campo"><label for="notas">Notas (opcional)</label><textarea id="notas" name="notas" style="min-height:70px"></textarea></div>
                <button class="btn" type="submit"><svg class="ico"><use href="#i-check"/></svg>Aprobar solicitud</button>
            </form>
        </section>
        <section class="panel">
            <div class="panel-cabecera"><div><p class="etiqueta">Resolución</p><h3>Rechazar</h3></div></div>
            <form method="POST" action="{{ route('solicitudes.rechazar', $solicitud) }}" class="formulario" data-confirmar="La solicitud quedará rechazada y el solicitante verá el motivo.">
                @csrf
                <div class="campo"><label for="motivo" class="requerido">Motivo del rechazo</label><textarea id="motivo" name="motivo" required minlength="10">{{ old('motivo') }}</textarea>@include('parciales.error', ['campo' => 'motivo'])</div>
                <button class="btn-peligro" type="submit">Rechazar solicitud</button>
            </form>
        </section>
    </aside>
    @endif
</div>
@endsection
