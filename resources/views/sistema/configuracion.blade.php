@extends('layouts.sistema', ['tituloPagina' => 'Configuración global'])
@section('titulo', 'Configuración global')
@section('descripcion', 'Parámetros técnicos del sistema. Los parámetros operativos (duración de sesiones, plazos) los define la coordinación en Ajustes.')
@section('contenido')
<section class="panel" style="max-width:720px">
    <form method="POST" action="{{ route('sistema.configuracion.guardar') }}" class="formulario">
        @csrf @method('PUT')
        <div class="campo"><p style="margin:0 0 6px;font-weight:700;font-size:.88rem">Registro público de especialistas</p>
            <div class="opciones-pildora">
                <label><input type="radio" name="registro_publico_activo" value="1" @checked($valores['registro_publico_activo'])><span>Abierto</span></label>
                <label><input type="radio" name="registro_publico_activo" value="0" @checked(! $valores['registro_publico_activo'])><span>Cerrado</span></label>
            </div><span class="ayuda">Cerrado: la página «Registrarme» informa que no se reciben solicitudes.</span></div>
        <div class="campo"><label for="aviso_global">Aviso global para el personal</label><textarea id="aviso_global" name="aviso_global" maxlength="300" style="min-height:60px">{{ old('aviso_global', $valores['aviso_global']) }}</textarea><span class="ayuda">Aparece en la parte superior de todas las pantallas de la clínica. Déjalo vacío para quitarlo.</span></div>
        <div class="campo"><label for="ret">Retención de respaldos (días)</label><div class="campo-con-unidad"><input type="number" id="ret" name="respaldos_retencion_dias" value="{{ old('respaldos_retencion_dias', $valores['respaldos_retencion_dias']) }}" min="1" max="365" required><span>días</span></div></div>
        <div class="campo"><label for="inact">Cierre de la sesión Root por inactividad (minutos)</label><div class="campo-con-unidad"><input type="number" id="inact" name="root_inactividad_minutos" value="{{ old('root_inactividad_minutos', $valores['root_inactividad_minutos']) }}" min="5" max="60" required><span>minutos</span></div></div>
        <button class="btn" type="submit">Guardar configuración</button>
    </form>
</section>
@endsection