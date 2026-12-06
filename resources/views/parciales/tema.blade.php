@php
    $clavePaleta = auth()->user()?->color_tema ?? 'morado';
    $p = config('clinica.paletas.'.$clavePaleta) ?? config('clinica.paletas.morado');
@endphp
<style>:root{--primario:{{ $p[0] }};--primario-hover:{{ $p[1] }};--secundario:{{ $p[2] }};--acento:{{ $p[3] }};--fondo:{{ $p[4] }};--borde:{{ $p[5] }};}</style>