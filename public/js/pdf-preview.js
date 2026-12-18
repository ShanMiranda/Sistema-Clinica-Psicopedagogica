const dialogo = document.getElementById('dlgPdf');
const titulo = document.getElementById('pdfTitulo');
const marco = document.getElementById('pdfMarco');
const descarga = document.getElementById('pdfDescargar');

document.addEventListener('click', event => {
    const enlace = event.target instanceof Element ? event.target.closest('a[data-pdf-preview]') : null;
    if (!enlace) return;

    const url = new URL(enlace.href, window.location.href);
    if (url.origin !== window.location.origin) return;

    event.preventDefault();
    titulo.textContent = enlace.dataset.pdfTitle || enlace.textContent.trim() || 'Vista previa del PDF';
    url.searchParams.delete('descargar');
    marco.src = url.href;

    const urlDescarga = new URL(url);
    urlDescarga.searchParams.set('descargar', '1');
    descarga.href = urlDescarga.href;

    if (!dialogo.open) dialogo.showModal();
});

dialogo.addEventListener('close', () => {
    marco.src = 'about:blank';
    descarga.removeAttribute('href');
});
