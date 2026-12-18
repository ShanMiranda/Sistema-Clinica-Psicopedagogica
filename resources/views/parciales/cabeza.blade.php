<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="referrer" content="same-origin">
<title>{{ isset($tituloPagina) ? $tituloPagina.' · ' : '' }}Sistema de Gestión Psicopedagógica</title>
<link rel="icon" href="{{ asset('img/sistema.svg') }}">
@auth
<meta name="url-notificaciones-resumen" content="{{ route('notificaciones.resumen') }}">
<meta name="url-perfil-tema" content="{{ route('perfil.tema') }}">
@endauth
<link rel="stylesheet" href="{{ asset('css/fuentes.css') }}?v={{ config('app.version_recursos') }}">
<link rel="stylesheet" href="{{ asset('css/base.css') }}?v={{ config('app.version_recursos') }}">
@include('parciales.tema')