@extends('layouts.app', ['tituloPagina' => 'Editar paciente'])
@section('encabezado')
    <x-encabezado titulo="Editar expediente" etiqueta="Expediente {{ $paciente->folio }}" :descripcion="$paciente->nombre_completo">
        <a href="{{ route('pacientes.show', $paciente) }}" class="btn-borde" data-regresar>‹ Expediente</a>
    </x-encabezado>
@endsection
@section('contenido')
<div class="rejilla rejilla-principal">
    <form method="POST" action="{{ route('pacientes.update', $paciente) }}" class="panel formulario">
        @csrf @method('PUT')
        <div class="panel-cabecera"><div><p class="etiqueta">Sin autorización</p><h2>Datos generales</h2></div></div>
        <div class="campos">
            <div class="campo"><label for="sexo">Sexo</label><select id="sexo" name="sexo"><option value="">—</option>@foreach (\App\Models\Paciente::SEXOS as $k => $t)<option value="{{ $k }}" @selected(old('sexo', $paciente->sexo) === $k)>{{ $t }}</option>@endforeach</select></div>
            <div class="campo"><label for="area_clinica_id">Área de atención</label><select id="area_clinica_id" name="area_clinica_id"><option value="">Por definir</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected(old('area_clinica_id', $paciente->area_clinica_id) == $a->id)>{{ $a->nombre }}</option>@endforeach</select></div>
            <div class="campo"><label for="escuela">Escuela</label><input id="escuela" name="escuela" value="{{ old('escuela', $paciente->escuela) }}" placeholder="Nombre de la escuela"></div>
            <div class="campo"><label for="nivel_escolar">Nivel escolar</label><select id="nivel_escolar" name="nivel_escolar"><option value="">—</option>@foreach (\App\Models\Paciente::NIVELES as $n)<option @selected(old('nivel_escolar', $paciente->nivel_escolar) === $n)>{{ $n }}</option>@endforeach</select></div>
            <div class="campo"><label for="grado_escolar">Grado escolar</label><input id="grado_escolar" name="grado_escolar" value="{{ old('grado_escolar', $paciente->grado_escolar) }}"></div>
            <div class="campo ancho"><label for="motivo_consulta">Motivo de consulta</label><textarea id="motivo_consulta" name="motivo_consulta" placeholder="Describe brevemente el motivo de consulta">{{ old('motivo_consulta', $paciente->motivo_consulta) }}</textarea></div>
            <div class="campo ancho"><label for="datos_generales">Datos generales relevantes</label><textarea id="datos_generales" name="datos_generales" placeholder="Información práctica para la atención o recepción">{{ old('datos_generales', $paciente->datos_generales) }}</textarea></div>
        </div>
        <div class="acciones fin"><button class="btn" type="submit">Guardar datos generales</button></div>
    </form>

    <form method="POST" action="{{ route('pacientes.identidad', $paciente) }}" class="panel formulario">
        @csrf
        <div class="panel-cabecera"><div><p class="etiqueta">Requiere autorización</p><h3>Datos de identidad</h3><p>Nombre, fecha de nacimiento y CURP.</p></div></div>
        <div class="campo"><label for="i_nombre" class="requerido">Nombre(s)</label><input id="i_nombre" name="campos[nombre]" value="{{ old('campos.nombre', $paciente->nombre) }}" placeholder="Nombre(s) del paciente" required></div>
        <div class="campo"><label for="i_paterno" class="requerido">Apellido paterno</label><input id="i_paterno" name="campos[apellido_paterno]" value="{{ old('campos.apellido_paterno', $paciente->apellido_paterno) }}" placeholder="Apellido paterno" required></div>
        <div class="campo"><label for="i_materno">Apellido materno</label><input id="i_materno" name="campos[apellido_materno]" value="{{ old('campos.apellido_materno', $paciente->apellido_materno) }}" placeholder="Apellido materno"></div>
        <div class="campo"><label for="i_nac" class="requerido">Fecha de nacimiento</label><input type="date" id="i_nac" name="campos[fecha_nacimiento]" value="{{ old('campos.fecha_nacimiento', $paciente->fecha_nacimiento->toDateString()) }}" required min="{{ today()->subYearsNoOverflow(70)->toDateString() }}" max="{{ today()->subMonthsNoOverflow(3)->toDateString() }}"><span class="ayuda">Edad permitida: 3 meses a 70 años.</span>@include('parciales.error', ['campo' => 'campos.fecha_nacimiento'])</div>
        <div class="campo"><label for="i_curp">CURP</label><input id="i_curp" name="campos[curp]" value="{{ old('campos.curp', $paciente->curp) }}" placeholder="18 caracteres (opcional)" maxlength="18"></div>
        @include('parciales.autorizacion')
        <button class="btn-suave" type="submit">Solicitar / aplicar cambio</button>
    </form>
</div>
@endsection