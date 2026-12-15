@extends('layouts.sistema', ['tituloPagina' => 'Auditoría técnica'])
@php($E = \App\Support\EtiquetasAuditoria::class)
@section('titulo', 'Auditoría técnica')
@section('descripcion', 'Metadatos de todos los movimientos. En los módulos clínicos no se muestra la descripción ni los valores: solo quién, cuándo, qué tipo de acción y sobre qué tipo de registro.')
@section('contenido')
<nav class="pestanas" aria-label="Vistas">
    @foreach (['todo' => 'Todos los movimientos', 'root' => 'Historial de la cuenta Root', 'fallos' => 'Fallos y denegados'] as $k => $t)
        <a href="{{ route('sistema.auditoria', ['vista' => $k]) }}" @class(['activa' => $vista === $k])>{{ $t }}</a>
    @endforeach
</nav>
<section class="panel">
    <form method="GET" class="barra-busqueda">
        <input type="hidden" name="vista" value="{{ $vista }}">
        <select name="modulo" aria-label="Módulo"><option value="">Todos los módulos</option>@foreach ($modulos as $m)<option value="{{ $m }}" @selected(request('modulo') === $m)>{{ $E::modulo($m) }}</option>@endforeach</select>
        <input type="date" name="desde" value="{{ request('desde') }}" aria-label="Desde" style="width:auto">
        <input type="date" name="hasta" value="{{ request('hasta') }}" aria-label="Hasta" style="width:auto">
        <button class="btn-suave" type="submit">Filtrar</button>
    </form>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Cuenta</th><th>Rol</th><th>Módulo</th><th>Acción</th><th>Resultado</th><th>Descripción</th><th>Registro</th></tr></thead>
            <tbody>
            @forelse ($movimientos as $m)
                @php($clinico = in_array($m->modulo, $clinicos, true))
                <tr>
                    <td class="texto-peq">{{ $m->created_at->format('d/m/Y H:i:s') }}</td>
                    <td class="texto-peq">{{ $m->usuario?->correo ?? 'Sistema' }}</td>
                    <td class="texto-peq">{{ $m->rol?->nombre ?? '—' }}</td>
                    <td><span class="pildora">{{ $E::modulo($m->modulo) }}</span></td>
                    <td class="texto-peq">{{ $E::accion($m->accion) }}</td>
                    <td class="texto-peq">{{ ['exito' => 'Éxito', 'fallo' => 'Fallo', 'denegado' => 'Denegado'][$m->resultado] ?? $m->resultado }}</td>
                    <td>@if ($clinico)<span class="texto-suave texto-peq">Reservada a la coordinación</span>@else{{ $m->descripcion }}@endif</td>
                    <td class="texto-peq">{{ $m->auditable_tipo ? $m->auditable_tipo.($m->auditable_id ? ' #'.$m->auditable_id : '') : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="vacio">Sin movimientos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $movimientos->links() }}
</section>
@endsection