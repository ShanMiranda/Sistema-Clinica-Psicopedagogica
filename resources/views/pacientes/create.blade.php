@extends('layouts.app', ['tituloPagina' => 'Nuevo paciente'])
@section('encabezado')
    <x-encabezado titulo="Registro de paciente" etiqueta="Pacientes · Nuevo expediente" descripcion="Datos del paciente y de sus tutores responsables. El folio se asigna automáticamente.">
        <a href="{{ route('pacientes.index') }}" class="btn-borde" data-regresar>‹ Directorio</a>
    </x-encabezado>
@endsection
@section('contenido')
<form method="POST" action="{{ route('pacientes.store') }}" class="formulario" id="formPaciente" novalidate data-url-duplicados="{{ route('pacientes.duplicados') }}">
    @csrf
    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Paciente</p><h2>Datos generales</h2></div></div>
        <div class="campos campos-3">
            <div class="campo"><label for="nombre" class="requerido">Nombre(s)</label><input id="nombre" name="nombre" value="{{ old('nombre') }}" placeholder="Nombre(s) del paciente" required maxlength="80" data-identidad>@include('parciales.error', ['campo' => 'nombre'])</div>
            <div class="campo"><label for="apellido_paterno" class="requerido">Apellido paterno</label><input id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno') }}" placeholder="Apellido paterno" required maxlength="80" data-identidad>@include('parciales.error', ['campo' => 'apellido_paterno'])</div>
            <div class="campo"><label for="apellido_materno">Apellido materno</label><input id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno') }}" placeholder="Apellido materno" maxlength="80" data-identidad></div>
            <div class="campo"><label for="fecha_nacimiento" class="requerido">Fecha de nacimiento</label><input type="date" id="fecha_nacimiento" name="fecha_nacimiento" value="{{ old('fecha_nacimiento') }}" required min="{{ today()->subYearsNoOverflow(70)->toDateString() }}" max="{{ today()->subMonthsNoOverflow(3)->toDateString() }}" data-identidad>
                <span class="ayuda" id="edadCalculada">Edad permitida: 3 meses a 70 años. La edad se calcula automáticamente.</span>@include('parciales.error', ['campo' => 'fecha_nacimiento'])</div>
            <div class="campo"><label for="curp">CURP</label><input id="curp" name="curp" value="{{ old('curp') }}" placeholder="18 caracteres (opcional)" maxlength="18" style="text-transform:uppercase" data-identidad><span class="ayuda">Opcional; evita expedientes duplicados.</span>@include('parciales.error', ['campo' => 'curp'])</div>
            <div class="campo"><label for="sexo">Sexo</label><select id="sexo" name="sexo"><option value="">—</option>@foreach (\App\Models\Paciente::SEXOS as $k => $t)<option value="{{ $k }}" @selected(old('sexo') === $k)>{{ $t }}</option>@endforeach</select></div>
            <div class="campo"><label for="escuela">Escuela</label><input id="escuela" name="escuela" value="{{ old('escuela') }}" placeholder="Nombre de la escuela" maxlength="160"></div>
            <div class="campo"><label for="nivel_escolar">Nivel escolar</label><select id="nivel_escolar" name="nivel_escolar"><option value="">—</option>@foreach (\App\Models\Paciente::NIVELES as $n)<option @selected(old('nivel_escolar') === $n)>{{ $n }}</option>@endforeach</select></div>
            <div class="campo"><label for="grado_escolar">Grado escolar</label><input id="grado_escolar" name="grado_escolar" value="{{ old('grado_escolar') }}" maxlength="40" placeholder="Ej. 3° de primaria"></div>
            <div class="campo"><label for="area_clinica_id">Área de atención</label><select id="area_clinica_id" name="area_clinica_id"><option value="">Por definir</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected(old('area_clinica_id') == $a->id)>{{ $a->nombre }}</option>@endforeach</select></div>
            <div class="campo ancho"><label for="motivo_consulta">Motivo de consulta</label><textarea id="motivo_consulta" name="motivo_consulta" placeholder="Describe brevemente el motivo de consulta" maxlength="3000">{{ old('motivo_consulta') }}</textarea></div>
            <div class="campo ancho"><label for="datos_generales">Datos generales relevantes para la atención</label><textarea id="datos_generales" name="datos_generales" maxlength="3000" placeholder="Alergias, horarios preferentes, indicaciones para recepción…">{{ old('datos_generales') }}</textarea></div>
        </div>

        <div id="avisoDuplicados" class="alerta alerta-aviso {{ $errors->has('duplicado') ? '' : 'oculto' }}" style="margin-top:16px">
            <svg class="ico"><use href="#i-alerta"/></svg>
            <div>
                <strong>Posibles expedientes duplicados</strong>
                <ul id="listaDuplicados">@error('duplicado')<li>{{ $message }}</li>@enderror</ul>
                <label class="casilla" style="margin-top:8px"><input type="checkbox" name="confirmar_no_duplicado" value="1" @checked(old('confirmar_no_duplicado'))><span>Verifiqué que se trata de un paciente distinto.</span></label>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-cabecera"><div><p class="etiqueta">Responsables</p><h2>Tutores y contactos</h2><p>Obligatorio al menos uno si el paciente es menor de edad. Puedes registrar hasta 4.</p></div>
            <button type="button" class="btn-suave btn-peq" id="agregarTutor"><svg class="ico"><use href="#i-mas"/></svg>Agregar tutor</button></div>
        @include('parciales.error', ['campo' => 'tutores'])
        <div id="listaTutores" class="formulario">
            @foreach (old('tutores', [[]]) as $i => $t)
                @include('parciales.tutor-campos', ['n' => $i, 't' => $t])
            @endforeach
        </div>
        <template id="plantillaTutor">@include('parciales.tutor-campos', ['n' => '__N__', 't' => ['es_contacto_emergencia' => true, 'vacio' => true]])</template>
        <datalist id="parentescos"><option>Madre</option><option>Padre</option><option>Abuela</option><option>Abuelo</option><option>Tía</option><option>Tío</option><option>Tutor legal</option></datalist>
    </section>

    <div class="acciones fin"><a href="{{ route('pacientes.index') }}" class="btn-borde" data-regresar>Cancelar</a><button class="btn" type="submit">Registrar paciente</button></div>
</form>
@endsection
@push('scripts')<script src="{{ asset('js/pacientes.js') }}?v={{ config('app.version_recursos') }}"></script>@endpush