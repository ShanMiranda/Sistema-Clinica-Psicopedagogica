<!DOCTYPE html>
<html lang="es">
<head>
    @include('parciales.cabeza')
    @stack('estilos')
</head>
<body class="con-marca">
@include('parciales.iconos')
<div class="pagina">
    @yield('encabezado')
    @php($avisoGlobal = \App\Models\Configuracion::valor('aviso_global'))
    @if ($avisoGlobal)
        <div class="alerta alerta-info" role="status"><svg class="ico"><use href="#i-info"/></svg><div><strong>Aviso del equipo técnico:</strong> {{ $avisoGlobal }}</div></div>
    @endif
    @include('parciales.mensajes')
    @yield('contenido')
</div>

@include('parciales.barra-rapida')

<script src="{{ asset('js/app.js') }}?v={{ config('app.version_recursos') }}"></script>
@stack('scripts')
</body>
</html>