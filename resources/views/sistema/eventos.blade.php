@extends('layouts.sistema', ['tituloPagina' => 'Eventos y errores'])
@section('titulo', 'Eventos y errores')
@section('descripcion', 'Últimas entradas de storage/logs/laravel.log y trabajos fallidos. Se muestran sin contexto ni consultas SQL (podrían contener datos de pacientes).')
@section('contenido')
<div class="metricas">
    @foreach (['error' => 'Errores', 'warning' => 'Advertencias', 'critical' => 'Críticos', 'info' => 'Informativos'] as $k => $t)
        <x-metrica :rotulo="$t.' (24 h)'" :valor="$conteo[$k] ?? 0" :tono="in_array($k, ['error', 'critical']) && ($conteo[$k] ?? 0) ? 'peligro' : null" />
    @endforeach
</div>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Registro</p><h2>Entradas recientes</h2></div>
        <form method="GET"><select name="nivel" data-enviar-al-cambiar aria-label="Nivel"><option value="">Todos los niveles</option>@foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $n)<option @selected($nivel === $n)>{{ $n }}</option>@endforeach</select></form></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Nivel</th><th>Mensaje</th><th>Ubicación</th></tr></thead>
            <tbody>
            @forelse ($entradas as $e)
                <tr><td class="texto-peq">{{ $e['fecha'] }}</td><td><span class="pildora">{{ $e['nivel'] }}</span></td><td>{{ $e['mensaje'] }}</td><td class="texto-peq">{{ $e['ubicacion'] ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="4" class="vacio">Sin entradas en el registro.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Colas</p><h2>Trabajos fallidos</h2></div></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>#</th><th>Cola</th><th>Fecha</th><th>Error</th><th>Ubicación</th></tr></thead>
            <tbody>
            @forelse ($fallidos as $f)
                <tr><td>{{ $f['id'] }}</td><td>{{ $f['cola'] }}</td><td class="texto-peq">{{ $f['fecha'] }}</td><td>{{ $f['mensaje'] }}</td><td class="texto-peq">{{ $f['ubicacion'] ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="5" class="vacio">No hay trabajos fallidos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection