const dialogo = document.getElementById('dlgPdf');
const titulo = document.getElementById('pdfTitulo');
const estado = document.getElementById('pdfEstado');
const frame = document.getElementById('pdfFrame');
const contador = document.getElementById('pdfContador');
const anterior = document.getElementById('pdfAnterior');
const siguiente = document.getElementById('pdfSiguiente');
const descargar = document.getElementById('pdfDescargar');
let blobUrl = null;

function liberarDocumento() {
    if (blobUrl) URL.revokeObjectURL(blobUrl);
    blobUrl = null;
    frame.removeAttribute('src');
    frame.hidden = true;
    anterior.disabled = true;
    siguiente.disabled = true;
    descargar.hidden = true;
    contador.textContent = '—';
}

async function abrirPdf(url) {
    liberarDocumento();
    estado.textContent = 'Cargando PDF…';
    estado.hidden = false;
    const descarga = new URL(url, window.location.href);
    descarga.searchParams.set('descargar', '1');
    descargar.href = descarga.href;
    descargar.hidden = false;

    try {
        const respuesta = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/pdf' } });
        if (!respuesta.ok) throw new Error(`El servidor respondió ${respuesta.status}`);
        const blob = await respuesta.blob();
        if (blob.type !== 'application/pdf' && !blob.type.startsWith('application/pdf')) {
            throw new Error('El archivo recibido no es un PDF');
        }
        blobUrl = URL.createObjectURL(blob);
        frame.src = blobUrl;
        frame.hidden = false;
        estado.hidden = true;
        contador.textContent = 'PDF cargado';
    } catch (error) {
        frame.hidden = true;
        estado.textContent = 'No se pudo visualizar este PDF. Usa el botón Descargar.';
        estado.hidden = false;
        console.error('Error al visualizar el PDF:', error);
    }
}

anterior.hidden = true;
siguiente.hidden = true;

document.addEventListener('click', event => {
    const enlace = event.target instanceof Element ? event.target.closest('a[data-pdf-preview]') : null;
    if (!enlace) return;

    event.preventDefault();
    titulo.textContent = enlace.dataset.pdfTitle || enlace.textContent.trim() || 'Vista previa del PDF';
    if (!dialogo.open) dialogo.showModal();
    void abrirPdf(enlace.href);
});

dialogo.addEventListener('close', () => {
    liberarDocumento();
    estado.textContent = 'Selecciona un documento PDF.';
});
