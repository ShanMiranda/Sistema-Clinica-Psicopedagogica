@extends('layouts.app', ['tituloPagina' => 'Ajustes'])
@section('encabezado')
    <x-encabezado titulo="Ajustes" etiqueta="Coordinación · Catálogos y parámetros" descripcion="Áreas clínicas (módulos), parámetros de operación y cuestionario psicopedagógico inicial." />
@endsection
@section('contenido')
<div class="rejilla rejilla-2">
    @can('catalogos.gestionar')
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Catálogo</p><h2>Áreas clínicas (módulos)</h2><p>Se usan en citas y expedientes clínicos. Inactiva un área en lugar de borrarla.</p></div></div>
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
                <div class="campo">
                    <label for="p_{{ $p['clave'] }}">{{ $p['etiqueta'] }} ({{ $p['unidad'] }})</label>
                    <div class="campo-con-unidad"><input type="number" id="p_{{ $p['clave'] }}" name="{{ $p['clave'] }}" value="{{ old($p['clave'], $p['valor']) }}" required min="0" aria-describedby="ayuda_{{ $p['clave'] }}"><span>{{ $p['unidad'] }}</span></div>
                    <span class="ayuda" id="ayuda_{{ $p['clave'] }}">{{ $p['ayuda'] }}</span>
                    @include('parciales.error', ['campo' => $p['clave']])
                </div>
            @endforeach
            <button class="btn" type="submit">Guardar parámetros</button>
        </form>
    </section>
    @endcan
</div>

@can('cuestionario.configurar')
<section class="panel">
    <div class="panel-cabecera"><div><p class="etiqueta">Pre-diagnóstico</p><h2>Cuestionario psicopedagógico inicial</h2><p>Define las preguntas cuando la clínica las tenga listas. Las versiones aplicadas no se modifican.</p></div></div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Versión</th><th>Preguntas</th><th>Aplicaciones</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($plantillas as $p)
                <tr><td><strong>{{ $p->nombre }}</strong></td><td>{{ $p->version }}</td><td>{{ $p->preguntas_count }}</td><td>{{ $p->aplicaciones_count }}</td>
                    <td><span class="estado {{ $p->activa ? 'estado-activa' : 'estado-borrador' }}">{{ $p->activa ? 'Vigente' : 'Inactivo' }}</span></td>
                    <td><a href="{{ route('ajustes.plantillas.show', $p) }}" class="btn-texto">Configurar</a></td></tr>
            @empty
                <tr><td colspan="6" class="vacio">No hay cuestionarios configurados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <form method="POST" action="{{ route('ajustes.plantillas.store') }}" class="barra-busqueda" style="margin-top:14px">
        @csrf
        <input name="nombre" placeholder="Nombre del cuestionario" required aria-label="Nombre del cuestionario">
        <input name="descripcion" placeholder="Descripción (opcional)" aria-label="Descripción" style="flex:1">
        <button class="btn-suave" type="submit">Crear cuestionario</button>
    </form>
</section>
@endcan
@endsection