{{-- Contactos de emergencia de un colaborador (1 a 3), editables por él mismo o por la coordinación.
     $usuario: Usuario dueño de los contactos. --}}
@php($contactos = $usuario->perfil?->contactosEmergencia ?? collect())
@php($maximo = \App\Models\ContactoEmergenciaPersonal::MAXIMO)
<section class="panel" id="contactos">
    <div class="panel-cabecera"><div><p class="etiqueta">Emergencias</p><h2>Contactos de emergencia</h2><p>De 1 a {{ $maximo }} personas a quienes avisar en caso de emergencia.</p></div>
        <span class="pildora">{{ $contactos->count() }} de {{ $maximo }}</span></div>
    @include('parciales.error', ['campo' => 'contacto'])
    @forelse ($contactos as $c)
        <details class="seccion-form" style="margin-bottom:10px" @if (old('_form') === 'c'.$c->id) open @endif>
            <summary><strong>{{ $c->nombre_completo }}</strong> <span class="texto-suave">· {{ $c->parentesco }} · {{ $c->telefono }}</span></summary>
            <form method="POST" action="{{ route('contactos.update', $c) }}" class="formulario" style="margin-top:12px">
                @csrf @method('PUT')
                @include('parciales.contacto-campos', ['prefijo' => '', 'valores' => $c, 'id' => 'c'.$c->id, 'mostrarPlaceholders' => true])
                <div class="acciones"><button class="btn-suave btn-peq" type="submit">Guardar cambios</button></div>
            </form>
            @if ($contactos->count() > 1)
                <form method="POST" action="{{ route('contactos.destroy', $c) }}" data-confirmar="¿Eliminar a {{ $c->nombre_completo }} de los contactos de emergencia?" style="margin-top:8px">
                    @csrf @method('DELETE')<button class="btn-texto" type="submit">Eliminar contacto</button>
                </form>
            @endif
        </details>
    @empty
        <p class="texto-suave">No hay contactos de emergencia registrados.</p>
    @endforelse
    @if ($contactos->count() < $maximo && $usuario->perfil)
        <details class="seccion-form" @if ($contactos->isEmpty() || old('_form') === 'nuevo') open @endif>
            <summary class="btn-texto">Agregar contacto de emergencia</summary>
            <form method="POST" action="{{ route('contactos.store', $usuario) }}" class="formulario" style="margin-top:12px">
                @csrf
                @include('parciales.contacto-campos', ['prefijo' => '', 'valores' => null, 'id' => 'nuevo', 'mostrarPlaceholders' => true])
                <div class="acciones"><button class="btn-suave btn-peq" type="submit">Agregar contacto</button></div>
            </form>
        </details>
    @endif
</section>