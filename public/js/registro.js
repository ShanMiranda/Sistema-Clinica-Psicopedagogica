/* Asistente de registro en 4 pasos. Valida cada paso en el navegador para orientar al usuario;
   la validación definitiva (incluido el tipo real de los PDF) la hace el servidor. */
(function () {
    'use strict';
    const form = document.getElementById('formRegistro');
    if (!form) return;

    const pasos = [...form.querySelectorAll('.paso')];
    const botonesProgreso = [...document.querySelectorAll('#progresoRegistro button')];
    const anterior = document.getElementById('pasoAnterior');
    const siguiente = document.getElementById('pasoSiguiente');
    const enviar = document.getElementById('enviarRegistro');
    let actual = 1;

    function mostrar(n) {
        actual = n;
        pasos.forEach(p => p.classList.toggle('activo', Number(p.dataset.paso) === n));
        botonesProgreso.forEach(b => {
            const i = Number(b.dataset.ir);
            b.classList.toggle('actual', i === n);
            b.classList.toggle('hecho', i < n);
        });
        anterior.disabled = n === 1;
        siguiente.classList.toggle('oculto', n === pasos.length);
        enviar.classList.toggle('oculto', n !== pasos.length);
        siguiente.textContent = `Continuar al paso ${n + 1}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function pasoValido(n) {
        const paso = pasos[n - 1];
        let ok = true;
        paso.querySelectorAll('input, select, textarea').forEach(campo => {
            if (!campo.checkValidity()) {
                if (ok) campo.reportValidity();
                ok = false;
            }
        });
        // Grupos de casillas donde se requiere al menos una opción.
        paso.querySelectorAll('[data-grupo-requerido]').forEach(grupo => {
            if (ok && !grupo.querySelector('input:checked')) {
                ok = false;
                alertaGrupo(grupo, 'Selecciona al menos una opción.');
            }
        });
        if (ok && n === 1) {
            const c1 = form.contrasena, c2 = form.contrasena_confirmation;
            if (c1.value !== c2.value) {
                c2.setCustomValidity('Las contraseñas no coinciden.');
                c2.reportValidity();
                c2.setCustomValidity('');
                ok = false;
            }
        }
        return ok;
    }

    function alertaGrupo(grupo, texto) {
        let aviso = grupo.parentElement.querySelector('.error-campo[data-js]');
        if (!aviso) {
            aviso = document.createElement('span');
            aviso.className = 'error-campo';
            aviso.dataset.js = '1';
            grupo.after(aviso);
        }
        aviso.textContent = texto;
        grupo.querySelector('input')?.focus();
    }

    siguiente.addEventListener('click', () => { if (pasoValido(actual)) mostrar(actual + 1); });
    anterior.addEventListener('click', () => mostrar(Math.max(1, actual - 1)));
    botonesProgreso.forEach(b => b.addEventListener('click', () => {
        const destino = Number(b.dataset.ir);
        if (destino < actual) return mostrar(destino);
        for (let i = actual; i < destino; i++) if (!pasoValido(i)) return mostrar(i);
        mostrar(destino);
    }));

    form.addEventListener('submit', e => {
        for (let i = 1; i <= pasos.length; i++) {
            if (!pasoValido(i)) { e.preventDefault(); e.stopImmediatePropagation(); mostrar(i); return; }
        }
    }, true);

    // Marca visualmente los documentos ya seleccionados y avisa si exceden 5 MB.
    form.querySelectorAll('[data-documento] input[type=file]').forEach(input => {
        input.addEventListener('change', () => {
            const grande = [...input.files].find(f => f.size > 5 * 1024 * 1024);
            input.setCustomValidity(grande ? `«${grande.name}» supera 5 MB.` : '');
            if (grande) input.reportValidity();
            input.closest('[data-documento]').classList.toggle('listo', input.files.length > 0 && !grande);
        });
    });

    form.curp?.addEventListener('input', () => { form.curp.value = form.curp.value.toUpperCase().replace(/[\s-]/g, ''); });

    // Si el servidor devolvió errores, abrir el primer paso que los contiene.
    const conError = pasos.find(p => p.querySelector('.error-campo'));
    mostrar(conError ? Number(conError.dataset.paso) : 1);
})();