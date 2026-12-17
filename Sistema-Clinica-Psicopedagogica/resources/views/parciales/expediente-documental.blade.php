{{-- Situación de los documentos obligatorios de un colaborador.
     $perfil: PerfilPersonal. Lo usan la ficha del personal (coordinación) y «Mi perfil» (el propio colaborador). --}}
@php($expediente = $perfil->expedienteDocumental())
@php($pendientes = collect($expediente)->where('estado', '!=', 'aprobado')->count())
<p class="texto-peq">
    @if ($pendientes === 0)
        <span class="estado estado-aprobado">Expediente completo</span>
    @else
        <span class="estado estado-faltante">{{ $pendientes }} {{ $pendientes === 1 ? 'documento pendiente' : 'documentos pendientes' }}</span>
    @endif
</p>
<ul class="lista-limpia lista-items">
    @foreach ($expediente as $tipo => $e)
        <li>
            <span><strong>{{ $e['etiqueta'] }}</strong>
                @if ($e['estado'] === 'rechazado' && $e['documento']?->motivo_rechazo)<br><span class="texto-suave texto-peq">Motivo del rechazo: {{ $e['documento']->motivo_rechazo }}</span>@endif
            </span>
            <x-estado :valor="$e['estado']" :etiquetas="\App\Models\DocumentoPersonal::ESTADOS_REVISION + ['faltante' => 'Falta']" />
        </li>
    @endforeach
</ul>