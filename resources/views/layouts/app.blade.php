<!DOCTYPE html>
<html lang="es">
<head>
    @php
        $apartadoNoDisponible = request()->routeIs(
            'bitacoras.*',
            'pacientes.seguimiento',
            'evaluaciones.*',
            'diagnosticos.*',
            'pruebas.*',
            'cuestionarios.*',
            'ajustes.plantillas.*',
        );
        if ($apartadoNoDisponible) {
            $tituloPagina = 'Apartado no disponible';
        }
    @endphp
    @include('parciales.cabeza')
    @stack('estilos')
</head>
<body class="con-marca">
@include('parciales.iconos')
<div class="pagina">
    @if ($apartadoNoDisponible)
        <x-encabezado titulo="Apartado no disponible" etiqueta="Clínica Jean Piaget" descripcion="Este apartado no está disponible desde la interfaz.">
            <a href="{{ route('panel') }}" class="btn-borde">‹ Panel</a>
        </x-encabezado>
        <section class="panel"><p>Consulta los módulos disponibles desde la navegación principal.</p></section>
    @else
        @yield('encabezado')
        @php($avisoGlobal = \App\Models\Configuracion::valor('aviso_global'))
        @if ($avisoGlobal)
            <div class="alerta alerta-info" role="status"><svg class="ico"><use href="#i-info"/></svg><div><strong>Aviso del equipo técnico:</strong> {{ $avisoGlobal }}</div></div>
        @endif
        @include('parciales.mensajes')
        @yield('contenido')
    @endif
</div>

@include('parciales.barra-rapida')

<dialog class="modal modal-pdf" id="dlgPdf" aria-labelledby="pdfTitulo">
    <div class="modal-cabecera">
        <h2 id="pdfTitulo">Vista previa del PDF</h2>
        <button class="modal-cerrar" type="button" data-cerrar-modal aria-label="Cerrar vista previa">&times;</button>
    </div>
    <div class="modal-cuerpo pdf-preview-cuerpo">
        <div class="pdf-preview-controles">
            <button class="btn-suave btn-peq" id="pdfAnterior" type="button" disabled>‹ Anterior</button>
            <span id="pdfContador" aria-live="polite">—</span>
            <button class="btn-suave btn-peq" id="pdfSiguiente" type="button" disabled>Siguiente ›</button>
        </div>
        <div class="pdf-preview-pagina" id="pdfPagina" aria-live="polite">
            <p id="pdfEstado" role="status">Selecciona un documento PDF.</p>
            <canvas id="pdfCanvas" role="img" aria-label="Página del documento PDF" hidden></canvas>
        </div>
    </div>
</dialog>

<script src="{{ asset('js/app.js') }}?v={{ config('app.version_recursos') }}"></script>
<script type="module" src="{{ asset('js/pdf-preview.js') }}?v={{ config('app.version_recursos') }}"></script>
@stack('scripts')
</body>
</html>