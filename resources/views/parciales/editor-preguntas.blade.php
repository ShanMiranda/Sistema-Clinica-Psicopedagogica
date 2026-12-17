{{-- Formulario para agregar preguntas del cuestionario inicial o de un instrumento de evaluación. $accion = URL, $tipos, $conSeccion --}}
<form method="POST" action="{{ $accion }}" class="seccion-form formulario">
    @csrf
    <h3>Agregar pregunta</h3>
    <div class="campos">
        @if ($conSeccion ?? false)<div class="campo"><label for="seccion">Sección (opcional)</label><input id="seccion" name="seccion" maxlength="120" value="{{ old('seccion') }}"></div>@endif
        <div class="campo"><label for="tipo_respuesta" class="requerido">Tipo de respuesta</label><select id="tipo_respuesta" name="tipo_respuesta" required>@foreach ($tipos as $k => $t)<option value="{{ $k }}" @selected(old('tipo_respuesta') === $k)>{{ $t }}</option>@endforeach</select></div>
        <div class="campo ancho"><label for="enunciado" class="requerido">Pregunta</label><textarea id="enunciado" name="enunciado" required style="min-height:70px">{{ old('enunciado') }}</textarea>@include('parciales.error', ['campo' => 'enunciado'])</div>
        @if ($conSeccion ?? false)<div class="campo ancho"><label for="ayuda">Texto de ayuda (opcional)</label><input id="ayuda" name="ayuda" maxlength="1000" value="{{ old('ayuda') }}"></div>@endif
        <div class="campo ancho"><label for="opciones">Opciones (una por línea; solo para opción única o múltiple)</label><textarea id="opciones" name="opciones" style="min-height:80px">{{ old('opciones') }}</textarea>@include('parciales.error', ['campo' => 'opciones'])</div>
    </div>
    <label class="casilla"><input type="checkbox" name="obligatoria" value="1"><span>Respuesta obligatoria para completar</span></label>
    <div><button class="btn-suave" type="submit">Agregar pregunta</button></div>
</form>