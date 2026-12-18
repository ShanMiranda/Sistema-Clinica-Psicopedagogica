@extends('layouts.sistema', ['tituloPagina' => 'Mantenimiento'])
@section('titulo', 'Mantenimiento')
@section('descripcion', 'Tareas técnicas. Cada una pide reconfirmar tu identidad y queda en la auditoría.')
@section('contenido')
@php($tareas = [
    'limpiar-caches' => ['Limpiar cachés', 'Borra las cachés de configuración, rutas, vistas y eventos (optimize:clear).'],
    'sesiones' => ['Eliminar sesiones vencidas', "Sesiones inactivas por más de ".config('session.lifetime')." minutos: {$sesionesVencidas}."],
    'temporales' => ['Eliminar temporales del registro', 'PDF de registros públicos abandonados (más de 2 horas).'],
    'autorizaciones' => ['Expirar autorizaciones vencidas', "Solicitudes pendientes o aprobadas cuya vigencia terminó: {$autorizacionesVencidas}."],
    'integridad' => ['Verificar integridad de archivos', 'Compara cada documento y evidencia con su SHA-256 guardado (solo informa tabla e id).'],
])
<div class="rejilla rejilla-2">
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Tareas</p><h2>Limpieza y verificación</h2></div></div>
        <ul class="lista-limpia lista-items">
            @foreach ($tareas as $clave => [$titulo, $detalle])
                <li><div><strong>{{ $titulo }}</strong><div class="texto-suave texto-peq">{{ $detalle }}</div></div>
                    <form method="POST" action="{{ route('sistema.mantenimiento.ejecutar', $clave) }}">@csrf<button class="btn-suave btn-peq" type="submit">Ejecutar</button></form></li>
            @endforeach
        </ul>
    </section>
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Disponibilidad</p><h2>Modo mantenimiento</h2><p>Mientras está activo, el personal ve un aviso y no puede usar el sistema. Tu navegador conserva el acceso.</p></div></div>
        <p>Estado actual: <strong>{{ $enMantenimiento ? 'Activado' : 'Desactivado' }}</strong></p>
        @if ($enMantenimiento)
            <form method="POST" action="{{ route('sistema.mantenimiento.ejecutar', 'mantenimiento-desactivar') }}">@csrf<button class="btn" type="submit">Desactivar mantenimiento</button></form>
        @else
            <form method="POST" action="{{ route('sistema.mantenimiento.ejecutar', 'mantenimiento-activar') }}" data-confirmar="El personal no podrá usar el sistema hasta que lo desactives.">@csrf<button class="btn-peligro" type="submit">Activar mantenimiento</button></form>
        @endif
    </section>
</div>
@if ($integridad)
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Resultado</p><h2>Integridad de archivos</h2></div></div>
    <div class="tabla-contenedor">
        <table class="tabla"><thead><tr><th>Tipo</th><th>Revisados</th><th>Correctos</th><th>Faltantes (id)</th><th>Alterados (id)</th></tr></thead><tbody>
            @foreach ($integridad as $t)
                <tr><td>{{ $t['titulo'] }}</td><td>{{ $t['revisados'] }}</td><td>{{ $t['correctos'] }}</td><td>{{ implode(', ', $t['faltantes']) ?: '—' }}</td><td>{{ implode(', ', $t['alterados']) ?: '—' }}</td></tr>
            @endforeach
        </tbody></table>
    </div>
</section>
@endif
@endsection