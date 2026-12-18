@extends('layouts.app', ['tituloPagina' => 'Segundo factor'])
@section('encabezado')
    <x-encabezado titulo="Verificación en dos pasos" etiqueta="Mi perfil · Seguridad" descripcion="Opcional para coordinadores: además de tu contraseña, al iniciar sesión se pedirá un código de 6 dígitos de una aplicación autenticadora.">
        <a href="{{ route('perfil.show') }}" class="btn-borde">‹ Mi perfil</a>
    </x-encabezado>
@endsection
@section('contenido')
@if ($codigosNuevos)
    <section class="panel">
        <div class="alerta alerta-aviso"><svg class="ico"><use href="#i-alerta"/></svg><div><strong>Códigos de recuperación.</strong> Guárdalos en un lugar seguro (no en el mismo teléfono). Cada uno sirve una sola vez si pierdes el teléfono; no se volverán a mostrar.</div></div>
        <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;font-family:ui-monospace,monospace;font-size:1rem">@foreach ($codigosNuevos as $c)<span>{{ $c }}</span>@endforeach</div>
    </section>
@endif
@if (! $yo->tieneDosFactores())
<div class="rejilla rejilla-2">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Paso 1</p><h2>Agrega la cuenta en tu aplicación</h2></div></div>
        <ol>
            <li>Instala una aplicación autenticadora (Google Authenticator, Microsoft Authenticator, Aegis, 2FAS…).</li>
            <li>Elige «Agregar cuenta» → «Ingresar clave de configuración» (o «manualmente»).</li>
            <li>Escribe como nombre <strong>Sistema de Gestión Psicopedagógica</strong> y esta clave, de tipo <strong>basada en tiempo</strong>:</li>
        </ol>
        <p style="font-family:ui-monospace,monospace;font-size:1.2rem;letter-spacing:.05em;user-select:all">{{ $clave }}</p>
        <p class="texto-suave texto-peq">¿Estás en el teléfono con la aplicación instalada? <a href="{{ $enlace }}">Abrir en la aplicación autenticadora</a>.</p>
    </section>
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Paso 2</p><h2>Confirma con un código</h2></div></div>
        <form method="POST" action="{{ route('perfil.dos_factores.activar') }}" class="formulario">
            @csrf
            <div class="campo"><label for="codigo" class="requerido">Código de 6 dígitos</label><input id="codigo" name="codigo" placeholder="000000" required inputmode="numeric" autocomplete="one-time-code" maxlength="6">@include('parciales.error', ['campo' => 'codigo'])</div>
            <div class="campo"><label for="contrasena" class="requerido">Tu contraseña de acceso</label><input type="password" id="contrasena" name="contrasena" required autocomplete="current-password">@include('parciales.error', ['campo' => 'contrasena'])</div>
            <button class="btn" type="submit">Activar verificación en dos pasos</button>
        </form>
    </section>
</div>
@else
<div class="rejilla rejilla-2">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Estado</p><h2>Activa</h2></div><span class="estado estado-activa">Activa</span></div>
        <dl class="datos"><dt>Desde</dt><dd>{{ $yo->dos_factores_activado_en->format('d/m/Y H:i') }}</dd><dt>Códigos de recuperación</dt><dd>{{ $restantes }} disponibles</dd></dl>
        <p class="texto-suave texto-peq">Si pierdes el teléfono y los códigos, el equipo técnico puede desactivarla.</p>
    </section>
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Cambios</p><h2>Confirma con tu contraseña y un código</h2></div></div>
        <form method="POST" class="formulario">
            @csrf
            <div class="campo"><label for="codigo" class="requerido">Código actual (o de recuperación para desactivar)</label><input id="codigo" name="codigo" placeholder="Código de la aplicación o de recuperación" required autocomplete="one-time-code" maxlength="20">@include('parciales.error', ['campo' => 'codigo'])</div>
            <div class="campo"><label for="contrasena" class="requerido">Tu contraseña de acceso</label><input type="password" id="contrasena" name="contrasena" required autocomplete="current-password">@include('parciales.error', ['campo' => 'contrasena'])</div>
            <div class="acciones">
                <button class="btn-suave" type="submit" formaction="{{ route('perfil.dos_factores.codigos') }}">Generar códigos nuevos</button>
                <button class="btn-peligro" type="submit" formaction="{{ route('perfil.dos_factores.desactivar') }}" data-confirmar-envio="Tu cuenta quedará protegida solo con la contraseña.">Desactivar</button>
            </div>
        </form>
    </section>
</div>
@endif
@endsection