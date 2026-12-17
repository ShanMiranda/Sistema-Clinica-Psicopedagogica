@extends('layouts.sistema', ['tituloPagina' => 'Roles y permisos'])
@section('titulo', 'Matriz de roles y permisos')
@section('descripcion', 'Solo lectura. Para cambiarla se edita config/clinica.php y se ejecuta «php artisan db:seed --class=RolesPermisosSeeder» (queda en el control de versiones).')
@section('contenido')
@php($nombresPermisos = config('clinica.permisos'))
<section class="panel">
    <div class="tabla-contenedor">
        <table class="matriz">
            <thead><tr><th>Permiso</th>@foreach ($roles as $r)<th title="{{ $r->descripcion }}">{{ $r->nombre }}<br><span class="texto-suave texto-peq">{{ $r->usuarios_count }} cuenta(s)</span></th>@endforeach</tr></thead>
            <tbody>
            @foreach ($permisos as $modulo => $lista)
                <tr class="grupo"><td colspan="{{ $roles->count() + 1 }}">{{ \App\Support\EtiquetasAuditoria::modulo($modulo) }}</td></tr>
                @foreach ($lista as $p)
                    <tr><td>{{ $nombresPermisos[$p->clave][1] ?? $p->nombre }}<br><span class="texto-suave texto-peq">{{ $p->clave }}</span></td>
                        @foreach ($roles as $r)<td>@if ($r->permisos->contains('id', $p->id))<span class="marca-si" aria-label="Sí">✓</span>@else<span class="texto-suave" aria-label="No">·</span>@endif</td>@endforeach</tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="texto-suave texto-peq">Los permisos «sistema.*» pertenecen solo al rol Root y el rol Root solo tiene permisos «sistema.*»: lo impone un trigger de la base de datos.</p>
</section>
@endsection