@extends('layouts.app', ['tituloPagina' => 'Ajustes'])
@section('encabezado')
    <x-encabezado titulo="Ajustes" etiqueta="Coordinación · Catálogos y parámetros" descripcion="Áreas clínicas (módulos) y parámetros de operación." />
@endsection
@section('contenido')
<div class="rejilla rejilla-2">
    @can('catalogos.gestionar')
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Catálogo</p><h2>Áreas clínicas (módulos)</h2><p>Se usan en citas y pacientes. Inactiva un área en lugar de borrarla.</p></div></div>
        <ul class="lista-limpia lista-items">
            @foreach ($areas as $a)
                <li>
                    <form method="POST" action="{{ route('ajustes.areas.update', $a) }}" class="acciones" style="width:100%">
                        @csrf @method('PUT')
                        <input type="color" name="color" value="{{ $a->color ?? '#9A78C4' }}" aria-label="Color" style="width:46px;padding:2px;height:38px">
                        <input name="nombre" value="{{ $a->nombre }}" required aria-label="Nombre" style="flex:1">
                        <label class="casilla"><input type="checkbox" name="activa" value="1" @checked($a->activa)><span>Activa</span></label>
                        <button class="btn-texto" type="submit">Guardar</button>
                    </form>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('ajustes.areas') }}" class="barra-busqueda" style="margin-top:12px">
            @csrf
            <input type="color" name="color" value="#C9A25F" aria-label="Color" style="width:46px;padding:2px;height:38px">
            <input name="nombre" placeholder="Nueva área clínica" required aria-label="Nombre del área">
            <button class="btn-suave" type="submit">Agregar</button>
        </form>
    </section>

    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Operación</p><h2>Parámetros</h2></div></div>
        <form method="POST" action="{{ route('ajustes.parametros') }}" class="formulario">
            @csrf @method('PUT')
            @foreach ($parametros as $p)
                @if ($p['clave'] === 'horas_correccion_bitacora')
                    <input type="hidden" name="{{ $p['clave'] }}" value="{{ old($p['clave'], $p['valor']) }}">
                @else
                <div class="campo">
                    <label for="p_{{ $p['clave'] }}">{{ $p['etiqueta'] }} ({{ $p['unidad'] }})</label>
                    <div class="campo-con-unidad"><input type="number" id="p_{{ $p['clave'] }}" name="{{ $p['clave'] }}" value="{{ old($p['clave'], $p['valor']) }}" required min="0" aria-describedby="ayuda_{{ $p['clave'] }}"><span>{{ $p['unidad'] }}</span></div>
                    <span class="ayuda" id="ayuda_{{ $p['clave'] }}">{{ $p['ayuda'] }}</span>
                    @include('parciales.error', ['campo' => $p['clave']])
                </div>
                @endif
            @endforeach
            <button class="btn" type="submit">Guardar parámetros</button>
        </form>
    </section>
    @endcan
</div>

@endsection