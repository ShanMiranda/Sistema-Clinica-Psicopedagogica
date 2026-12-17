@extends('layouts.sistema', ['tituloPagina' => 'Cuentas'])
@section('titulo', 'Cuentas de la clínica')
@section('descripcion', 'Nombre, correo, roles, estado, último acceso y sesiones. Los cambios de estado exigen justificación y quedan auditados.')
@section('contenido')
<section class="panel">
    <form method="GET" class="barra-busqueda">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo…" aria-label="Buscar">
        <select name="estado" aria-label="Estado"><option value="">Todos los estados</option>@foreach (\App\Models\Usuario::ESTADOS as $k => $t)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $t }}</option>@endforeach</select>
        <button class="btn-suave" type="submit">Filtrar</button>
    </form>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Cuenta</th><th>Roles</th><th>Estado</th><th>Último acceso</th><th>Sesiones</th><th>2FA</th><th></th></tr></thead>
            <tbody>
            @forelse ($cuentas as $c)
                <tr>
                    <td><strong>{{ $c->nombre_completo }}</strong><br><span class="texto-suave texto-peq">{{ $c->correo }}</span></td>
                    <td class="texto-peq">{{ $c->roles->sortBy('prioridad')->pluck('nombre')->implode(', ') ?: '—' }}</td>
                    <td><x-estado :valor="$c->estado" :etiquetas="\App\Models\Usuario::ESTADOS" /></td>
                    <td class="texto-peq">{{ $c->ultimo_acceso_en?->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                    <td>{{ $sesiones[$c->id] ?? 0 }}</td>
                    <td class="texto-peq">{{ $c->tieneDosFactores() ? 'Sí' : 'No' }}</td>
                    <td class="acciones fin">
                        @if (in_array($c->estado, ['activa', 'suspendida']))
                        <details class="desplegable-en-linea"><summary class="btn-texto">{{ $c->estado === 'activa' ? 'Suspender' : 'Reactivar' }}</summary>
                            <form method="POST" action="{{ route('sistema.cuentas.estado', $c) }}" class="formulario" style="margin-top:8px">
                                @csrf <input type="hidden" name="estado" value="{{ $c->estado === 'activa' ? 'suspendida' : 'activa' }}">
                                <div class="campo"><label class="requerido" for="j{{ $c->id }}">Justificación</label><textarea id="j{{ $c->id }}" name="justificacion" required minlength="10" style="min-height:60px"></textarea></div>
                                <button class="{{ $c->estado === 'activa' ? 'btn-peligro' : 'btn' }} btn-peq" type="submit">{{ $c->estado === 'activa' ? 'Suspender cuenta' : 'Reactivar cuenta' }}</button>
                            </form>
                        </details>
                        @endif
                        @if (($sesiones[$c->id] ?? 0) > 0)
                            <form method="POST" action="{{ route('sistema.cuentas.sesiones', $c) }}" data-confirmar="¿Cerrar las sesiones abiertas de {{ $c->correo }}?">@csrf<button class="btn-texto" type="submit">Cerrar sesiones</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="vacio">Sin cuentas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $cuentas->links() }}
</section>
@endsection