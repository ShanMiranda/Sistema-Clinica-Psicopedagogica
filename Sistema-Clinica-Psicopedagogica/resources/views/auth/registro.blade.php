@extends('layouts.publico', ['tituloPagina' => 'Solicitud de registro'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro">
    <header class="registro-cabecera">
        <img src="{{ asset('img/logo.jpg') }}" alt="Logotipo de la clínica">
        <div>
            <h1>Clínica Jean Piaget</h1>
            <p class="texto-suave" style="margin:0">Solicitud de ingreso para especialistas · Titular, Terapeuta o Co-terapeuta</p>
        </div>
        <div class="fecha">Fecha: <strong>{{ now()->format('d/m/Y') }}</strong><br><a href="{{ route('login') }}">Ya tengo cuenta</a></div>
    </header>

    @include('parciales.mensajes')
    @if ($errors->any())
    @endif

    <nav class="progreso" aria-label="Progreso del registro" id="progresoRegistro">
        <button type="button" data-ir="1" class="actual"><span class="num">1</span>Datos personales</button>
        <button type="button" data-ir="2"><span class="num">2</span>Información académica</button>
        <button type="button" data-ir="3"><span class="num">3</span>Áreas y trayectoria</button>
        <button type="button" data-ir="4"><span class="num">4</span>Expediente digital</button>
    </nav>

    <form method="POST" action="{{ route('registro.store') }}" enctype="multipart/form-data" class="registro-tarjeta" id="formRegistro" novalidate data-validacion-especial>
        @csrf

        {{-- Paso 1 --}}
        <section class="paso activo" data-paso="1">
            <h2>Paso 1: Datos personales y contacto</h2>
            <div class="paso-rejilla">
                <div class="foto-columna">
                    <div class="foto-carga-fila">
                        <div class="foto-carga" id="vistaFoto"><svg class="ico"><use href="#i-perfil"/></svg></div>
                        <div class="foto-carga-acciones">
                            <label for="foto" class="btn-suave foto-accion">
                                <span>Subir foto</span>
                            </label>
                            <p class="ayuda texto-suave texto-peq">Opcional · JPG o PNG · máx. 2 MB</p>
                        </div>
                    </div>
                    <input type="file" id="foto" name="foto" accept="image/jpeg,image/png" class="sr" data-vista-previa="vistaFoto">
                </div>
                <div class="campos datos-identidad">
                    <div class="campo"><label for="nombre" class="requerido">Nombre(s)</label><input id="nombre" name="nombre" value="{{ old('nombre') }}" placeholder="Escribe tus nombres" required maxlength="80">@include('parciales.error', ['campo' => 'nombre'])</div>
                    <div class="campo"><label for="apellido_paterno" class="requerido">Apellido paterno</label><input id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno') }}" placeholder="Escribe tu apellido paterno" required maxlength="80">@include('parciales.error', ['campo' => 'apellido_paterno'])</div>
                    <div class="campo"><label for="apellido_materno">Apellido materno</label><input id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno') }}" placeholder="Escribe tu apellido materno" maxlength="80"></div>
                </div>
            </div>
            <div class="campos campos-registro-restantes">
                    <div class="campo"><label for="fecha_nacimiento" class="requerido">Fecha de nacimiento</label><input type="date" id="fecha_nacimiento" name="fecha_nacimiento" value="{{ old('fecha_nacimiento') }}" required max="{{ now()->subYears(15)->toDateString() }}"><span class="ayuda">Selecciona tu fecha de nacimiento.</span>@include('parciales.error', ['campo' => 'fecha_nacimiento'])</div>
                    <div class="campo"><label for="curp" class="requerido">CURP</label><input id="curp" name="curp" value="{{ old('curp') }}" placeholder="Ingresa tu CURP de 18 caracteres" required maxlength="18" pattern="[A-Za-z]{4}[0-9]{6}[HMXhmx][A-Za-z]{5}[A-Za-z0-9][0-9]" data-entidades="{{ implode(',', array_keys(\App\Support\Curp::ENTIDADES)) }}" style="text-transform:uppercase"><span class="ayuda">Debe ser válida y coincidir con tu fecha de nacimiento y sexo.</span>@include('parciales.error', ['campo' => 'curp'])</div>
                    <div class="campo">
                        <span class="rotulo-campo requerido">Sexo</span>
                        <div class="opciones-pildora opciones-pildora-sexo">
                            @foreach (\App\Models\Paciente::SEXOS as $v => $t)
                                <label><input type="radio" name="sexo" value="{{ $v }}" @checked(old('sexo') === $v) required><span>{{ $t }}</span></label>
                            @endforeach
                        </div>
                        <span class="ayuda">Selecciona la opción que corresponda a tus datos personales.</span>
                        @include('parciales.error', ['campo' => 'sexo'])
                    </div>
                    <div class="campo"><label for="telefono" class="requerido">Celular</label><input type="tel" id="telefono" name="telefono" value="{{ old('telefono') }}" placeholder="Ej. 551234567" required pattern="[0-9]{1,9}" maxlength="9">@include('parciales.error', ['campo' => 'telefono'])</div>
                    <div class="campo ancho"><label for="correo" class="requerido">Correo</label><input type="email" id="correo" name="correo" value="{{ old('correo') }}" placeholder="nombre@ejemplo.com" required autocomplete="email"><span class="ayuda">Escribe un correo electrónico válido.</span>@include('parciales.error', ['campo' => 'correo'])</div>
                    <div class="campo ancho"><label for="direccion" class="requerido">Dirección</label><input id="direccion" name="direccion" value="{{ old('direccion') }}" placeholder="Calle, número, colonia y municipio" required maxlength="500">@include('parciales.error', ['campo' => 'direccion'])</div>
                    <div class="campo"><label for="contrasena" class="requerido">Contraseña</label><input type="password" id="contrasena" name="contrasena" placeholder="Crea una contraseña" required minlength="10" autocomplete="new-password"><span class="ayuda">Mínimo 10 caracteres con letras y números.</span><span class="ayuda">Recomendación: Guarda bien esta contraseña.</span>@include('parciales.error', ['campo' => 'contrasena'])</div>
                    <div class="campo"><label for="contrasena_confirmation" class="requerido">Confirmar contraseña</label><input type="password" id="contrasena_confirmation" name="contrasena_confirmation" placeholder="Repite tu contraseña" required autocomplete="new-password"><span class="ayuda">Debe coincidir con la contraseña ingresada.</span></div>

                    <p class="subtitulo-seccion campo ancho">Contactos de emergencia</p>
                    <div class="campo ancho">
                        @include('parciales.contacto-campos', ['prefijo' => 'contactos[0]', 'valores' => null, 'id' => 'c0', 'requerido' => true, 'mostrarPlaceholders' => true])
                        @include('parciales.error', ['campo' => 'contactos.0.nombre'])@include('parciales.error', ['campo' => 'contactos.0.telefono'])@include('parciales.error', ['campo' => 'contactos'])
                        @foreach ([1, 2] as $i)
                            <details class="seccion-form" style="margin-top:10px" @if (old("contactos.$i.nombre")) open @endif>
                                <summary class="btn-texto">Agregar {{ $i === 1 ? 'un segundo' : 'un tercer' }} contacto (opcional)</summary>
                                <div style="margin-top:10px">@include('parciales.contacto-campos', ['prefijo' => "contactos[$i]", 'valores' => null, 'id' => "c$i", 'requerido' => false, 'mostrarPlaceholders' => true])</div>
                                @include('parciales.error', ['campo' => "contactos.$i.telefono"])@include('parciales.error', ['campo' => "contactos.$i.parentesco"])
                            </details>
                        @endforeach
                    </div>
            </div>
        </section>

        {{-- Paso 2 --}}
        <section class="paso" data-paso="2">
            <h2>Paso 2: Información académica y modalidad</h2>
            <div class="campos">
                <div class="campo ancho">
                    <span class="rotulo-campo requerido">Puesto que solicitas</span>
                    <div class="opciones-pildora">
                        @foreach ($roles as $r)
                            <label title="{{ $r->descripcion }}"><input type="radio" name="rol_solicitado" value="{{ $r->clave }}" @checked(old('rol_solicitado', 'terapeuta') === $r->clave) required><span>{{ $r->nombre }}</span></label>
                        @endforeach
                    </div>
                    <span class="ayuda">Selecciona el puesto que solicitas. La coordinación confirmará los roles definitivos al aprobar tu solicitud.</span>
                </div>
                <div class="campo"><label for="licenciatura" class="requerido">Licenciatura</label><input id="licenciatura" name="licenciatura" value="{{ old('licenciatura') }}" placeholder="Nombre de tu licenciatura" required maxlength="120">@include('parciales.error', ['campo' => 'licenciatura'])</div>
                <div class="campo"><label for="matricula" class="requerido">Matrícula</label><input id="matricula" name="matricula" value="{{ old('matricula') }}" placeholder="Ej. MAT2026001" required maxlength="20" pattern="[A-Za-z0-9]{1,20}" title="Solo letras y números, máximo 20 caracteres">@include('parciales.error', ['campo' => 'matricula'])</div>
                <div class="campo"><label for="situacion_academica" class="requerido">Situación académica</label><select id="situacion_academica" name="situacion_academica" required>
                    <option value="">Selecciona una opción</option>
                    <option value="cursando" @selected(old('situacion_academica') === 'cursando')>Cursando</option>
                    <option value="egresado" @selected(old('situacion_academica') === 'egresado')>Egresado</option>
                </select>@include('parciales.error', ['campo' => 'situacion_academica'])</div>
                <div class="campo"><label for="semestre" id="rotuloSemestre" class="requerido">Semestre</label><select id="semestre" name="semestre" required>
                    <option value="">Selecciona tu semestre</option>
                    @for ($semestre = 1; $semestre <= 8; $semestre++)
                        <option value="{{ $semestre }}" @selected((string) old('semestre') === (string) $semestre)>{{ $semestre }}</option>
                    @endfor
                </select><span class="ayuda">Selecciona del 1 al 8 si estás cursando; si eres egresado, este campo se deshabilita.</span>@include('parciales.error', ['campo' => 'semestre'])</div>
                <div class="campo">
                    <span class="rotulo-campo requerido">Modalidad</span>
                    <div class="opciones-pildora">
                        @foreach (\App\Models\PerfilPersonal::MODALIDADES as $v => $t)
                            <label><input type="radio" name="modalidad" value="{{ $v }}" @checked(old('modalidad') === $v) required><span>{{ $t }}</span></label>
                        @endforeach
                    </div>
                    <span class="ayuda">Selecciona la modalidad en la que puedes colaborar.</span>
                </div>
                <div class="campo ancho">
                    <span class="rotulo-campo requerido">Tipo de perfil</span>
                    <div class="opciones-pildora">
                        @foreach (\App\Models\PerfilPersonal::TIPOS as $v => $t)
                            <label><input type="radio" name="tipo_perfil" value="{{ $v }}" @checked(old('tipo_perfil') === $v) required><span>{{ $t }}</span></label>
                        @endforeach
                    </div>
                    <span class="ayuda">Indica si eres profesional o practicante. Al elegir Egresado se selecciona Profesional automáticamente.</span>
                </div>
            </div>
        </section>

        {{-- Paso 3 --}}
        <section class="paso" data-paso="3">
            <h2>Paso 3: Áreas de interés y trayectoria</h2>
            <div class="campos">
                <div class="campo ancho">
                    <span class="rotulo-campo requerido">Áreas de interés</span>
                    <div class="opciones-pildora" data-grupo-requerido="areas">
                        @foreach ($areas as $a)
                            <label><input type="checkbox" name="areas[]" value="{{ $a->id }}" @checked(in_array($a->id, old('areas', [])))><span>{{ $a->nombre }}</span></label>
                        @endforeach
                    </div>
                    <span class="ayuda">Selecciona una o más áreas relacionadas con tu experiencia.</span>
                    @include('parciales.error', ['campo' => 'areas'])
                </div>
                <div class="campo ancho"><label for="antecedentes">Antecedentes y trayectoria profesional</label><textarea id="antecedentes" name="antecedentes" placeholder="Describe tu experiencia y trayectoria profesional" maxlength="3000">{{ old('antecedentes') }}</textarea></div>
                <div class="campo ancho">
                    <span class="rotulo-campo">Cursos</span>
                    <div class="tabla-contenedor">
                        <table class="tabla cursos-tabla">
                            <thead><tr><th>Curso</th><th>Institución</th><th>Fecha de conclusión</th></tr></thead>
                            <tbody>
                            @for ($i = 0; $i < 4; $i++)
                                <tr>
                                    <td><input name="cursos[{{ $i }}][nombre]" value="{{ old("cursos.$i.nombre") }}" placeholder="Nombre del curso" maxlength="160" aria-label="Nombre del curso {{ $i + 1 }}"></td>
                                    <td><input name="cursos[{{ $i }}][institucion]" value="{{ old("cursos.$i.institucion") }}" placeholder="Institución" maxlength="160" aria-label="Institución del curso {{ $i + 1 }}"></td>
                                    <td><input type="date" name="cursos[{{ $i }}][fecha_conclusion]" value="{{ old("cursos.$i.fecha_conclusion") }}" aria-label="Fecha del curso {{ $i + 1 }}"></td>
                                </tr>
                            @endfor
                            </tbody>
                        </table>
                    </div>
                    <span class="ayuda">Las constancias que adjuntes en el paso 4 se vinculan en el mismo orden con estos cursos.</span>
                </div>
            </div>
        </section>

        {{-- Paso 4 --}}
        <section class="paso" data-paso="4">
            <h2>Paso 4: Expediente digital y carga de PDFs</h2>
            <p class="texto-suave">Todos los documentos son obligatorios, en formato PDF y de máximo 5 MB cada uno. Solo la coordinación podrá consultarlos.</p>
            <div class="documentos-lista">
                @foreach (config('clinica.documentos_requeridos') as $tipo => $nombre)
                    <div class="documento-carga" data-documento>
                        <label for="doc_{{ $tipo }}" class="rotulo-campo requerido">{{ $nombre }}</label>
                        @php($guardados = $conservados[$tipo] ?? [])
                        @if ($tipo === 'constancia_curso')
                            <input type="file" id="doc_{{ $tipo }}" name="documentos[constancia_curso][]" accept="application/pdf" multiple @required(! $guardados)>
                            <span class="ayuda texto-peq">Puedes seleccionar varios archivos.</span>
                        @else
                            <input type="file" id="doc_{{ $tipo }}" name="documentos[{{ $tipo }}]" accept="application/pdf" @required(! $guardados)>
                        @endif
                        @if ($guardados)
                            <span class="ayuda texto-peq">Conservado de tu envío anterior: <strong>{{ implode(', ', $guardados) }}</strong>. No necesitas adjuntarlo otra vez; si eliges otro archivo, {{ $tipo === 'constancia_curso' ? 'se agregará a los conservados' : 'reemplazará al conservado' }}.</span>
                            @if ($tipo === 'constancia_curso')<label class="casilla texto-peq"><input type="checkbox" name="descartar_constancias" value="1"> Descartar las constancias conservadas</label>@endif
                        @endif
                        @include('parciales.error', ['campo' => "documentos.$tipo"])
                    </div>
                @endforeach
            </div>
            <label class="casilla" style="margin-top:20px">
                <input type="checkbox" name="aviso_privacidad" value="1" required @checked(old('aviso_privacidad'))>
                <span>Autorizo a la Clínica Jean Piaget a usar mis datos personales y documentos exclusivamente para evaluar mi solicitud y administrar mi expediente como colaborador.</span>
            </label>
            @include('parciales.error', ['campo' => 'aviso_privacidad'])
        </section>

        <div class="registro-pie">
            <button type="button" class="btn-borde" id="pasoAnterior" disabled>‹ Anterior</button>
            <button type="button" class="btn" id="pasoSiguiente">Continuar al paso 2</button>
            <button type="submit" class="btn oculto" id="enviarRegistro">Enviar solicitud</button>
        </div>
    </form>
</main>
@endsection

@push('scripts')
<script src="{{ asset('js/registro.js') }}?v={{ config('app.version_recursos') }}"></script>
@endpush
