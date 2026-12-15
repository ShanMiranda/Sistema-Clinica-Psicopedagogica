{{-- Campos de un contacto de emergencia.
     $prefijo: nombre base de los campos ('' o 'contactos[1]'); $valores: contacto existente o null; $id: sufijo único para los id.
     $requerido: si el contacto es obligatorio (en el registro, solo el primero). --}}
@php($n = fn ($campo) => $prefijo === '' ? $campo : "{$prefijo}[{$campo}]")
{{-- En formularios sueltos (prefijo vacío) varios formularios comparten nombres: solo se recupera old() del que se envió. --}}
@php($deEste = $prefijo !== '' || old('_form') === $id)
@php($old = fn ($campo) => $deEste ? old($prefijo === '' ? $campo : str_replace(['[', ']'], ['.', ''], $prefijo).'.'.$campo, $valores?->{$campo}) : $valores?->{$campo})
@php($req = $requerido ?? true)
@php($mostrarPlaceholders = $mostrarPlaceholders ?? false)
@if ($prefijo === '')<input type="hidden" name="_form" value="{{ $id }}">@endif
<div class="campos">
    <div class="campo"><label for="{{ $id }}_nombre" @class(['requerido' => $req])>Nombre</label><input id="{{ $id }}_nombre" name="{{ $n('nombre') }}" value="{{ $old('nombre') }}" maxlength="80" @if($mostrarPlaceholders) placeholder="Nombre del contacto" @endif @required($req)></div>
    <div class="campo"><label for="{{ $id }}_paterno">Apellido paterno</label><input id="{{ $id }}_paterno" name="{{ $n('apellido_paterno') }}" value="{{ $old('apellido_paterno') }}" maxlength="80" @if($mostrarPlaceholders) placeholder="Apellido paterno" @endif></div>
    <div class="campo"><label for="{{ $id }}_materno">Apellido materno</label><input id="{{ $id }}_materno" name="{{ $n('apellido_materno') }}" value="{{ $old('apellido_materno') }}" maxlength="80" @if($mostrarPlaceholders) placeholder="Apellido materno" @endif></div>
    <div class="campo"><label for="{{ $id }}_parentesco" @class(['requerido' => $req])>Parentesco o relación</label><input id="{{ $id }}_parentesco" name="{{ $n('parentesco') }}" value="{{ $old('parentesco') }}" maxlength="40" @if($mostrarPlaceholders) placeholder="Ej. Madre, padre o pareja" @endif @required($req)></div>
    <div class="campo"><label for="{{ $id }}_telefono" @class(['requerido' => $req])>Teléfono</label><input type="tel" id="{{ $id }}_telefono" name="{{ $n('telefono') }}" value="{{ $old('telefono') }}" pattern="[0-9 +\(\)\-]{8,20}" @if($mostrarPlaceholders) placeholder="Teléfono de contacto" @endif @required($req)></div>
</div>
@if ($prefijo === '' && $deEste)
    @foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'parentesco', 'telefono'] as $campo)@include('parciales.error', ['campo' => $campo])@endforeach
@endif