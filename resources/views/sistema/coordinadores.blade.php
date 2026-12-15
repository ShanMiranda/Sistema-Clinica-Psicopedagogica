@extends('layouts.sistema', ['tituloPagina' => 'Coordinadores'])
@section('titulo', 'Coordinadores')
@section('descripcion', 'Solo la cuenta Root crea coordinadores o asigna y retira ese rol. Los coordinadores gestionan al resto del personal desde la clínica.')
@section('contenido')
@if ($temporal)
    <section class="panel">
        <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div>Contraseña temporal de <strong>{{ $temporal['correo'] }}</strong> (se muestra una sola vez; entrégala por un medio seguro):
            <div class="secreto-temporal" style="margin-top:6px">{{ $temporal['contrasena'] }}</div></div></div>
    </section>
@endif
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Coordinación</p><h2>Coordinadores registrados</h2></div></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Coordinador</th><th>Estado</th><th>Último acceso</th><th>Contraseña de seguridad</th><th>2FA</th><th>Acciones</th></tr></thead>
            <tbody>
            @foreach ($coordinadores as $c)
                <tr>
                    <td><strong>{{ $c->nombre_completo }}</strong><br><span class="texto-suave texto-peq">{{ $c->correo }} · {{ $c->roles->sortBy('prioridad')->pluck('nombre')->implode(', ') }}</span></td>
                    <td><x-estado :valor="$c->estado" :etiquetas="\App\Models\Usuario::ESTADOS" /></td>
                    <td class="texto-peq">{{ $c->ultimo_acceso_en?->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                    <td class="texto-peq">{{ $c->contrasena_seguridad ? 'Definida' : 'Pendiente' }}</td>
                    <td class="texto-peq">{{ $c->tieneDosFactores() ? 'Activo' : 'No' }}</td>
                    <td class="acciones">
                        <form method="POST" action="{{ route('sistema.coordinadores.acceso', $c) }}" data-confirmar="Se generará una contraseña temporal para {{ $c->correo }} y se cerrarán sus sesiones.">@csrf<button class="btn-texto" type="submit">Restablecer acceso</button></form>
                        <form method="POST" action="{{ route('sistema.coordinadores.seguridad', $c) }}" data-confirmar="{{ $c->correo }} deberá definir una contraseña de seguridad nueva al entrar.">@csrf<button class="btn-texto" type="submit">Restablecer seguridad</button></form>
                        @if ($c->tieneDosFactores())
                        <details class="desplegable-en-linea"><summary class="btn-texto">Quitar 2FA</summary>
                            <form method="POST" action="{{ route('sistema.coordinadores.dos_factores', $c) }}" class="formulario" style="margin-top:8px">@csrf
                                <div class="campo"><label class="requerido">Justificación</label><textarea name="justificacion" required minlength="10" style="min-height:50px"></textarea></div>
                                <button class="btn-peq btn" type="submit">Desactivar segundo factor</button></form></details>
                        @endif
                        <details class="desplegable-en-linea"><summary class="btn-texto">Retirar rol</summary>
                            <form method="POST" action="{{ route('sistema.coordinadores.retirar', $c) }}" class="formulario" style="margin-top:8px">@csrf
                                <div class="campo"><label class="requerido">Justificación</label><textarea name="justificacion" required minlength="10" style="min-height:50px"></textarea></div>
                                <button class="btn-peligro btn-peq" type="submit">Retirar rol de Coordinador</button></form></details>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="texto-suave texto-peq">Para suspender o reactivar la cuenta de un coordinador usa «Cuentas». Nunca se puede dejar a la clínica sin un coordinador activo.</p>
</section>
<div class="rejilla rejilla-2">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Alta</p><h2>Nuevo coordinador</h2><p>Recibirá una contraseña temporal; al entrar deberá cambiarla y definir su contraseña de seguridad.</p></div></div>
        <form method="POST" action="{{ route('sistema.coordinadores.store') }}" class="formulario">
            @csrf
            <div class="campos">
                <div class="campo"><label for="c_nombre" class="requerido">Nombre(s)</label><input id="c_nombre" name="nombre" value="{{ old('nombre') }}" required maxlength="80"></div>
                <div class="campo"><label for="c_ap" class="requerido">Apellido paterno</label><input id="c_ap" name="apellido_paterno" value="{{ old('apellido_paterno') }}" required maxlength="80"></div>
                <div class="campo"><label for="c_am">Apellido materno</label><input id="c_am" name="apellido_materno" value="{{ old('apellido_materno') }}" maxlength="80"></div>
                <div class="campo"><label for="c_correo" class="requerido">Correo</label><input type="email" id="c_correo" name="correo" value="{{ old('correo') }}" required maxlength="160">@include('parciales.error', ['campo' => 'correo'])</div>
            </div>
            <button class="btn" type="submit">Crear coordinador</button>
        </form>
    </section>
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Asignación</p><h2>Asignar el rol a una cuenta existente</h2></div></div>
        <form method="POST" action="{{ route('sistema.coordinadores.elevar') }}" class="formulario">
            @csrf
            <div class="campo"><label for="e_usuario" class="requerido">Cuenta activa</label>
                <select id="e_usuario" name="usuario_id" required><option value="">Elige…</option>@foreach ($candidatos as $u)<option value="{{ $u->id }}">{{ $u->nombre_completo }} · {{ $u->roles->pluck('nombre')->implode(', ') }}</option>@endforeach</select></div>
            <div class="campo"><label for="e_just" class="requerido">Justificación</label><textarea id="e_just" name="justificacion" required minlength="10" style="min-height:60px">{{ old('justificacion') }}</textarea></div>
            <button class="btn" type="submit">Asignar rol de Coordinador</button>
        </form>
        <hr style="margin:18px 0;border:0;border-top:1px solid var(--borde)">
        <div class="panel-cabecera"><div><p class="etiqueta">Aviso</p><h3>Notificar a los coordinadores</h3></div></div>
        <form method="POST" action="{{ route('sistema.coordinadores.aviso') }}" class="formulario">
            @csrf
            <div class="campo"><label for="a_titulo" class="requerido">Título</label><input id="a_titulo" name="titulo" required maxlength="120" placeholder="Ej. Mantenimiento programado"></div>
            <div class="campo"><label for="a_msj" class="requerido">Mensaje</label><textarea id="a_msj" name="mensaje" required maxlength="1000" style="min-height:60px"></textarea></div>
            <button class="btn-suave" type="submit">Enviar aviso</button>
        </form>
    </section>
</div>
@endsection