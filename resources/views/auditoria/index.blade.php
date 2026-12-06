@extends('layouts.app', ['tituloPagina' => 'Auditoría'])
@php($E = \App\Support\EtiquetasAuditoria::class)
@section('encabezado')
    <x-encabezado titulo="Auditoría general" etiqueta="Supervisión · Bitácora de auditoría" descripcion="Quién realizó cada acción, con qué rol, sobre qué registro y cuándo. Registro de solo lectura." />
@endsection
@section('contenido')
<nav class="pestanas" aria-label="Vistas de la auditoría">
    <a href="{{ route('auditoria.index') }}" class="{{ $accesos ? '' : 'activa' }}" @unless ($accesos) aria-current="page" @endunless>Movimientos</a>
    <a href="{{ route('auditoria.index', ['vista' => 'accesos']) }}" class="{{ $accesos ? 'activa' : '' }}" @if ($accesos) aria-current="page" @endif>Accesos</a>
</nav>
<section class="panel">
    <form method="GET" class="barra-busqueda">
        @if ($accesos)<input type="hidden" name="vista" value="accesos">@endif
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar en la descripción…" aria-label="Buscar">
        <select name="usuario" aria-label="Usuario"><option value="">Todos los usuarios</option>@foreach ($usuarios as $u)<option value="{{ $u->id }}" @selected(request('usuario') == $u->id)>{{ $u->nombre_completo }}</option>@endforeach</select>
        @unless ($accesos)
            <select name="modulo" aria-label="Módulo"><option value="">Todos los módulos</option>@foreach ($modulos as $m)<option value="{{ $m }}" @selected(request('modulo') === $m)>{{ $E::modulo($m) }}</option>@endforeach</select>
        @endunless
        <select name="accion" aria-label="Acción"><option value="">{{ $accesos ? 'Todos los eventos' : 'Todas las acciones' }}</option>@foreach ($acciones as $a)<option value="{{ $a }}" @selected(request('accion') === $a)>{{ $E::accion($a) }}</option>@endforeach</select>
        <input type="date" name="desde" value="{{ request('desde') }}" aria-label="Desde" style="width:auto">
        <input type="date" name="hasta" value="{{ request('hasta') }}" aria-label="Hasta" style="width:auto">
        @unless ($accesos)<label class="casilla"><input type="checkbox" name="criticas" value="1" @checked(request('criticas'))><span>Solo autorizadas</span></label>@endunless
        <button class="btn-suave" type="submit">Filtrar</button>
    </form>
    <div class="tabla-contenedor">
        @if ($accesos)
        <table class="tabla">
            <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Evento</th><th>Descripción</th><th>Dispositivo</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($movimientos as $m)
                <tr>
                    <td class="texto-peq">{{ $m->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $m->usuario?->nombre_corto ?? 'Sistema' }}</td>
                    <td><span class="pildora">{{ $E::accion($m->accion) }}</span></td>
                    <td>{{ $m->descripcion }}</td>
                    <td class="texto-peq" title="{{ $m->agente_usuario }}">{{ $E::dispositivo($m->agente_usuario) }}</td>
                    <td class="texto-peq">{{ $m->ip ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="vacio">No hay accesos con esos filtros.</td></tr>
            @endforelse
            </tbody>
        </table>
        @else
        <table class="tabla">
            <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Rol utilizado</th><th>Módulo</th><th>Acción</th><th>Descripción</th><th>Detalle</th></tr></thead>
            <tbody>
            @forelse ($movimientos as $m)
                @php($cambios = $E::cambios($m))
                <tr>
                    <td class="texto-peq">{{ $m->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $m->usuario?->nombre_corto ?? 'Sistema' }}</td>
                    <td class="texto-peq">{{ $m->rol?->nombre ?? '—' }}</td>
                    <td><span class="pildora">{{ $E::modulo($m->modulo) }}</span></td>
                    <td class="texto-peq">{{ $E::accion($m->accion) }}</td>
                    <td>{{ $m->descripcion }}@if ($m->solicitud_autorizacion_id) <span class="pildora"><svg class="ico"><use href="#i-candado"/></svg>autorizada</span>@endif</td>
                    <td>
                        @if ($cambios || $m->justificacion || $m->auditable_tipo)
                        <details><summary class="btn-texto">Ver{{ $cambios ? ' ('.count($cambios).')' : '' }}</summary>
                            <div class="auditoria-detalle">
                                @if ($m->justificacion)<p class="texto-peq"><strong>Justificación:</strong> {{ $m->justificacion }}</p>@endif
                                @if ($cambios)
                                    <table class="tabla-cambios">
                                        <thead><tr><th>Campo</th><th>Antes</th><th>Después</th></tr></thead>
                                        <tbody>
                                        @foreach ($cambios as $c)
                                            <tr><td>{{ $c['campo'] }}</td><td>{{ $c['antes'] ?? '—' }}</td><td><strong>{{ $c['despues'] ?? '—' }}</strong></td></tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                @endif
                                <details class="detalle-tecnico">
                                    <summary class="texto-peq texto-suave">Detalle técnico</summary>
                                    @if ($m->auditable_tipo)<p class="texto-peq">Registro: {{ $m->auditable_tipo }} #{{ $m->auditable_id }} · acción «{{ $m->accion }}» · módulo «{{ $m->modulo }}»</p>@endif
                                    @if ($m->solicitud_autorizacion_id)<p class="texto-peq">Solicitud de autorización #{{ $m->solicitud_autorizacion_id }}</p>@endif
                                    @if ($m->valores_anteriores)<p class="texto-peq" style="margin:4px 0">Antes (JSON)</p><pre class="json-bloque">{{ json_encode($m->valores_anteriores, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
                                    @if ($m->valores_nuevos)<p class="texto-peq" style="margin:4px 0">Después (JSON)</p><pre class="json-bloque">{{ json_encode($m->valores_nuevos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
                                    <p class="texto-peq texto-suave">IP: {{ $m->ip ?? '—' }} · {{ $E::dispositivo($m->agente_usuario) }}</p>
                                </details>
                            </div>
                        </details>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="vacio">No hay movimientos con esos filtros.</td></tr>
            @endforelse
            </tbody>
        </table>
        @endif
    </div>
    {{ $movimientos->links() }}
</section>
<p class="texto-suave texto-peq">Los registros de auditoría no se pueden modificar ni borrar desde el sistema. Su conservación y archivado se describen en el manual técnico (política de retención).</p>
@endsection