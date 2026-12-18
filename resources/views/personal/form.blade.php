@extends('layouts.app', ['tituloPagina' => $usuario ? 'Editar colaborador' : 'Alta de colaborador'])
@section('encabezado')
    <x-encabezado :titulo="$usuario ? 'Editar perfil' : 'Alta directa de colaborador'" etiqueta="Personal"
        :descripcion="$usuario ? $usuario->nombre_completo.' · los datos críticos se modifican desde el expediente con autorización.' : 'La persona deberá cambiar la contraseña temporal en su primer acceso.'">
        <a href="{{ $usuario ? route('personal.show', $usuario) : route('personal.index') }}" class="btn-borde" data-regresar>‹ Volver</a>
    </x-encabezado>
@endsection
@section('contenido')
@php($p = $usuario?->perfil)
<form method="POST" action="{{ $usuario ? route('personal.update', $usuario) : route('personal.store') }}" class="panel formulario" novalidate>
    @csrf @if ($usuario) @method('PUT') @endif
    @unless ($usuario)
        <h3>Cuenta de acceso</h3>
        <div class="campos">
            <div class="campo"><label for="correo" class="requerido">Correo</label><input type="email" id="correo" name="correo" value="{{ old('correo') }}" placeholder="correo@ejemplo.com" required>@include('parciales.error', ['campo' => 'correo'])</div>
            <div class="campo"><label for="contrasena" class="requerido">Contraseña temporal</label><input type="text" id="contrasena" name="contrasena" required minlength="10" autocomplete="off"><span class="ayuda">Mínimo 10 caracteres con letras y números. Compártela de forma segura.</span>@include('parciales.error', ['campo' => 'contrasena'])</div>
            <div class="campo ancho">
                <span class="rotulo-campo requerido">Roles</span>
                <div class="opciones-pildora">@foreach ($roles as $r)<label title="{{ $r->descripcion }}"><input type="checkbox" name="roles[]" value="{{ $r->id }}" @checked(in_array($r->id, old('roles', [])))><span>{{ $r->nombre }}</span></label>@endforeach</div>
                @include('parciales.error', ['campo' => 'roles'])
                <div class="campo"><label for="cs-alta">Tu contraseña de seguridad</label><input type="password" id="cs-alta" name="contrasena_seguridad" autocomplete="off"><span class="ayuda">Solo se pide si asignas o retiras el rol de Coordinador.</span>@include('parciales.error', ['campo' => 'contrasena_seguridad'])</div>
            </div>
        </div>
        <hr>
        <h3>Datos personales</h3>
        <div class="campos campos-3">
            <div class="campo"><label for="nombre" class="requerido">Nombre(s)</label><input id="nombre" name="nombre" value="{{ old('nombre') }}" placeholder="Nombre(s) del colaborador" required>@include('parciales.error', ['campo' => 'nombre'])</div>
            <div class="campo"><label for="apellido_paterno" class="requerido">Apellido paterno</label><input id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno') }}" placeholder="Apellido paterno" required>@include('parciales.error', ['campo' => 'apellido_paterno'])</div>
            <div class="campo"><label for="apellido_materno">Apellido materno</label><input id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno') }}" placeholder="Apellido materno"></div>
            <div class="campo"><label for="curp">CURP</label><input id="curp" name="curp" value="{{ old('curp') }}" placeholder="18 caracteres" maxlength="18" style="text-transform:uppercase">@include('parciales.error', ['campo' => 'curp'])</div>
            <div class="campo"><label for="fecha_nacimiento">Fecha de nacimiento</label><input type="date" id="fecha_nacimiento" name="fecha_nacimiento" value="{{ old('fecha_nacimiento') }}"></div>
        </div>
    @endunless
    <div class="campos campos-3">
        <div class="campo"><label for="sexo">Sexo</label><select id="sexo" name="sexo"><option value="">—</option>@foreach (\App\Models\Paciente::SEXOS as $k => $t)<option value="{{ $k }}" @selected(old('sexo', $p?->sexo) === $k)>{{ $t }}</option>@endforeach</select></div>
        <div class="campo"><label for="telefono">Teléfono</label><input id="telefono" name="telefono" value="{{ old('telefono', $p?->telefono) }}" placeholder="10 dígitos">@include('parciales.error', ['campo' => 'telefono'])</div>
        <div class="campo"><label for="licenciatura">Licenciatura</label><input id="licenciatura" name="licenciatura" value="{{ old('licenciatura', $p?->licenciatura) }}" placeholder="Nombre de la licenciatura"></div>
        <div class="campo"><label for="matricula">Matrícula</label><input id="matricula" name="matricula" value="{{ old('matricula', $p?->matricula) }}" placeholder="Número de matrícula"></div>
        <div class="campo"><label for="semestre">Semestre</label><input type="number" min="1" max="14" id="semestre" name="semestre" value="{{ old('semestre', $p?->semestre) }}" placeholder="Ej. 4"></div>
        <div class="campo"><label for="modalidad">Modalidad</label><select id="modalidad" name="modalidad"><option value="">—</option>@foreach (\App\Models\PerfilPersonal::MODALIDADES as $k => $t)<option value="{{ $k }}" @selected(old('modalidad', $p?->modalidad) === $k)>{{ $t }}</option>@endforeach</select></div>
        <div class="campo"><label for="tipo_perfil">Tipo de perfil</label><select id="tipo_perfil" name="tipo_perfil"><option value="">—</option>@foreach (\App\Models\PerfilPersonal::TIPOS as $k => $t)<option value="{{ $k }}" @selected(old('tipo_perfil', $p?->tipo_perfil) === $k)>{{ $t }}</option>@endforeach</select></div>
        <div class="campo ancho"><label for="direccion">Dirección</label><input id="direccion" name="direccion" value="{{ old('direccion', $p?->direccion) }}" placeholder="Calle, número y colonia"></div>
        <div class="campo ancho">
            <span class="rotulo-campo">Áreas de interés</span>
            <div class="opciones-pildora">@foreach ($areas as $a)<label><input type="checkbox" name="areas[]" value="{{ $a->id }}" @checked(in_array($a->id, old('areas', $p?->areas?->pluck('id')->all() ?? [])))><span>{{ $a->nombre }}</span></label>@endforeach</div>
        </div>
        <div class="campo ancho"><label for="antecedentes">Antecedentes</label><textarea id="antecedentes" name="antecedentes" placeholder="Información profesional relevante">{{ old('antecedentes', $p?->antecedentes) }}</textarea></div>
        @unless ($usuario)
            <div class="campo ancho">
                <span class="rotulo-campo">Contactos de emergencia (opcional, hasta {{ \App\Models\ContactoEmergenciaPersonal::MAXIMO }})</span>
                <span class="ayuda">También se pueden agregar después desde la ficha del colaborador o desde su «Mi perfil».</span>
                @foreach ([0, 1, 2] as $i)
                    <details class="seccion-form" style="margin-top:10px" @if ($i === 0 || old("contactos.$i.nombre")) open @endif>
                        <summary class="btn-texto">Contacto {{ $i + 1 }}</summary>
                        <div style="margin-top:10px">@include('parciales.contacto-campos', ['prefijo' => "contactos[$i]", 'valores' => null, 'id' => "c$i", 'requerido' => false, 'mostrarPlaceholders' => true])</div>
                        @foreach (['nombre', 'parentesco', 'telefono'] as $campo)@include('parciales.error', ['campo' => "contactos.$i.$campo"])@endforeach
                    </details>
                @endforeach
            </div>
        @endunless
    </div>
    <div class="acciones fin"><button class="btn" type="submit">{{ $usuario ? 'Guardar cambios' : 'Registrar colaborador' }}</button></div>
</form>
@endsection
