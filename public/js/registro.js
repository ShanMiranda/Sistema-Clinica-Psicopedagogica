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

    function capitalizarPalabras(texto) {
        return texto
            .toLocaleLowerCase('es-MX')
            .replace(/(^|[\s'’\-])([a-záéíóúüñ])/giu, (_, separador, letra) =>
                separador + letra.toLocaleUpperCase('es-MX')
            );
    }

    function normalizarCapitalizacion(campo, evento) {
        if (evento?.isComposing) return;
        const valor = campo.value;
        const normalizado = capitalizarPalabras(valor);
        if (normalizado === valor) return;

        const inicio = campo.selectionStart;
        const fin = campo.selectionEnd;
        campo.value = normalizado;
        if (inicio !== null && fin !== null) {
            campo.setSelectionRange(
                capitalizarPalabras(valor.slice(0, inicio)).length,
                capitalizarPalabras(valor.slice(0, fin)).length
            );
        }
    }

    form.querySelectorAll('input:not([type]), input[type="text"], textarea').forEach(campo => {
        if (campo.name === 'curp') return;
        campo.addEventListener('input', evento => normalizarCapitalizacion(campo, evento));
        campo.addEventListener('compositionend', () => normalizarCapitalizacion(campo));
        normalizarCapitalizacion(campo);
    });

    const correo = form.querySelector('input[type="email"]');
    if (correo) {
        const ponerEnMinusculas = () => { correo.value = correo.value.toLocaleLowerCase('es-MX'); };
        correo.addEventListener('blur', ponerEnMinusculas);
        ponerEnMinusculas();
    }

    const campoCurp = form.querySelector('#curp');
    const fechaNacimientoCurp = form.querySelector('#fecha_nacimiento');
    const entidadesCurp = new Set(campoCurp.dataset.entidades.split(','));
    const formatoCurp = /^[A-Z][AEIOUX][A-Z]{2}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d$/;
    const diccionarioCurp = '0123456789ABCDEFGHIJKLMNÑOPQRSTUVWXYZ';

    function errorDeCurp(valor) {
        if (!valor) return '';
        if (valor.length !== 18) return 'La CURP debe tener exactamente 18 caracteres.';
        if (!formatoCurp.test(valor)) return 'La CURP no tiene un formato válido.';
        if (!entidadesCurp.has(valor.slice(11, 13))) return 'La entidad de nacimiento no existe en el catálogo.';
        if (!/^[B-DF-HJ-NP-TV-Z]{3}$/.test(valor.slice(13, 16))) return 'Las posiciones 14 a 16 deben ser consonantes.';

        const anio = Number((/\d/.test(valor[16]) ? '19' : '20') + valor.slice(4, 6));
        const mes = Number(valor.slice(6, 8));
        const dia = Number(valor.slice(8, 10));
        const fechaCurp = new Date(Date.UTC(anio, mes - 1, dia));
        if (fechaCurp.getUTCFullYear() !== anio || fechaCurp.getUTCMonth() !== mes - 1 || fechaCurp.getUTCDate() !== dia) {
            return 'La fecha de nacimiento incluida en la CURP no es válida.';
        }

        const fechaCapturada = fechaNacimientoCurp.value;
        const fechaCodificada = `${anio.toString().padStart(4, '0')}-${String(mes).padStart(2, '0')}-${String(dia).padStart(2, '0')}`;
        if (fechaCapturada && fechaCodificada !== fechaCapturada) {
            return 'La fecha de la CURP no coincide con la fecha de nacimiento capturada.';
        }

        const sexo = form.querySelector('input[name="sexo"]:checked')?.value;
        const sexoEsperado = { femenino: 'M', masculino: 'H' }[sexo];
        if (sexoEsperado && valor[10] !== 'X' && valor[10] !== sexoEsperado) {
            return 'La letra de sexo de la CURP no coincide con el sexo seleccionado.';
        }

        let suma = 0;
        for (let i = 0; i < 17; i++) suma += diccionarioCurp.indexOf(valor[i]) * (18 - i);
        const digitoVerificador = (10 - suma % 10) % 10;
        if (Number(valor[17]) !== digitoVerificador) return 'El dígito verificador de la CURP no es válido.';

        return '';
    }

    function validarCurp() {
        campoCurp.setCustomValidity(errorDeCurp(campoCurp.value));
    }

    campoCurp.addEventListener('input', () => {
        campoCurp.value = campoCurp.value.toUpperCase().replace(/[\s-]/g, '');
        validarCurp();
    });
    campoCurp.addEventListener('blur', validarCurp);
    fechaNacimientoCurp.addEventListener('change', validarCurp);
    form.querySelectorAll('input[name="sexo"]').forEach(campo => campo.addEventListener('change', validarCurp));
    validarCurp();

    const situacionAcademica = form.querySelector('#situacion_academica');
    const semestre = form.querySelector('#semestre');
    const rotuloSemestre = form.querySelector('#rotuloSemestre');
    const perfilProfesional = form.querySelector('input[name="tipo_perfil"][value="profesional"]');
    const perfilPracticante = form.querySelector('input[name="tipo_perfil"][value="practicante"]');

    function actualizarSituacionAcademica() {
        const egresado = situacionAcademica.value === 'egresado';
        semestre.disabled = egresado;
        semestre.required = !egresado;
        rotuloSemestre.classList.toggle('requerido', !egresado);
        perfilPracticante.disabled = egresado;
        if (egresado) {
            semestre.value = '';
            perfilProfesional.checked = true;
        }
    }

    situacionAcademica.addEventListener('change', actualizarSituacionAcademica);
    actualizarSituacionAcademica();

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

    const entradasDocumento = [...form.querySelectorAll('[data-documento] input[type=file]')];
    let revisionPendiente = false;
    let revisionActual = Promise.resolve();
    let revisionVersion = 0;

    function estadoDocumento(input) {
        let estado = input.closest('[data-documento]').querySelector('[data-estado-documento]');
        if (!estado) {
            estado = document.createElement('span');
            estado.className = 'ayuda texto-peq';
            estado.dataset.estadoDocumento = 'true';
            estado.setAttribute('aria-live', 'polite');
            input.insertAdjacentElement('afterend', estado);
        }

        return estado;
    }

    async function revisarDocumentos(version) {
        const seleccionados = entradasDocumento.flatMap(input =>
            [...input.files].map(archivo => ({ archivo, input }))
        );
        const errores = new Map(entradasDocumento.map(input => [input, []]));
        const huellas = new Map();

        seleccionados.forEach(({ input }) => {
            estadoDocumento(input).textContent = 'Verificando tipo, tamaño e integridad de los archivos…';
        });

        for (const { archivo, input } of seleccionados) {
            if (archivo.size > 5 * 1024 * 1024) {
                errores.get(input).push(`«${archivo.name}» supera 5 MB.`);
                continue;
            }

            const encabezadoPdf = await archivo.slice(0, 1024).text();
            if (!encabezadoPdf.includes('%PDF-')) {
                errores.get(input).push(`«${archivo.name}» no contiene un encabezado PDF válido.`);
                continue;
            }

            const cryptoSubtle = window.crypto?.subtle;
            if (!cryptoSubtle) {
                errores.get(input).push('No está disponible la verificación de integridad en este navegador.');
                continue;
            }

            let huella;
            try {
                huella = [...new Uint8Array(await cryptoSubtle.digest('SHA-256', await archivo.arrayBuffer()))]
                    .map(byte => byte.toString(16).padStart(2, '0')).join('');
            } catch (error) {
                console.error('No se pudo verificar la integridad del PDF:', error);
                errores.get(input).push(`No fue posible verificar «${archivo.name}».`);
                continue;
            }
            const anterior = huellas.get(huella);
            if (anterior) {
                errores.get(input).push(`«${archivo.name}» es idéntico a «${anterior.name}».`);
                errores.get(anterior.input).push(`«${anterior.name}» está duplicado en otro apartado.`);
            } else {
                huellas.set(huella, { name: archivo.name, input });
            }
        }

        if (version !== revisionVersion) return;

        entradasDocumento.forEach(input => {
            const mensajes = errores.get(input);
            input.setCustomValidity(mensajes.join(' '));
            const seleccionadosEnCampo = [...input.files];
            const estado = estadoDocumento(input);
            estado.textContent = mensajes.length
                ? mensajes.join(' ')
                : seleccionadosEnCampo.length
                    ? `${seleccionadosEnCampo.length} PDF${seleccionadosEnCampo.length === 1 ? '' : 's'} verificado${seleccionadosEnCampo.length === 1 ? '' : 's'}; sin duplicados.`
                    : '';
            input.closest('[data-documento]').classList.toggle('listo', seleccionadosEnCampo.length > 0 && !mensajes.length);
        });
    }

    entradasDocumento.forEach(input => {
        input.addEventListener('change', () => {
            input.setCustomValidity('');
            const version = ++revisionVersion;
            revisionPendiente = true;
            revisionActual = revisarDocumentos(version).finally(() => {
                if (version === revisionVersion) revisionPendiente = false;
            });
        });
    });

    form.addEventListener('submit', evento => {
        if (!revisionPendiente) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        const submitter = evento.submitter;
        void revisionActual.then(() => {
            if (entradasDocumento.some(input => !input.checkValidity())) {
                mostrar(4);
                pasoValido(4);
                return;
            }
            if (submitter) form.requestSubmit(submitter);
            else form.requestSubmit();
        });
    }, true);

    // Si el servidor devolvió errores, abrir el primer paso que los contiene.
    const conError = pasos.find(p => p.querySelector('.error-campo'));
    mostrar(conError ? Number(conError.dataset.paso) : 1);
})();