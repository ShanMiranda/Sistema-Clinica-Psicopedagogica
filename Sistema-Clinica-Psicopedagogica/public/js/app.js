/* =========================================================================
   Clínica Jean Piaget · utilidades comunes (JavaScript puro)
   Nada de lo que hace este archivo sustituye a la validación del servidor:
   solo mejora la experiencia (barra, modales, confirmaciones, notificaciones).
   ========================================================================= */
(function () {
    'use strict';

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    /** URL generada por Laravel (route()) y publicada en una etiqueta <meta>: funciona aunque el sistema viva en una subcarpeta (H-04). */
    const urlMeta = nombre => document.querySelector(`meta[name="${nombre}"]`)?.content || '';

    /** Petición JSON con sesión y token CSRF. Lanza Error con el mensaje del servidor. */
    async function api(url, opciones = {}) {
        const cabeceras = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token };
        let cuerpo = opciones.body;
        if (cuerpo && !(cuerpo instanceof FormData) && typeof cuerpo !== 'string') {
            cabeceras['Content-Type'] = 'application/json';
            cuerpo = JSON.stringify(cuerpo);
        }
        const resp = await fetch(url, { credentials: 'same-origin', ...opciones, headers: { ...cabeceras, ...(opciones.headers || {}) }, body: cuerpo });
        let datos = null;
        try { datos = await resp.json(); } catch (e) { /* sin cuerpo JSON */ }
        if (!resp.ok) {
            const err = new Error(datos?.message || 'No fue posible completar la operación.');
            err.estado = resp.status;
            err.datos = datos;
            throw err;
        }
        return datos;
    }

    function escapar(texto) {
        return String(texto ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    /* ------------------------------------------------------------- Validación inmediata */
    const nombresExcluidos = /(?:correo|email|contrasena|password|curp|matricula|codigo|folio|telefono|celular|codigo_postal)/i;
    document.querySelectorAll('input:not([type]), input[type="text"], textarea').forEach(campo => {
        if (!nombresExcluidos.test(`${campo.name} ${campo.id}`) && !campo.maxLength) campo.maxLength = 250;
    });
    document.querySelectorAll('input[type="tel"], input[name*="telefono"], input[name*="celular"]').forEach(campo => {
        campo.maxLength = 9;
        campo.inputMode = 'numeric';
        campo.pattern = '\\d{1,9}';
        campo.addEventListener('input', () => {
            campo.value = campo.value.replace(/\D/g, '').slice(0, 9);
        });
    });
    document.querySelectorAll('input[name*="codigo"], input[name*="matricula"]').forEach(campo => {
        campo.maxLength = campo.name.includes('matricula') ? 20 : 14;
        if (campo.name.includes('matricula')) {
            campo.pattern = '[A-Za-z0-9]{1,20}';
            campo.inputMode = 'text';
            campo.title = 'Solo letras y números, máximo 20 caracteres';
            campo.addEventListener('input', () => {
                campo.value = campo.value.replace(/[^A-Za-z0-9]/g, '').slice(0, 20);
            });
        }
        if (campo.name.includes('codigo')) {
            campo.inputMode = 'numeric';
            campo.pattern = '\\d{1,14}';
            campo.addEventListener('input', () => { campo.value = campo.value.replace(/\D/g, '').slice(0, 14); });
        }
    });
    document.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="file"]), textarea').forEach(campo => {
        if (campo.placeholder) return;
        const nombre = `${campo.name} ${campo.id}`.toLocaleLowerCase('es-MX');
        if (campo.type === 'email' || nombre.includes('correo')) campo.placeholder = 'Ej. usuario@correo.com';
        else if (nombre.includes('telefono') || nombre.includes('celular')) campo.placeholder = 'Ej. 551234567';
        else if (nombre.includes('curp')) campo.placeholder = 'Ej. PEHJ000101HDFRNN09';
        else if (nombre.includes('matricula')) campo.placeholder = 'Ej. MAT2026001';
        else if (nombre.includes('apellido')) campo.placeholder = 'Ej. Pérez Hernández';
        else if (nombre.includes('nombre')) campo.placeholder = 'Ej. Juan Carlos';
        else if (nombre.includes('direccion') || nombre.includes('domicilio')) campo.placeholder = 'Ej. Calle Principal 123, Colonia Centro';
        else campo.placeholder = 'Escribe la información solicitada';
    });
    const erroresPorCampo = new WeakMap();
    const erroresServidor = new WeakMap();
    let siguienteIdError = 0;
    const selectorCampos = 'input[name], select[name], textarea[name]';

    function normalizarNombreCampo(nombre) {
        return nombre.replace(/\[([^\]]*)\]/g, '.$1').replace(/\.$/, '');
    }

    function correspondeCampo(nombre, clave) {
        const normalizado = normalizarNombreCampo(nombre);
        return normalizado === clave || normalizado.startsWith(`${clave}.`) || clave.startsWith(`${normalizado}.`);
    }

    function buscarCampoConError(clave, origen) {
        const campos = Array.from(document.querySelectorAll(selectorCampos))
            .filter(campo => correspondeCampo(campo.name, clave));
        if (!campos.length) return null;

        const contenedor = origen?.closest('.panel, section, .login-tarjeta, .registro-tarjeta');
        const cercanos = contenedor ? campos.filter(campo => contenedor.contains(campo)) : [];
        return cercanos[0] || campos[0];
    }

    function asociarDescripcion(campo, nodo) {
        if (!nodo.id) nodo.id = `error-validacion-${++siguienteIdError}`;
        const ids = new Set((campo.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        ids.add(nodo.id);
        campo.setAttribute('aria-describedby', [...ids].join(' '));
        campo.setAttribute('aria-invalid', 'true');
    }

    function mostrarErrorCampo(campo, mensaje, tipo, nodoExistente) {
        let nodo = nodoExistente || erroresPorCampo.get(campo);
        if (!nodo) {
            nodo = document.createElement('span');
            nodo.className = 'error-campo';
        }
        nodo.classList.add('error-campo');
        nodo.dataset.validacionInline = 'true';
        nodo.setAttribute('aria-live', 'polite');
        nodo.textContent = mensaje;
        const ancla = campo.closest('label') || campo;
        if (nodo.previousElementSibling !== ancla) ancla.insertAdjacentElement('afterend', nodo);
        erroresPorCampo.set(campo, nodo);
        if (tipo === 'servidor') erroresServidor.set(campo, nodo);
        asociarDescripcion(campo, nodo);
    }

    function limpiarErrorCampo(campo, limpiarResumen = false) {
        const nodo = erroresPorCampo.get(campo);
        if (nodo) {
            const ids = (campo.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== nodo.id);
            if (ids.length) campo.setAttribute('aria-describedby', ids.join(' '));
            else campo.removeAttribute('aria-describedby');
            nodo.remove();
            erroresPorCampo.delete(campo);
        }
        erroresServidor.delete(campo);
        campo.removeAttribute('aria-invalid');
        const resumen = limpiarResumen ? document.querySelector('[data-resumen-validacion]') : null;
        if (resumen && campo.name) {
            resumen.querySelectorAll('[data-validacion-campo]').forEach(item => {
                if (correspondeCampo(campo.name, item.dataset.validacionCampo)) item.remove();
            });
            if (!resumen.querySelector('[data-validacion-campo]')) resumen.remove();
        }
    }

    function valorRequeridoInvalido(campo) {
        if (!campo.required || campo.validity.valueMissing) return campo.required && campo.validity.valueMissing;
        if (campo.type === 'checkbox') return !campo.checked;
        if (campo.type === 'radio' || campo.type === 'file') return !campo.validity.valid;
        if (campo instanceof HTMLSelectElement) return campo.multiple ? campo.selectedOptions.length === 0 : campo.value === '';
        return typeof campo.value === 'string' && campo.value.trim() === '';
    }

    function campoInvalido(campo) {
        return campo.willValidate && (valorRequeridoInvalido(campo) || !campo.validity.valid);
    }

    function mensajeValidacion(campo) {
        const validez = campo.validity;
        if (validez.customError) return campo.validationMessage;
        if (valorRequeridoInvalido(campo)) {
            if (campo.type === 'checkbox') return 'Marca esta casilla para continuar.';
            if (campo.type === 'radio' || campo instanceof HTMLSelectElement) return 'Selecciona una opción.';
            if (campo.type === 'file') return 'Selecciona un archivo.';
            return 'Completa este campo.';
        }
        if (validez.typeMismatch) {
            if (campo.type === 'email') return 'Escribe un correo electrónico válido.';
            if (campo.type === 'url') return 'Escribe una dirección web válida.';
            return 'El formato del valor no es válido.';
        }
        if (validez.patternMismatch) return campo.title || 'Revisa el formato indicado.';
        if (validez.tooShort) return `Escribe al menos ${campo.minLength} caracteres.`;
        if (validez.tooLong) return `Escribe como máximo ${campo.maxLength} caracteres.`;
        if (validez.rangeUnderflow) return `El valor debe ser igual o mayor que ${campo.min}.`;
        if (validez.rangeOverflow) return `El valor debe ser igual o menor que ${campo.max}.`;
        if (validez.stepMismatch) return 'El valor no coincide con el incremento permitido.';
        if (validez.badInput) return 'Escribe un valor válido.';
        return campo.validationMessage || 'Revisa este campo.';
    }

    function actualizarErrorCampo(campo) {
        if (!(campo instanceof HTMLElement) || !campo.willValidate) return;
        if (!campoInvalido(campo)) {
            limpiarErrorCampo(campo);
            return;
        }
        mostrarErrorCampo(campo, mensajeValidacion(campo), 'cliente');
    }

    document.addEventListener('focusout', e => {
        if (e.target.type !== 'file' && !erroresServidor.has(e.target)) actualizarErrorCampo(e.target);
    });
    document.addEventListener('input', e => {
        const campo = e.target;
        if (!(campo instanceof HTMLElement) || !campo.matches(selectorCampos)) return;
        if (campo.type === 'file') {
            const tieneErrorServidor = erroresServidor.has(campo);
            if (tieneErrorServidor || !campoInvalido(campo)) limpiarErrorCampo(campo, tieneErrorServidor);
            else actualizarErrorCampo(campo);
            return;
        }
        if (erroresServidor.has(campo)) limpiarErrorCampo(campo, true);
        actualizarErrorCampo(campo);
    });
    document.addEventListener('change', e => {
        const campo = e.target;
        if (!(campo instanceof HTMLElement) || !campo.matches(selectorCampos)) return;
        if (campo.type === 'file') {
            const tieneErrorServidor = erroresServidor.has(campo);
            if (tieneErrorServidor || !campoInvalido(campo)) limpiarErrorCampo(campo, tieneErrorServidor);
            else actualizarErrorCampo(campo);
            return;
        }
        if (erroresServidor.has(campo)) limpiarErrorCampo(campo, true);
        actualizarErrorCampo(campo);
    });
    document.addEventListener('invalid', e => {
        actualizarErrorCampo(e.target);
    }, true);

    document.addEventListener('submit', e => {
        const formulario = e.target;
        if (!(formulario instanceof HTMLFormElement) || formulario.hasAttribute('data-validacion-especial') || e.submitter?.formNoValidate) return;
        const invalidos = Array.from(formulario.elements)
            .filter(campoInvalido);
        if (!invalidos.length) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        invalidos.forEach(actualizarErrorCampo);
        invalidos[0].focus();
    }, true);

    document.querySelectorAll('[data-error-validacion]').forEach(nodo => {
        const campo = buscarCampoConError(nodo.dataset.errorValidacion, nodo);
        if (campo) mostrarErrorCampo(campo, nodo.textContent.trim(), 'servidor', nodo);
    });
    document.querySelectorAll('[data-validacion-campo]').forEach(nodo => {
        const campo = buscarCampoConError(nodo.dataset.validacionCampo, nodo);
        if (!campo) return;
        const mensaje = nodo.textContent.trim();
        const existente = erroresServidor.get(campo);
        if (!existente || existente.textContent !== mensaje) {
            mostrarErrorCampo(campo, existente ? `${existente.textContent} ${mensaje}` : mensaje, 'servidor');
        }
    });

    function almacen(clave, valor) {
        try {
            if (valor === undefined) return localStorage.getItem(clave);
            localStorage.setItem(clave, valor);
        } catch (e) { return null; }
    }

    /* ------------------------------------------------------------- Barra flotante */
    const barra = document.getElementById('barraRapida');
    const alternar = document.getElementById('barraAlternar');
    if (barra && alternar) {
        const enlaces = document.getElementById('barraEnlaces');
        const aplicar = contraida => {
            barra.classList.toggle('contraida', contraida);
            alternar.setAttribute('aria-expanded', String(!contraida));
            alternar.setAttribute('aria-label', contraida ? 'Mostrar barra de navegación' : 'Contraer barra de navegación');
        };
        aplicar(almacen('barraContraida') === '1');
        const activo = enlaces?.querySelector('a.activo');
        if (enlaces && activo && window.matchMedia('(max-width: 600px)').matches) {
            const alinearActivo = () => requestAnimationFrame(() => {
                const enlace = activo.getBoundingClientRect();
                const contenedor = enlaces.getBoundingClientRect();
                const inicio = enlaces.scrollLeft + enlace.left - contenedor.left - 8;
                enlaces.scrollLeft = Math.max(0, Math.min(inicio, enlaces.scrollWidth - enlaces.clientWidth));
            });
            if (document.fonts) document.fonts.ready.then(alinearActivo);
            else alinearActivo();
        }
        alternar.addEventListener('click', () => {
            const contraida = !barra.classList.contains('contraida');
            aplicar(contraida);
            almacen('barraContraida', contraida ? '1' : '0');
        });
    }

    /* ------------------------------------------------------------- Alertas y selects */
    document.addEventListener('click', e => {
        const cerrar = e.target.closest('[data-cerrar-alerta]');
        if (cerrar) cerrar.closest('.alerta')?.remove();

        const abrir = e.target.closest('[data-abrir-modal]');
        if (abrir) {
            e.preventDefault();
            document.getElementById(abrir.dataset.abrirModal)?.showModal();
        }
        const cerrarModal = e.target.closest('[data-cerrar-modal]');
        if (cerrarModal) cerrarModal.closest('dialog')?.close();
    });

    document.querySelectorAll('[data-enviar-al-cambiar]').forEach(sel => {
        sel.addEventListener('change', () => sel.form.submit());
    });

    /* ------------------------------------------------------------- Selección masiva documental */
    const documentosSeleccion = Array.from(document.querySelectorAll('.documento-seleccion'));
    const seleccionarTodos = document.getElementById('documentosSeleccionarTodos');
    function actualizarSeleccionDocumentos() {
        const seleccionados = documentosSeleccion.filter(campo => campo.checked);
        const contador = document.getElementById('documentosSeleccionados');
        if (contador) contador.textContent = `${seleccionados.length} documento${seleccionados.length === 1 ? '' : 's'} seleccionado${seleccionados.length === 1 ? '' : 's'}`;
        ['idsAprobarMasivo', 'idsRechazarMasivo'].forEach(id => {
            const destino = document.getElementById(id);
            if (!destino) return;
            destino.innerHTML = seleccionados.map(campo => `<input type="hidden" name="documentos[]" value="${campo.value}">`).join('');
        });
        document.querySelectorAll('[data-confirmar-masivo] button[type="submit"], [data-confirmar-masivo] button').forEach(boton => {
            boton.disabled = seleccionados.length === 0;
        });
        if (seleccionarTodos) seleccionarTodos.checked = documentosSeleccion.length > 0 && seleccionados.length === documentosSeleccion.length;
    }
    documentosSeleccion.forEach(campo => campo.addEventListener('change', actualizarSeleccionDocumentos));
    seleccionarTodos?.addEventListener('change', () => {
        documentosSeleccion.forEach(campo => campo.checked = seleccionarTodos.checked);
        actualizarSeleccionDocumentos();
    });
    actualizarSeleccionDocumentos();

    // Cerrar modales al hacer clic en el fondo.
    document.addEventListener('click', e => {
        if (e.target instanceof HTMLDialogElement && e.target.classList.contains('modal')) {
            const r = e.target.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) e.target.close();
        }
    });

    /* ------------------------------------------------------------- Confirmaciones */
    let dialogoConfirmar = null;
    function confirmar(mensaje) {
        if (!dialogoConfirmar) {
            dialogoConfirmar = document.createElement('dialog');
            dialogoConfirmar.className = 'modal';
            dialogoConfirmar.innerHTML = `
                <div class="modal-cabecera"><div><p class="etiqueta">Confirmación</p><h2>¿Deseas continuar?</h2></div></div>
                <div class="modal-cuerpo"><p data-mensaje></p></div>
                <div class="modal-pie"><button type="button" class="btn-borde" value="no">Cancelar</button><button type="button" class="btn" value="si">Confirmar</button></div>`;
            document.body.appendChild(dialogoConfirmar);
        }
        dialogoConfirmar.querySelector('[data-mensaje]').textContent = mensaje;
        dialogoConfirmar.showModal();
        return new Promise(resolver => {
            dialogoConfirmar.querySelectorAll('.modal-pie button').forEach(b => {
                b.onclick = () => { dialogoConfirmar.close(); resolver(b.value === 'si'); };
            });
            dialogoConfirmar.oncancel = () => resolver(false);
        });
    }

    document.addEventListener('submit', async e => {
        const form = e.target;
        if (e.defaultPrevented) return;
        if (form.dataset.confirmarMasivo && !form.dataset.confirmado) {
            const ids = form.querySelectorAll('input[name="documentos[]"]');
            if (!ids.length) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            const accion = form.action.includes('rechazar-masivo') ? 'rechazar' : 'aprobar';
            if (await confirmar(`¿Confirmas que deseas ${accion} ${ids.length} documento${ids.length === 1 ? '' : 's'} seleccionado${ids.length === 1 ? '' : 's'}?`)) {
                form.dataset.confirmado = '1';
                form.requestSubmit(e.submitter || undefined);
            }
            return;
        }
        // La confirmación puede declararse en el formulario (data-confirmar) o en el botón que lo envía
        // (data-confirmar-envio), útil cuando un formulario tiene varias acciones y solo una es definitiva.
        const boton = e.submitter;
        let mensaje = form.dataset.confirmar
            || (boton && boton.hasAttribute('data-confirmar-envio')
                ? (boton.dataset.confirmarEnvio || `¿Confirmas «${boton.textContent.trim()}»? Esta acción no se puede deshacer desde esta pantalla.`)
                : '');
        if (boton?.hasAttribute('data-confirmar-envio') && form.querySelector('[name="reemplazar"]') && !form.querySelector('[name="reemplazar"]').checked) {
            mensaje = '';
        }
        if (mensaje && !form.dataset.confirmado) {
            e.preventDefault();
            if (await confirmar(mensaje)) {
                form.dataset.confirmado = '1';
                form.requestSubmit(e.submitter || undefined);
            }
            return;
        }
        // Evita envíos duplicados.
        if (form.dataset.enviando) { e.preventDefault(); return; }
        if (!form.hasAttribute('data-sin-bloqueo')) {
            form.dataset.enviando = '1';
            setTimeout(() => form.querySelectorAll('button[type=submit], button:not([type])').forEach(b => b.disabled = true), 0);
            setTimeout(() => { delete form.dataset.enviando; form.querySelectorAll('button').forEach(b => b.disabled = false); }, 8000);
        }
    });

    /* ------------------------------------------------------------- Autorización crítica */
    // Muestra los campos según el modo elegido: presencial (contraseña del coordinador) o remota.
    document.querySelectorAll('[data-autorizacion]').forEach(bloque => {
        const actualizar = () => {
            const modo = bloque.querySelector('input[name="autorizacion[modo]"]:checked')?.value;
            bloque.querySelectorAll('[data-modo]').forEach(el => {
                const visible = el.dataset.modo === modo;
                el.classList.toggle('oculto', !visible);
                el.querySelectorAll('input').forEach(i => i.disabled = !visible);
            });
        };
        bloque.addEventListener('change', actualizar);
        actualizar();
    });

    /* ------------------------------------------------------------- Notificaciones */
    const contador = document.querySelector('[data-contador-notificaciones]');
    if (contador && window.fetch) {
        const consultar = async () => {
            if (document.hidden) return;
            try {
                const d = await api(urlMeta('url-notificaciones-resumen'));
                contador.textContent = d.no_leidas;
                contador.classList.toggle('oculto', !d.no_leidas);
            } catch (e) {
                if (e.estado === 401 || e.estado === 419) window.location.reload();
            }
        };
        setInterval(consultar, 60000);
        document.addEventListener('visibilitychange', consultar);
    }

    /* ------------------------------------------------------------- Paleta de color */
    document.querySelectorAll('[data-paleta] button').forEach(boton => {
        boton.addEventListener('click', async () => {
            const colores = JSON.parse(boton.dataset.colores);
            const nombres = ['--primario', '--primario-hover', '--secundario', '--acento', '--fondo', '--borde'];
            nombres.forEach((n, i) => document.documentElement.style.setProperty(n, colores[i]));
            boton.parentElement.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b === boton)));
            try { await api(urlMeta('url-perfil-tema'), { method: 'POST', body: { color: boton.dataset.color } }); } catch (e) { /* se conserva el cambio visual */ }
        });
    });

    /* ------------------------------------------------------------- Vista previa de imágenes */
    document.querySelectorAll('input[type=file][data-vista-previa]').forEach(input => {
        input.addEventListener('change', () => {
            const destino = document.getElementById(input.dataset.vistaPrevia);
            if (!destino) return;
            destino.innerHTML = '';
            [...input.files].forEach(f => {
                if (!f.type.startsWith('image/')) return;
                const img = document.createElement('img');
                img.src = URL.createObjectURL(f);
                img.alt = f.name;
                destino.appendChild(img);
            });
        });
    });

    window.Clinica = { api, escapar, confirmar, almacen };
})();