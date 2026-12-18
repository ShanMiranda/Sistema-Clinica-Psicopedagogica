@props(['titulo', 'etiqueta' => 'Sistema de Gestión Psicopedagógica', 'descripcion' => null])
@php($yo = auth()->user())

<div class="encabezado-marco">
    @if ($yo)
        <div class="identidad-barra">
            <a href="{{ route('notificaciones.index') }}" class="campana" title="Notificaciones" aria-label="Notificaciones">
                <svg class="ico"><use href="#i-campana"/></svg>
                <span class="contador {{ $noLeidas ? '' : 'oculto' }}" data-contador-notificaciones>{{ $noLeidas }}</span>
            </a>
            <div class="sesion">
                <div class="sesion-datos">
                    <strong>{{ $yo->nombre_corto }}</strong>
                    @if ($yo->roles->count() > 1)
                        <form method="POST" action="{{ route('contexto.cambiar') }}" class="contexto-rol" title="Rol con el que estás actuando">
                            @csrf
                            <label class="sr" for="rol-activo">Actuando como</label>
                            <select id="rol-activo" name="rol" data-enviar-al-cambiar>
                                @foreach ($yo->roles->sortBy('prioridad') as $r)
                                    <option value="{{ $r->clave }}" @selected($rolActivo?->clave === $r->clave)>Actuando como {{ $r->nombre }}</option>
                                @endforeach
                            </select>
                        </form>
                    @else
                        <span class="texto-suave texto-peq">{{ $rolActivo?->nombre }}</span>
                    @endif
                </div>
                <a href="{{ route('perfil.show') }}" class="avatar" title="Mi perfil">
                    @if ($yo->perfil?->foto_ruta)
                        <img src="{{ route('perfil.foto', $yo) }}" alt="">
                    @else
                        {{ $yo->iniciales }}
                    @endif
                </a>
            </div>
        </div>
    @endif
    <header class="encabezado">
        <div>
            <p class="etiqueta">{{ $etiqueta }}</p>
            <h1>{{ $titulo }}</h1>
            @if ($descripcion)<p class="descripcion">{{ $descripcion }}</p>@endif
        </div>
        <div class="encabezado-acciones">
            {{ $slot }}
        </div>
    </header>
</div>
