const dialogo = document.getElementById('dlgPdf');
const titulo = document.getElementById('pdfTitulo');
const estado = document.getElementById('pdfEstado');
const canvas = document.getElementById('pdfCanvas');
const pagina = document.getElementById('pdfPagina');
const contador = document.getElementById('pdfContador');
const anterior = document.getElementById('pdfAnterior');
const siguiente = document.getElementById('pdfSiguiente');

const raizPdfJs = new URL('./vendor/pdfjs/6.5.438/', import.meta.url);
let pdfjsPromise = null;
let tareaCarga = null;
let documentoPdf = null;
let tareaRender = null;
let numeroPagina = 1;
let secuenciaCarga = 0;
let temporizadorResize = null;

function cargarPdfJs() {
    if (!pdfjsPromise) {
        pdfjsPromise = import('./vendor/pdfjs/6.5.438/legacy/build/pdf.mjs').then(pdfjs => {
            pdfjs.GlobalWorkerOptions.workerSrc = new URL('legacy/build/pdf.worker.mjs', raizPdfJs).href;

            return pdfjs;
        }).catch(error => {
            pdfjsPromise = null;
            throw error;
        });
    }

    return pdfjsPromise;
}

function cancelarRender() {
    if (tareaRender) {
        tareaRender.cancel();
        tareaRender = null;
    }
}

function liberarDocumento() {
    secuenciaCarga++;
    cancelarRender();

    if (tareaCarga) {
        const tarea = tareaCarga;
        tareaCarga = null;
        tarea.destroy().catch(error => console.error('No se pudo liberar la carga del PDF.', error));
    }

    documentoPdf = null;

    canvas.width = 0;
    canvas.height = 0;
    canvas.hidden = true;
    anterior.disabled = true;
    siguiente.disabled = true;
    contador.textContent = '—';
}

function actualizarControles() {
    contador.textContent = `${numeroPagina} / ${documentoPdf.numPages}`;
    anterior.disabled = numeroPagina <= 1;
    siguiente.disabled = numeroPagina >= documentoPdf.numPages;
}

function mostrarError(error) {
    if (!dialogo.open) return;
    estado.textContent = 'No se pudo visualizar este PDF. Cierra la vista e intenta descargarlo.';
    estado.hidden = false;
    canvas.hidden = true;
    anterior.disabled = true;
    siguiente.disabled = true;
    console.error('Error al visualizar el PDF:', error);
}

async function dibujarPagina(secuencia) {
    const documento = documentoPdf;
    const numero = numeroPagina;
    if (!documento) return;

    cancelarRender();
    estado.textContent = `Cargando página ${numero}…`;
    estado.hidden = false;
    canvas.hidden = true;

    const paginaPdf = await documento.getPage(numero);
    if (secuencia !== secuenciaCarga || documento !== documentoPdf || numero !== numeroPagina) return;

    const viewportBase = paginaPdf.getViewport({ scale: 1 });
    const anchoDisponible = Math.max(100, pagina.clientWidth - 24);
    const escala = Math.min(anchoDisponible / viewportBase.width, 2);
    const viewport = paginaPdf.getViewport({ scale: escala });
    const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
    const contexto = canvas.getContext('2d', { alpha: false });

    if (!contexto) {
        throw new Error('No se pudo preparar el lienzo para mostrar el PDF.');
    }

    canvas.width = Math.ceil(viewport.width * pixelRatio);
    canvas.height = Math.ceil(viewport.height * pixelRatio);
    canvas.style.width = `${Math.floor(viewport.width)}px`;
    canvas.style.height = `${Math.floor(viewport.height)}px`;

    const opcionesRender = { canvasContext: contexto, viewport };
    if (pixelRatio !== 1) opcionesRender.transform = [pixelRatio, 0, 0, pixelRatio, 0, 0];

    const render = paginaPdf.render(opcionesRender);
    tareaRender = render;

    try {
        await render.promise;
    } catch (error) {
        if (error.name === 'RenderingCancelledException') return;
        throw error;
    } finally {
        if (tareaRender === render) tareaRender = null;
    }

    if (secuencia !== secuenciaCarga || documento !== documentoPdf || numero !== numeroPagina) return;
    estado.hidden = true;
    canvas.hidden = false;
}

async function abrirPdf(url) {
    liberarDocumento();
    const secuencia = secuenciaCarga;
    estado.textContent = 'Cargando PDF…';
    estado.hidden = false;

    try {
        const pdfjs = await cargarPdfJs();
        if (secuencia !== secuenciaCarga) return;

        const tarea = pdfjs.getDocument({
            url,
            cMapUrl: new URL('cmaps/', raizPdfJs).href,
            cMapPacked: true,
            iccUrl: new URL('iccs/', raizPdfJs).href,
            standardFontDataUrl: new URL('standard_fonts/', raizPdfJs).href,
            wasmUrl: new URL('wasm/', raizPdfJs).href,
            isEvalSupported: false,
            disableRange: true,
            disableStream: true,
        });
        tareaCarga = tarea;
        const documento = await tarea.promise;
        if (secuencia !== secuenciaCarga) return;
        documentoPdf = documento;

        numeroPagina = 1;
        actualizarControles();
        await dibujarPagina(secuencia);
    } catch (error) {
        if (secuencia === secuenciaCarga) mostrarError(error);
    }
}

function cambiarPagina(cambio) {
    if (!documentoPdf) return;
    numeroPagina = Math.max(1, Math.min(documentoPdf.numPages, numeroPagina + cambio));
    actualizarControles();
    const secuencia = secuenciaCarga;
    dibujarPagina(secuencia).catch(error => {
        if (secuencia === secuenciaCarga) mostrarError(error);
    });
}

document.addEventListener('click', event => {
    const enlace = event.target instanceof Element ? event.target.closest('a[data-pdf-preview]') : null;
    if (!enlace) return;

    event.preventDefault();
    titulo.textContent = enlace.dataset.pdfTitle || enlace.textContent.trim() || 'Vista previa del PDF';
    if (!dialogo.open) dialogo.showModal();
    void abrirPdf(enlace.href);
});

anterior.addEventListener('click', () => cambiarPagina(-1));
siguiente.addEventListener('click', () => cambiarPagina(1));

dialogo.addEventListener('close', () => {
    liberarDocumento();
    estado.textContent = 'Selecciona un documento PDF.';
});

window.addEventListener('resize', () => {
    if (!dialogo.open || !documentoPdf) return;
    window.clearTimeout(temporizadorResize);
    temporizadorResize = window.setTimeout(() => {
        const secuencia = secuenciaCarga;
        dibujarPagina(secuencia).catch(error => {
            if (secuencia === secuenciaCarga) mostrarError(error);
        });
    }, 120);
});
