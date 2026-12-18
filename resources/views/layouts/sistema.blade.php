<!DOCTYPE html>
<html lang="es">
<head>
    @include('parciales.cabeza')
    <link rel="stylesheet" href="{{ asset('css/sistema.css') }}?v={{ config('app.version_recursos') }}">
</head>
{{-- Consola técnica (cuenta Root). Diseño propio y separado de la clínica: no hay enlaces a módulos clínicos. --}}
<body class="consola">
@include('parciales.iconos')
@php
    $secciones = [
        'sistema.panel' => ['Panel', 'casa'], 'sistema.cuentas' => ['Cuentas', 'personal'], 'sistema.coordinadores' => ['Coordinadores', 'llave'],
        'sistema.roles' => ['Roles', 'candado'], 'sistema.auditoria' => ['Auditoría', 'auditoria'], 'sistema.eventos' => ['Eventos', 'alerta'],
        'sistema.estado' => ['Estado', 'info'], 'sistema.respaldos' => ['Respaldos', 'descargar'], 'sistema.configuracion' => ['Configuración', 'ajustes'],
        'sistema.mantenimiento' => ['Mantenimiento', 'reporte'],
    ];
@endphp
<header class="consola-barra">
    <div class="consola-marca"><span class="consola-insignia">Consola técnica</span><strong>Sistema de Gestión Psicopedagógica</strong></div>
    <nav class="consola-nav" aria-label="Consola técnica">
        @foreach ($secciones as $ruta => [$texto, $icono])
            <a href="{{ route($ruta) }}" @class(['activo' => request()->routeIs($ruta.'*')]) @if (request()->routeIs($ruta.'*')) aria-current="page" @endif><svg class="ico"><use href="#i-{{ $icono }}"/></svg>{{ $texto }}</a>
        @endforeach
    </nav>
    <div class="consola-sesion">
        <a href="{{ route('sistema.cuenta') }}" @class(['activo' => request()->routeIs('sistema.cuenta*')])>{{ auth()->user()->correo }}</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn-borde btn-peq">Cerrar sesión</button></form>
    </div>
</header>
<div class="pagina">
    <header class="encabezado">
        <div>
            <p class="etiqueta">Consola técnica · Root</p>
            <h1>@yield('titulo')</h1>
            @hasSection('descripcion')<p class="descripcion">@yield('descripcion')</p>@endif
        </div>
        <div class="encabezado-acciones">@yield('acciones')</div>
    </header>
    @include('parciales.mensajes')
    @yield('contenido')
    <p class="texto-suave texto-peq consola-pie">La consola técnica no da acceso a expedientes, bitácoras ni datos clínicos. Todas las acciones quedan en la auditoría.</p>
</div>
<script src="{{ asset('js/app.js') }}?v={{ config('app.version_recursos') }}"></script>
</body>
</html>