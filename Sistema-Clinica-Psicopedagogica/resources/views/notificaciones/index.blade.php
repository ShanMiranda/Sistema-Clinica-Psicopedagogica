@extends('layouts.app', ['tituloPagina' => 'Notificaciones'])
@section('encabezado')
    <x-encabezado titulo="Notificaciones" descripcion="Avisos generados por movimientos reales del sistema.">
        <form method="POST" action="{{ route('notificaciones.leer_todas') }}">@csrf<button class="btn-suave" type="submit">Marcar todas como leídas</button></form>
    </x-encabezado>
@endsection
@section('contenido')
<section class="panel">
    <div class="pestanas">
        <a href="{{ route('notificaciones.index') }}" class="{{ request('filtro') ? '' : 'activa' }}">Todas</a>
        <a href="{{ route('notificaciones.index', ['filtro' => 'no_leidas']) }}" class="{{ request('filtro') === 'no_leidas' ? 'activa' : '' }}">No leídas</a>
    </div>
    <ul class="lista-limpia lista-items">
        @forelse ($notificaciones as $n)
            <li style="{{ $n->leida_en ? '' : 'background:var(--fondo);border-radius:12px;padding-left:12px;padding-right:12px' }}">
                <div>
                    <span class="pildora" style="margin-right:6px">{{ \Illuminate\Support\Str::before($n->tipo, '.') }}</span>
                    <strong>{{ $n->titulo }}</strong>
                    <div class="texto-suave">{{ $n->mensaje }}</div>
                    <div class="texto-suave texto-peq">{{ $n->created_at->format('d/m/Y H:i') }} · {{ $n->leida_en ? 'Leída' : 'No leída' }}</div>
                </div>
                <form method="POST" action="{{ route('notificaciones.abrir', $n) }}">@csrf<button class="btn-suave btn-peq" type="submit">{{ $n->enlace ? 'Abrir' : 'Marcar leída' }}</button></form>
            </li>
        @empty
            <li class="vacio-bloque">No tienes notificaciones.</li>
        @endforelse
    </ul>
    {{ $notificaciones->links() }}
</section>
@endsection