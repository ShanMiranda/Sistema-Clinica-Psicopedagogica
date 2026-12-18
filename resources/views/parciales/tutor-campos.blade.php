{{-- Campos de un tutor. $n = índice, $t = datos previos (array) --}}
<div @class(['seccion-form', 'tutor-vinculado' => ! empty($t['tutor_id'])]) data-tutor>
    <div class="acciones" style="justify-content:space-between;margin-bottom:10px">
        <h3 style="margin:0">Tutor o contacto responsable <span data-numero>{{ is_numeric($n) ? $n + 1 : '' }}</span></h3>
        <button type="button" class="btn-texto" data-quitar-tutor>Quitar</button>
    </div>
    {{-- H-06: elegir un tutor ya registrado (p. ej. de un hermano) en lugar de capturarlo de nuevo --}}
    <div class="buscador-tutor" data-buscador-tutor>
        <input type="hidden" name="tutores[{{ $n }}][tutor_id]" value="{{ $t['tutor_id'] ?? '' }}" data-tutor-id>
        <div class="campo buscar"><label>¿Ya está registrado? Búscalo por nombre o teléfono</label>
            <input type="search" data-buscar-tutor data-url="{{ route('tutores.buscar') }}" placeholder="Ej. García o 5512…" autocomplete="off"></div>
        <ul data-resultados-tutor></ul>
        <div class="vinculo"><span class="pildora">Tutor registrado</span><strong data-tutor-elegido>@if (! empty($t['tutor_id'])){{ \App\Models\Tutor::visiblesPara(auth()->user())->find($t['tutor_id'])?->nombre_completo }}@endif</strong><button type="button" class="btn-texto" data-quitar-vinculo>Capturar otro</button></div>
    </div>
    <div class="campos campos-3">
        <div class="campo" data-datos-tutor><label class="requerido">Nombre(s)</label><input name="tutores[{{ $n }}][nombre]" value="{{ $t['nombre'] ?? '' }}" placeholder="Nombre(s) del tutor" maxlength="80"></div>
        <div class="campo" data-datos-tutor><label class="requerido">Apellido paterno</label><input name="tutores[{{ $n }}][apellido_paterno]" value="{{ $t['apellido_paterno'] ?? '' }}" placeholder="Apellido paterno" maxlength="80"></div>
        <div class="campo" data-datos-tutor><label>Apellido materno</label><input name="tutores[{{ $n }}][apellido_materno]" value="{{ $t['apellido_materno'] ?? '' }}" placeholder="Apellido materno" maxlength="80"></div>
        <div class="campo"><label class="requerido">Parentesco</label><input name="tutores[{{ $n }}][parentesco]" value="{{ $t['parentesco'] ?? '' }}" placeholder="Ej. Madre o tutor legal" list="parentescos" maxlength="40"></div>
        <div class="campo" data-datos-tutor><label class="requerido">Teléfono celular</label><input type="tel" name="tutores[{{ $n }}][telefono_celular]" value="{{ $t['telefono_celular'] ?? '' }}" placeholder="10 dígitos"></div>
        <div class="campo" data-datos-tutor><label>Teléfono de casa</label><input type="tel" name="tutores[{{ $n }}][telefono_casa]" value="{{ $t['telefono_casa'] ?? '' }}" placeholder="10 dígitos"></div>
        <div class="campo" data-datos-tutor><label>Correo electrónico</label><input type="email" name="tutores[{{ $n }}][correo]" value="{{ $t['correo'] ?? '' }}" placeholder="correo@ejemplo.com"></div>
        <div class="campo" data-datos-tutor><label>Dirección</label><input name="tutores[{{ $n }}][direccion]" value="{{ $t['direccion'] ?? '' }}" placeholder="Calle, número y colonia"></div>
        <div class="campo" data-datos-tutor><label>Contacto adicional</label><input name="tutores[{{ $n }}][contacto_adicional]" value="{{ $t['contacto_adicional'] ?? '' }}" placeholder="Nombre y teléfono alternativo"></div>
    </div>
    <div class="acciones" style="margin-top:10px">
        <label class="casilla"><input type="radio" name="tutor_principal" value="{{ $n }}" data-principal @checked(! empty($t['es_principal']) || ($n === 0 && empty($t)))><span>Tutor principal</span></label>
        <input type="hidden" name="tutores[{{ $n }}][es_principal]" value="{{ ! empty($t['es_principal']) || ($n === 0 && empty($t)) ? 1 : 0 }}" data-principal-valor>
        <label class="casilla"><input type="hidden" name="tutores[{{ $n }}][es_contacto_emergencia]" value="0"><input type="checkbox" name="tutores[{{ $n }}][es_contacto_emergencia]" value="1" @checked($t['es_contacto_emergencia'] ?? true)><span>Contacto de emergencia</span></label>
    </div>
</div>