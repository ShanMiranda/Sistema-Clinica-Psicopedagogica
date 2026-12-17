/* Registro de pacientes: tutores dinámicos, edad calculada y verificación de posibles duplicados.
   El servidor vuelve a validar todo (incluida la detección de duplicados) al guardar. */
(function () {
    'use strict';

    /* ---------------- Búsqueda de tutores ya registrados (H-06) ----------------
       Un bloque [data-buscador-tutor] contiene: input [data-buscar-tutor] (con data-url),
       una lista [data-resultados-tutor] y un campo oculto [data-tutor-id].
       Al elegir un tutor se marca el bloque con .tutor-vinculado (el CSS oculta los datos de captura). */
    let tBusqueda;
    document.addEventListener('input', e => {
        const entrada = e.target.closest('[data-buscar-tutor]');
        if (!entrada) return;
        const bloque = entrada.closest('[data-buscador-tutor]');
        const lista = bloque.querySelector('[data-resultados-tutor]');
        clearTimeout(tBusqueda);
        if (entrada.value.trim().length < 3) { lista.innerHTML = ''; return; }
        tBusqueda = setTimeout(async () => {
            try {
                const r = await window.Clinica.api(`${entrada.dataset.url}?q=${encodeURIComponent(entrada.value.trim())}`);
                const esc = window.Clinica.escapar;
                lista.innerHTML = r.tutores.length
                    ? r.tutores.map(t => `<li><button type="button" class="btn-texto" data-elegir-tutor="${t.id}" data-nombre="${esc(t.nombre)}" data-telefono="${esc(t.telefono)}">${esc(t.nombre)} · ${esc(t.telefono)}</button>
                        <span class="texto-suave texto-peq">${t.pacientes.length ? 'Tutor de: ' + t.pacientes.map(esc).join(', ') : ''}</span></li>`).join('')
                    : '<li class="texto-suave texto-peq">Sin coincidencias. Captura los datos del tutor.</li>';
            } catch (err) { lista.innerHTML = `<li class="texto-suave texto-peq">${window.Clinica.escapar(err.message)}</li>`; }
        }, 300);
    });
    document.addEventListener('click', e => {
        const elegir = e.target.closest('[data-elegir-tutor]');
        const quitar = e.target.closest('[data-quitar-vinculo]');
        if (!elegir && !quitar) return;
        const bloque = (elegir || quitar).closest('[data-buscador-tutor]');
        const contenedor = bloque.closest('[data-tutor]') || bloque;
        const oculto = bloque.querySelector('[data-tutor-id]');
        const etiqueta = bloque.querySelector('[data-tutor-elegido]');
        if (elegir) {
            oculto.value = elegir.dataset.elegirTutor;
            etiqueta.textContent = `${elegir.dataset.nombre} · ${elegir.dataset.telefono}`;
            bloque.querySelector('[data-resultados-tutor]').innerHTML = '';
            bloque.querySelector('[data-buscar-tutor]').value = '';
            contenedor.classList.add('tutor-vinculado');
        } else {
            oculto.value = '';
            etiqueta.textContent = '';
            contenedor.classList.remove('tutor-vinculado');
        }
    });

    const form = document.getElementById('formPaciente');
    if (!form) return;

    /* ---------------- Edad calculada ---------------- */
    const nacimiento = form.fecha_nacimiento;
    const edad = document.getElementById('edadCalculada');
    function calcularEdad() {
        if (!nacimiento.value) return;
        const n = new Date(nacimiento.value + 'T00:00:00');
        const hoy = new Date();
        let anios = hoy.getFullYear() - n.getFullYear();
        let meses = hoy.getMonth() - n.getMonth();
        if (hoy.getDate() < n.getDate()) meses--;
        if (meses < 0) { anios--; meses += 12; }
        edad.textContent = anios >= 0 ? `Edad: ${anios} años${anios < 6 ? `, ${meses} meses` : ''}${anios < 18 ? ' · menor de edad (requiere tutor)' : ''}` : 'Fecha no válida';
    }
    nacimiento.addEventListener('change', calcularEdad);
    calcularEdad();

    /* ---------------- Tutores ---------------- */
    const lista = document.getElementById('listaTutores');
    const plantilla = document.getElementById('plantillaTutor');
    let siguiente = lista.querySelectorAll('[data-tutor]').length;

    function renumerar() {
        lista.querySelectorAll('[data-tutor]').forEach((t, i) => { t.querySelector('[data-numero]').textContent = i + 1; });
        document.getElementById('agregarTutor').disabled = lista.querySelectorAll('[data-tutor]').length >= 4;
    }
    function sincronizarPrincipal() {
        lista.querySelectorAll('[data-tutor]').forEach(t => {
            t.querySelector('[data-principal-valor]').value = t.querySelector('[data-principal]').checked ? '1' : '0';
        });
    }
    document.getElementById('agregarTutor').addEventListener('click', () => {
        const html = plantilla.innerHTML.replaceAll('__N__', String(siguiente++));
        lista.insertAdjacentHTML('beforeend', html);
        renumerar();
    });
    lista.addEventListener('click', e => {
        const quitar = e.target.closest('[data-quitar-tutor]');
        if (!quitar) return;
        const bloque = quitar.closest('[data-tutor]');
        const eraPrincipal = bloque.querySelector('[data-principal]').checked;
        bloque.remove();
        if (eraPrincipal) {
            const primero = lista.querySelector('[data-principal]');
            if (primero) primero.checked = true;
        }
        sincronizarPrincipal();
        renumerar();
    });
    lista.addEventListener('change', e => { if (e.target.matches('[data-principal]')) sincronizarPrincipal(); });
    renumerar();

    /* ---------------- Duplicados ---------------- */
    const aviso = document.getElementById('avisoDuplicados');
    const listaDup = document.getElementById('listaDuplicados');
    let temporizador;
    async function verificar() {
        const params = new URLSearchParams();
        ['nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'curp'].forEach(c => params.set(c, form[c].value.trim()));
        if (!params.get('nombre') || !params.get('apellido_paterno')) return;
        try {
            const r = await window.Clinica.api(`${form.dataset.urlDuplicados}?${params}`);
            if (r.duplicados.length) {
                listaDup.innerHTML = r.duplicados.map(d => `<li><strong>${window.Clinica.escapar(d.folio)}</strong> · ${window.Clinica.escapar(d.nombre)} · nacimiento ${window.Clinica.escapar(d.nacimiento)} · ${window.Clinica.escapar(d.estado)}</li>`).join('');
                aviso.classList.remove('oculto');
            } else {
                aviso.classList.add('oculto');
            }
        } catch (e) { /* la verificación definitiva ocurre al guardar */ }
    }
    form.querySelectorAll('[data-identidad]').forEach(c => c.addEventListener('input', () => {
        clearTimeout(temporizador);
        temporizador = setTimeout(verificar, 600);
    }));
    form.curp.addEventListener('input', () => { form.curp.value = form.curp.value.toUpperCase().replace(/[\s-]/g, ''); });
})();