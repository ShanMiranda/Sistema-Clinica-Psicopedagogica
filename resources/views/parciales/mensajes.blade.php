@if (session('exito'))
    <div class="alerta alerta-exito" role="status"><svg class="ico"><use href="#i-check"/></svg><div>{{ session('exito') }}</div><button type="button" class="cerrar" data-cerrar-alerta aria-label="Cerrar">&times;</button></div>
@endif
@if (session('aviso'))
    <div class="alerta alerta-aviso" role="status"><svg class="ico"><use href="#i-alerta"/></svg><div>{{ session('aviso') }}</div><button type="button" class="cerrar" data-cerrar-alerta aria-label="Cerrar">&times;</button></div>
@endif
@if (session('error'))
    <div class="alerta alerta-error" role="alert"><svg class="ico"><use href="#i-alerta"/></svg><div>{{ session('error') }}</div><button type="button" class="cerrar" data-cerrar-alerta aria-label="Cerrar">&times;</button></div>
@endif
@if ($errors->any())
    <div class="alerta alerta-error" role="alert" data-resumen-validacion>
        <svg class="ico"><use href="#i-alerta"/></svg>
        <div>
            <strong>Revisa la información capturada:</strong>
            <ul>
                @foreach ($errors->messages() as $campo => $mensajes)
                    @foreach ($mensajes as $e)<li data-validacion-campo="{{ $campo }}">{{ $e }}</li>@endforeach
                @endforeach
            </ul>
        </div>
    </div>
@endif