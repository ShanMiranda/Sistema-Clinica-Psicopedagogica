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
        const aplicar = contraida => {
            barra.classList.toggle('contraida', contraida);
            alternar.setAttribute('aria-expanded', String(!contraida));
            alternar.setAttribute('aria-label', contraida ? 'Mostrar barra de navegación' : 'Contraer barra de navegación');
        };
        aplicar(almacen('barraContraida') === '1');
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

    document.querySelectorAll('select[data-enviar-al-cambiar]').forEach(sel => {
        sel.addEventListener('change', () => sel.form.submit());
    });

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
        // La confirmación puede declararse en el formulario (data-confirmar) o en el botón que lo envía
        // (data-confirmar-envio), útil cuando un formulario tiene varias acciones y solo una es definitiva.
        const boton = e.submitter;
        const mensaje = form.dataset.confirmar
            || (boton && boton.hasAttribute('data-confirmar-envio')
                ? (boton.dataset.confirmarEnvio || `¿Confirmas «${boton.textContent.trim()}»? Esta acción no se puede deshacer desde esta pantalla.`)
                : '');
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