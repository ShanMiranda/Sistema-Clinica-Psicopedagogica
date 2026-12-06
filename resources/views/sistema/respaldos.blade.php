@extends('layouts.sistema', ['tituloPagina' => 'Respaldos'])
@section('titulo', 'Respaldos')
@section('descripcion', 'Base de datos (pg_dump) y archivos privados, con manifiesto SHA-256. Se guardan en el servidor; no se descargan por web y la restauración solo se hace desde la consola del servidor.')
@section('acciones')
    <form method="POST" action="{{ route('sistema.respaldos.crear') }}" data-confirmar="Se creará un respaldo completo ahora. Puede tardar unos minutos.">@csrf<button class="btn" type="submit">Crear respaldo ahora</button></form>
@endsection
@section('contenido')
<div class="metricas">
    <x-metrica rotulo="Respaldos guardados" :valor="count($respaldos)" />
    <x-metrica rotulo="Retención" :valor="$retencion.' días'" detalle="Se cambia en Configuración" />
    <x-metrica rotulo="Espacio libre" :valor="$libre !== null ? app(\App\Services\Sistema\EstadoSistema::class)->legible($libre) : '—'" />
</div>
<section class="panel">
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Respaldo</th><th>Creado</th><th>Origen</th><th>Tamaño</th><th>Verificación</th><th></th></tr></thead>
            <tbody>
            @forelse ($respaldos as $r)
                <tr>
                    <td><strong>{{ $r['nombre'] }}</strong></td>
                    <td class="texto-peq">{{ $r['creado_en'] ? \Carbon\Carbon::parse($r['creado_en'])->timezone(config('app.timezone'))->format('d/m/Y H:i') : '—' }}</td>
                    <td class="texto-peq">{{ $r['origen'] }}</td>
                    <td class="texto-peq">{{ app(\App\Services\Sistema\EstadoSistema::class)->legible($r['tamano']) }}</td>
                    <td class="texto-peq">@if ($r['verificacion'])<x-estado :valor="$r['verificacion']['correcto'] ? 'completada' : 'rechazada'" :etiquetas="['completada' => 'Correcta', 'rechazada' => 'Con problemas']" /> {{ \Carbon\Carbon::parse($r['verificado_en'])->timezone(config('app.timezone'))->format('d/m H:i') }}@else Sin verificar @endif</td>
                    <td class="acciones fin"><form method="POST" action="{{ route('sistema.respaldos.verificar', $r['nombre']) }}">@csrf<button class="btn-texto" type="submit">Verificar</button></form></td>
                </tr>
            @empty
                <tr><td colspan="6" class="vacio">Aún no hay respaldos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Servidor</p><h2>Restaurar o programar</h2></div></div>
    <ul>
        <li>Programado: <code>php artisan clinica:respaldo</code> todos los días a las 02:17 (requiere la entrada de cron de <code>schedule:run</code>).</li>
        <li>Restaurar (solo en el servidor): <code>php artisan clinica:respaldo-restaurar AAAAMMDD-HHMMSS</code>. Es destructivo; antes activa el modo mantenimiento y crea un respaldo del estado actual.</li>
        <li>Copia externa: copia periódicamente <code>storage/app/respaldos</code> a un almacenamiento cifrado fuera del servidor.</li>
    </ul>
</section>
@endsection