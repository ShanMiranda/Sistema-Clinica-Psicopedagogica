<!DOCTYPE html>
<html lang="es">
<head>
    @include('parciales.cabeza')
    <link rel="stylesheet" href="{{ asset('css/acceso.css') }}?v={{ config('app.version_recursos') }}">
    @stack('estilos')
</head>
<body class="@yield('clase_cuerpo')">
@include('parciales.iconos')
@yield('contenido')
<script src="{{ asset('js/app.js') }}?v={{ config('app.version_recursos') }}"></script>
@stack('scripts')
</body>
</html>