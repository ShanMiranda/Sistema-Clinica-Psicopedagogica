@extends('layouts.sistema', ['tituloPagina' => 'Estado del sistema'])
@section('titulo', 'Estado del sistema')
@section('descripcion', 'Versiones, configuración relevante, base de datos y almacenamiento. No se muestran credenciales.')
@section('contenido')
@if ($estado['migraciones_pendientes'])
    <div class="alerta alerta-error"><svg class="ico"><use href="#i-alerta"/></svg><div>Hay {{ $estado['migraciones_pendientes'] }} migración(es) pendiente(s).</div></div>
@endif
<div class="rejilla rejilla-2">
    <section class="panel"><div class="panel-cabecera"><div><p class="etiqueta">Aplicación</p><h2>Servidor y configuración</h2></div></div>
        <dl class="datos">@foreach ($estado['aplicacion'] as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl></section>
    <section class="panel"><div class="panel-cabecera"><div><p class="etiqueta">PostgreSQL</p><h2>Base de datos</h2></div></div>
        <dl class="datos">@foreach ($estado['base'] as $k => $v)<dt>{{ $k }}</dt><dd style="font-weight:400">{{ $v }}</dd>@endforeach</dl></section>
</div>
<div class="rejilla rejilla-2">
    <section class="panel"><div class="panel-cabecera"><div><p class="etiqueta">Disco</p><h2>Almacenamiento</h2></div></div>
        <dl class="datos">@foreach ($estado['almacenamiento'] as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl></section>
    <section class="panel"><div class="panel-cabecera"><div><p class="etiqueta">Tablas</p><h2>Tamaño por tabla</h2><p>Filas aproximadas según las estadísticas de PostgreSQL.</p></div></div>
        <div class="tabla-contenedor" style="max-height:420px;overflow:auto"><table class="tabla"><thead><tr><th>Tabla</th><th>Tamaño</th><th>Filas</th></tr></thead><tbody>
            @foreach ($estado['tablas'] as $t)<tr><td class="texto-peq">{{ $t['tabla'] }}</td><td class="texto-peq">{{ $t['tamano'] }}</td><td class="texto-peq">{{ number_format($t['filas']) }}</td></tr>@endforeach
        </tbody></table></div></section>
</div>
@endsection