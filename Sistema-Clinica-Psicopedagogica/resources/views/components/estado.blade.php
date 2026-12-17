@props(['valor', 'etiquetas' => []])
<span class="estado estado-{{ $valor }}">{{ $etiquetas[$valor] ?? ucfirst(str_replace('_', ' ', $valor)) }}</span>