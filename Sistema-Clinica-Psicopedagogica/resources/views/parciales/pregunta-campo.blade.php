{{-- Campo dinámico para una pregunta configurable. $p = pregunta, $valor = respuesta previa, $soloLectura --}}
@php($nombre = "respuestas[{$p->id}]")
@php($id = 'preg_'.$p->id)
<div class="campo ancho">
    <label for="{{ $id }}" @class(['requerido' => $p->obligatoria])>{{ $p->posicion }}. {{ $p->enunciado }}</label>
    @if ($p->ayuda ?? null)<span class="ayuda">{{ $p->ayuda }}</span>@endif
    @switch($p->tipo_respuesta)
        @case('texto_largo')<textarea id="{{ $id }}" name="{{ $nombre }}" @disabled($soloLectura ?? false)>{{ $valor }}</textarea>@break
        @case('numero')<input type="number" step="any" id="{{ $id }}" name="{{ $nombre }}" value="{{ $valor }}" @disabled($soloLectura ?? false)>@break
        @case('fecha')<input type="date" id="{{ $id }}" name="{{ $nombre }}" value="{{ $valor }}" @disabled($soloLectura ?? false)>@break
        @case('si_no')
            <div class="opciones-pildora">
                <label><input type="radio" name="{{ $nombre }}" value="si" @checked($valor === 'si') @disabled($soloLectura ?? false)><span>Sí</span></label>
                <label><input type="radio" name="{{ $nombre }}" value="no" @checked($valor === 'no') @disabled($soloLectura ?? false)><span>No</span></label>
            </div>@break
        @case('opcion_unica')
            <div class="opciones-pildora">@foreach ($p->opciones ?? [] as $o)<label><input type="radio" name="{{ $nombre }}" value="{{ $o }}" @checked($valor === $o) @disabled($soloLectura ?? false)><span>{{ $o }}</span></label>@endforeach</div>@break
        @case('opcion_multiple')
            <div class="opciones-pildora">@foreach ($p->opciones ?? [] as $o)<label><input type="checkbox" name="{{ $nombre }}[]" value="{{ $o }}" @checked(in_array($o, (array) $valor)) @disabled($soloLectura ?? false)><span>{{ $o }}</span></label>@endforeach</div>@break
        @default<input id="{{ $id }}" name="{{ $nombre }}" value="{{ $valor }}" maxlength="500" @disabled($soloLectura ?? false)>
    @endswitch
    @include('parciales.error', ['campo' => "respuestas.{$p->id}"])
</div>