const dialogo = document.getElementById('dlgPdf');
const titulo = document.getElementById('pdfTitulo');
const estado = document.getElementById('pdfEstado');
const frame = document.getElementById('pdfFrame');
const contador = document.getElementById('pdfContador');
const anterior = document.getElementById('pdfAnterior');
const siguiente = document.getElementById('pdfSiguiente');
const descargar = document.getElementById('pdfDescargar');

function liberarDocumento() {
    frame.removeAttribute('src');
    frame.hidden = true;
    anterior.disabled = true;
    siguiente.disabled = true;
    descargar.hidden = true;
    contador.textContent = '—';
}

function abrirPdf(url) {
    liberarDocumento();
    estado.textContent = 'Cargando PDF…';
    estado.hidden = false;
    const descarga = new URL(url, window.location.href);
    descarga.searchParams.set('descargar', '1');
    descargar.href = descarga.href;
    descargar.hidden = false;
    frame.hidden = false;
    frame.src = url;
}

frame.addEventListener('load', () => {
    if (frame.hidden) return;
    estado.hidden = true;
    contador.textContent = 'PDF cargado';
});

anterior.hidden = true;
siguiente.hidden = true;

document.addEventListener('click', event => {
    const enlace = event.target instanceof Element ? event.target.closest('a[data-pdf-preview]') : null;
    if (!enlace) return;

    event.preventDefault();
    titulo.textContent = enlace.dataset.pdfTitle || enlace.textContent.trim() || 'Vista previa del PDF';
    if (!dialogo.open) dialogo.showModal();
    abrirPdf(enlace.href);
});

dialogo.addEventListener('close', () => {
    liberarDocumento();
    estado.textContent = 'Selecciona un documento PDF.';
});
