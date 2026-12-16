/* =========================================================================
   Calendario de citas.
   - Vistas: mes, semana, día y disponibilidad por especialista.
   - Agendamiento con verificación de disponibilidad en vivo.
   Toda la autorización y las reglas (empalmes, horarios, roles) se validan en el servidor;
   aquí solo se muestran los datos y las acciones que el servidor permite.
   ========================================================================= */
(function () {
    'use strict';
    const raiz = document.getElementById('calendario');
    if (!raiz) return;

    const { api, escapar } = window.Clinica;
    const cfg = raiz.dataset;
    // Rango visible por defecto de la vista semana/día; se amplía si hay citas fuera de él (H-03).
    const HORA_INICIO_BASE = 7, HORA_FIN_BASE = 21, ALTO_HORA = 52;
    // Las horas se muestran en la zona horaria de la clínica, no en la del equipo (H-10).
    const ZONA = cfg.zona || 'America/Mexico_City';
    const partesZona = new Intl.DateTimeFormat('en-CA', { timeZone: ZONA, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
    const DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    const fmtMes = new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric' });
    const fmtDia = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const fmtCorto = new Intl.DateTimeFormat('es-MX', { weekday: 'short', day: 'numeric' });
    const fmtHora = new Intl.DateTimeFormat('es-MX', { hour: '2-digit', minute: '2-digit', hour12: false });

    const estado = { vista: 'mes', fecha: hoy(), citas: [] };
    const vista = document.getElementById('calVista');
    const titulo = document.getElementById('calTitulo');
    const aviso = document.getElementById('calEstado');
    const filtros = {
        ambito: document.getElementById('filtroAmbito'),
        especialista: document.getElementById('filtroEspecialista'),
        area: document.getElementById('filtroArea'),
    };
    filtros.ambito.value = cfg.ambito || (filtros.ambito.querySelector('option[value="general"]') ? 'general' : 'mias');

    /* ---------------------------------------------------------------- Fechas */
    /** Convierte un instante (ISO o milisegundos) en una fecha «de pared» con la hora de la clínica. */
    function enClinica(valor) {
        const p = Object.fromEntries(partesZona.formatToParts(new Date(valor)).map(x => [x.type, x.value]));
        return new Date(+p.year, +p.month - 1, +p.day, +p.hour, +p.minute, +p.second);
    }
    function ahoraClinica() { return enClinica(Date.now()); }
    function hoy() { const d = ahoraClinica(); d.setHours(0, 0, 0, 0); return d; }
    /** Fecha y hora local sin zona: el servidor la interpreta en la zona horaria de la clínica. */
    function local(d) { return `${iso(d)}T${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}:00`; }
    function sumarDias(d, n) { const r = new Date(d); r.setDate(r.getDate() + n); return r; }
    function inicioSemana(d) { const r = new Date(d); const dia = (r.getDay() + 6) % 7; r.setDate(r.getDate() - dia); r.setHours(0, 0, 0, 0); return r; }
    function mismoDia(a, b) { return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate(); }
    function iso(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; }
    function hhmm(d) { return fmtHora.format(d); }

    function rango() {
        if (estado.vista === 'mes') {
            const primero = new Date(estado.fecha.getFullYear(), estado.fecha.getMonth(), 1);
            const desde = inicioSemana(primero);
            return [desde, sumarDias(desde, 42)];
        }
        if (estado.vista === 'semana') { const d = inicioSemana(estado.fecha); return [d, sumarDias(d, 7)]; }
        return [estado.fecha, sumarDias(estado.fecha, 1)];
    }

    /* ---------------------------------------------------------------- Carga */
    async function cargar() {
        actualizarTitulo();
        if (estado.vista === 'disponibilidad') return pintarDisponibilidad();
        const [desde, hasta] = rango();
        const p = new URLSearchParams({ desde: local(desde), hasta: local(hasta), ambito: filtros.ambito.value });
        if (filtros.especialista.value) p.set('especialista', filtros.especialista.value);
        if (filtros.area.value) p.set('area', filtros.area.value);
        vista.classList.add('cargando');
        try {
            const r = await api(`${cfg.apiCitas}?${p}`);
            estado.citas = r.citas.map(c => ({ ...c, inicioD: enClinica(c.inicio), finD: enClinica(c.fin) }));
            aviso.textContent = `${estado.citas.length} cita(s) en el periodo.`;
        } catch (e) {
            estado.citas = [];
            aviso.textContent = e.message;
        }
        vista.classList.remove('cargando');
        estado.vista === 'mes' ? pintarMes() : pintarTiempo();
    }

    function actualizarTitulo() {
        if (estado.vista === 'mes') titulo.textContent = fmtMes.format(estado.fecha);
        else if (estado.vista === 'semana') {
            const d = inicioSemana(estado.fecha), f = sumarDias(d, 6);
            titulo.textContent = `${d.getDate()} – ${f.getDate()} de ${fmtMes.format(f)}`;
        } else titulo.textContent = fmtDia.format(estado.fecha);
    }

    function chip(c, compacto) {
        const quien = c.responsable ? c.responsable.split(' ').slice(0, 2).join(' ') : '';
        return `<button type="button" class="evento e-${c.estado} ${c.mia ? 'mia' : ''}" style="--color-area:${escapar(c.color || '')}" data-cita="${c.id}"
                title="${escapar(`${hhmm(c.inicioD)}–${hhmm(c.finD)} · ${c.paciente} · ${c.area} · ${c.estado_texto}`)}">
            <strong>${hhmm(c.inicioD)}</strong> ${escapar(c.paciente)}${compacto ? '' : `<br><span>${escapar(c.area)} · ${escapar(quien)}${c.coterapeuta ? ' +1' : ''}</span>`}
        </button>`;
    }

    /* ---------------------------------------------------------------- Vista mes */
    function pintarMes() {
        const [desde] = rango();
        const mes = estado.fecha.getMonth();
        let html = DIAS.map(d => `<div class="cal-dia-nombre">${d}</div>`).join('');
        for (let i = 0; i < 42; i++) {
            const d = sumarDias(desde, i);
            const delDia = estado.citas.filter(c => mismoDia(c.inicioD, d));
            const clases = ['cal-dia', d.getMonth() !== mes ? 'otro-mes' : '', mismoDia(d, hoy()) ? 'hoy' : '', d < hoy() ? 'pasado' : ''].join(' ');
            html += `<div class="${clases}" data-dia="${iso(d)}" role="button" tabindex="0" aria-label="${escapar(fmtDia.format(d))}: ${delDia.length} citas">
                <span class="num">${d.getDate()}</span>
                ${delDia.slice(0, 3).map(c => chip(c, true)).join('')}
                ${delDia.length > 3 ? `<span class="cal-mas">+${delDia.length - 3} más</span>` : ''}
            </div>`;
        }
        vista.innerHTML = `<div class="cal-mes">${html}</div>`;
    }

    /* ---------------------------------------------------------------- Vista semana / día */
    function pintarTiempo() {
        const dias = estado.vista === 'semana' ? [...Array(7)].map((_, i) => sumarDias(inicioSemana(estado.fecha), i)) : [estado.fecha];
        const visibles = estado.citas.filter(c => dias.some(d => mismoDia(c.inicioD, d)));
        const HORA_INICIO = Math.min(HORA_INICIO_BASE, ...visibles.map(c => c.inicioD.getHours()));
        const HORA_FIN = Math.max(HORA_FIN_BASE, ...visibles.map(c => c.finD.getHours() + (c.finD.getMinutes() > 0 ? 1 : 0)));
        estado.horaInicio = HORA_INICIO;
        const horas = [...Array(HORA_FIN - HORA_INICIO)].map((_, i) => `<div>${String(HORA_INICIO + i).padStart(2, '0')}:00</div>`).join('');
        let cab = '<div class="esquina"></div>';
        let columnas = '';
        dias.forEach(d => {
            cab += `<div class="cab ${mismoDia(d, hoy()) ? 'hoy' : ''}">${escapar(fmtCorto.format(d))}</div>`;
            const eventos = estado.citas.filter(c => mismoDia(c.inicioD, d)).map(c => {
                const ini = c.inicioD.getHours() + c.inicioD.getMinutes() / 60;
                const fin = c.finD.getHours() + c.finD.getMinutes() / 60;
                const top = Math.max(0, (ini - HORA_INICIO) * ALTO_HORA);
                const alto = Math.max(22, (fin - ini) * ALTO_HORA - 2);
                return chip(c, false).replace('style="', `style="top:${top}px;height:${alto}px;`);
            }).join('');
            let ahora = '';
            if (mismoDia(d, hoy())) {
                const n = ahoraClinica(); const h = n.getHours() + n.getMinutes() / 60;
                if (h >= HORA_INICIO && h <= HORA_FIN) ahora = `<div class="cal-ahora" style="top:${(h - HORA_INICIO) * ALTO_HORA}px"></div>`;
            }
            columnas += `<div class="cal-columna ${d < hoy() ? 'pasado' : ''}" data-dia="${iso(d)}" style="height:${(HORA_FIN - HORA_INICIO) * ALTO_HORA}px">${ahora}${eventos}</div>`;
        });
        vista.innerHTML = `<div class="cal-tiempo" style="--columnas:${dias.length}">${cab}<div class="cal-horas">${horas}</div>${columnas}</div>`;
    }

    /* ---------------------------------------------------------------- Disponibilidad */
    async function pintarDisponibilidad() {
        titulo.textContent = `Disponibilidad · ${fmtDia.format(estado.fecha)}`;
        vista.classList.add('cargando');
        try {
            const r = await api(`${cfg.apiDisponibilidadDia}?fecha=${iso(estado.fecha)}`);
            const total = (HORA_FIN_BASE - HORA_INICIO_BASE) * 60;
            const pos = t => { const [h, m] = t.split(':').map(Number); return Math.min(100, Math.max(0, ((h - HORA_INICIO_BASE) * 60 + m) / total * 100)); };
            let filas = `<div class="disp-nombre" style="background:var(--acento);border-top:0">Especialista</div><div class="disp-horas">${[...Array(HORA_FIN_BASE - HORA_INICIO_BASE)].map((_, i) => `<span>${HORA_INICIO_BASE + i}:00</span>`).join('')}</div>`;
            r.especialistas.forEach(e => {
                const bloques = e.bloques.map(b => `<span class="disp-bloque ${b.papel === 'Co-terapeuta' ? 'co' : ''}" style="left:${pos(b.inicio)}%;width:${pos(b.fin) - pos(b.inicio)}%" title="${escapar(`${b.inicio}–${b.fin} · ${b.paciente} · ${b.papel}`)}">${escapar(b.inicio)} ${escapar(b.paciente)}</span>`).join('');
                filas += `<div class="disp-nombre">${escapar(e.nombre)}<br><span class="texto-suave texto-peq">${e.bloques.length ? `${e.bloques.length} cita(s)` : 'Libre todo el día'}</span></div><div class="disp-linea" data-especialista="${e.id}">${bloques}</div>`;
            });
            vista.innerHTML = r.especialistas.length ? `<div class="disp">${filas}</div>` : '<div class="vacio-bloque">No hay especialistas activos.</div>';
            aviso.textContent = 'Bloques morados: responsable · rosas: co-terapeuta. Los espacios vacíos están disponibles.';
        } catch (e) { aviso.textContent = e.message; }
        vista.classList.remove('cargando');
    }

    /* ---------------------------------------------------------------- Navegación */
    function mover(dir) {
        const d = new Date(estado.fecha);
        if (estado.vista === 'mes') d.setMonth(d.getMonth() + dir, 1);
        else if (estado.vista === 'semana') d.setDate(d.getDate() + 7 * dir);
        else d.setDate(d.getDate() + dir);
        estado.fecha = d;
        cargar();
    }
    document.getElementById('calAnterior').addEventListener('click', () => mover(-1));
    document.getElementById('calSiguiente').addEventListener('click', () => mover(1));
    document.getElementById('calHoy').addEventListener('click', () => { estado.fecha = hoy(); cargar(); });
    document.querySelectorAll('[data-vista]').forEach(b => b.addEventListener('click', () => {
        estado.vista = b.dataset.vista;
        document.querySelectorAll('[data-vista]').forEach(x => x.classList.toggle('activa', x === b));
        cargar();
    }));
    Object.values(filtros).forEach(f => f.addEventListener('change', cargar));

    vista.addEventListener('click', e => {
        const ev = e.target.closest('[data-cita]');
        if (ev) { e.stopPropagation(); return abrirCita(ev.dataset.cita); }
        if (e.target.closest('.disp-bloque')) {
            aviso.textContent = 'Ese bloque ya está ocupado. Selecciona un espacio disponible.';
            return;
        }
        const linea = e.target.closest('.disp-linea');
        if (linea && formulario) {
            const box = linea.getBoundingClientRect();
            const porcentaje = Math.max(0, Math.min(1, (e.clientX - box.left) / box.width));
            const minutosDesdeInicio = Math.floor((porcentaje * (HORA_FIN_BASE - HORA_INICIO_BASE) * 60) / Number(cfg.intervalo)) * Number(cfg.intervalo);
            const total = HORA_INICIO_BASE * 60 + minutosDesdeInicio;
            const hora = `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
            abrirAgendar(iso(estado.fecha), hora);
            formulario.responsable_id.value = linea.dataset.especialista;
            formulario.responsable_id.dispatchEvent(new Event('change'));
            return;
        }
        const dia = e.target.closest('[data-dia]');
        if (dia && estado.vista === 'mes') {
            estado.fecha = new Date(dia.dataset.dia + 'T00:00:00');
            estado.vista = 'dia';
            document.querySelectorAll('[data-vista]').forEach(x => x.classList.toggle('activa', x.dataset.vista === 'dia'));
            return cargar();
        }
        // Clic en un hueco de la vista semana/día: prellenar el formulario de agendamiento.
        const col = e.target.closest('.cal-columna');
        if (col && formulario && col.dataset.dia >= iso(hoy())) {
            const y = e.clientY - col.getBoundingClientRect().top;
            const minutos = Math.floor((y / ALTO_HORA) * 60 / Number(cfg.intervalo)) * Number(cfg.intervalo);
            const h = (estado.horaInicio ?? HORA_INICIO_BASE) + Math.floor(minutos / 60), m = minutos % 60;
            const inicio = new Date(`${col.dataset.dia}T${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:00`);
            const fin = new Date(inicio.getTime() + Number(cfg.duracion) * 60000);
            const ocupada = estado.citas.find(c => inicio < c.finD && fin > c.inicioD);
            if (ocupada) {
                aviso.textContent = `Ese horario está ocupado por ${ocupada.paciente}. Selecciona otro bloque disponible.`;
                return;
            }
            abrirAgendar(col.dataset.dia, `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`);
        }
    });
    vista.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('[data-dia]')) e.target.click(); });

    /* ---------------------------------------------------------------- Detalle de cita */
    const dlg = document.getElementById('dlgCita');
    async function abrirCita(id) {
        try {
            const { cita: c } = await api(`${cfg.apiCita}/${id}`);
            document.getElementById('citaEtiqueta').textContent = `Cita #${c.id} · ${c.estado_texto}`;
            document.getElementById('citaTitulo').textContent = c.paciente;
            const i = enClinica(c.inicio), f = enClinica(c.fin);
            const fila = (k, v) => `<dt>${k}</dt><dd>${v}</dd>`;
            document.getElementById('citaCuerpo').innerHTML = `<dl class="datos">
                ${fila('Folio', escapar(c.folio))}
                ${fila('Fecha', escapar(fmtDia.format(i)))}
                ${fila('Horario', `${hhmm(i)} – ${hhmm(f)} (${c.duracion} min)`)}
                ${fila('Módulo', `<span class="chip-color" style="background:${escapar(c.color)}"></span>${escapar(c.area)}`)}
                ${fila('Responsable', escapar(c.responsable || '—'))}
                ${fila('Co-terapeuta', escapar(c.coterapeuta || (c.requiere_coterapeuta ? 'Requerido, sin asignar' : 'No requiere')))}
                ${fila('Estado', `<span class="estado estado-${escapar(c.situacion || c.estado)}">${escapar(c.estado_texto)}</span>`)}
                ${fila('Asistencia', c.asistencia === 'asistio' ? 'Asistió' : c.asistencia === 'no_asistio' ? 'No asistió' : 'Sin registrar')}
                ${fila('Bitácora', c.bitacora === 'registrada' ? 'Registrada' : c.bitacora === 'borrador' ? 'Borrador' : 'Pendiente')}
                ${c.observaciones ? fila('Observaciones', escapar(c.observaciones)) : ''}
                ${fila('Agendó', escapar(c.agendada_por || '—'))}
            </dl>`;
            const a = c.acciones;
            let botones = '';
            if (a.asistencia && ['programada'].includes(c.estado)) {
                // El servidor indica qué botón aplica según la hora (Asistió desde el inicio; No asistió tras 15 min).
                if (a.asistio) botones += `<button type="button" class="btn" data-asistencia="1" data-id="${c.id}">Asistió</button>`;
                if (a.no_asistio) botones += `<button type="button" class="btn-borde" data-asistencia="0" data-id="${c.id}">No asistió</button>`;
            }
            if (a.bitacora) botones += `<a class="btn-suave" href="${escapar(c.url_bitacora)}">Bitácora</a>`;
            if (a.expediente) botones += `<a class="btn-borde" href="${escapar(c.url_expediente)}">Expediente</a>`;
            botones += `<a class="btn" href="${escapar(c.url)}">${a.reagendar || a.cancelar || a.editar ? 'Gestionar cita' : 'Ver detalle'}</a>`;
            document.getElementById('citaAcciones').innerHTML = botones;
            dlg.showModal();
        } catch (e) { aviso.textContent = e.message; }
    }
    dlg.addEventListener('click', async e => {
        const b = e.target.closest('[data-asistencia]');
        if (!b) return;
        if (b.dataset.asistencia === '0' && !(await window.Clinica.confirmar('Se registrará la inasistencia del paciente.'))) return;
        b.disabled = true;
        try {
            await api(`${cfg.urlCita}/${b.dataset.id}/asistencia`, { method: 'POST', body: { asistio: b.dataset.asistencia === '1' } });
            dlg.close();
            cargar();
        } catch (err) { aviso.textContent = err.message; b.disabled = false; }
    });

    /* ---------------------------------------------------------------- Agendamiento */
    const panel = document.getElementById('panelAgendar');
    const formulario = document.getElementById('formAgendar');
    if (formulario) {
        const f = formulario;
        const buscar = document.getElementById('buscarPaciente');
        const resultados = document.getElementById('resultadosPaciente');
        const elegido = document.getElementById('pacienteElegido');
        const dispo = document.getElementById('estadoDisponibilidad');
        const errores = document.getElementById('erroresAgendar');
        const campoCo = document.getElementById('campoCo');
        let tBusqueda, tDispo;

        window.abrirAgendar = abrirAgendar;
        document.getElementById('abrirAgendar')?.addEventListener('click', () => abrirAgendar());
        document.getElementById('cerrarAgendar').addEventListener('click', () => { panel.classList.add('oculto'); raiz.classList.remove('con-formulario'); });

        buscar.addEventListener('input', () => {
            clearTimeout(tBusqueda);
            tBusqueda = setTimeout(async () => {
                const q = buscar.value.trim();
                if (q.length < 2) { resultados.classList.add('oculto'); return; }
                const r = await api(`${cfg.apiPacientes}?q=${encodeURIComponent(q)}`);
                resultados.innerHTML = r.pacientes.length
                    ? r.pacientes.map(p => `<button type="button" role="option" data-id="${p.id}" data-area="${p.area_id ?? ''}" data-nombre="${escapar(`${p.nombre} (${p.folio})`)}"><strong>${escapar(p.nombre)}</strong><br><span class="texto-suave texto-peq">${escapar(p.folio)} · ${escapar(p.edad)}${p.area ? ' · ' + escapar(p.area) : ''}</span></button>`).join('')
                    : '<div class="vacio" style="padding:12px">Sin resultados entre los expedientes activos.</div>';
                resultados.classList.remove('oculto');
            }, 300);
        });
        resultados.addEventListener('click', e => {
            const b = e.target.closest('button[data-id]');
            if (!b) return;
            f.paciente_id.value = b.dataset.id;
            if (b.dataset.area && !f.area_clinica_id.value) f.area_clinica_id.value = b.dataset.area;
            elegido.querySelector('span').textContent = b.dataset.nombre;
            elegido.classList.remove('oculto');
            buscar.classList.add('oculto');
            resultados.classList.add('oculto');
            revisarDisponibilidad();
        });
        document.getElementById('cambiarPaciente').addEventListener('click', () => {
            f.paciente_id.value = '';
            elegido.classList.add('oculto');
            buscar.classList.remove('oculto');
            buscar.value = '';
            buscar.focus();
        });

        f.requiere_coterapeuta.addEventListener('change', () => {
            campoCo.classList.toggle('oculto', !f.requiere_coterapeuta.checked);
            if (!f.requiere_coterapeuta.checked) f.coterapeuta_id.value = '';
            revisarDisponibilidad();
        });
        f.hora_inicio.addEventListener('change', () => {
            if (!f.hora_inicio.value) return;
            const [h, m] = f.hora_inicio.value.split(':').map(Number);
            const fin = h * 60 + m + Number(cfg.duracion);
            f.hora_fin.value = `${String(Math.floor(fin / 60) % 24).padStart(2, '0')}:${String(fin % 60).padStart(2, '0')}`;
        });
        ['fecha', 'hora_inicio', 'hora_fin', 'responsable_id', 'coterapeuta_id'].forEach(n => f[n].addEventListener('change', revisarDisponibilidad));

        function revisarDisponibilidad() {
            clearTimeout(tDispo);
            tDispo = setTimeout(async () => {
                if (!f.fecha.value || !f.hora_inicio.value || !f.hora_fin.value) return;
                const inicio = `${f.fecha.value}T${f.hora_inicio.value}`, fin = `${f.fecha.value}T${f.hora_fin.value}`;
                if (fin <= inicio) { pintarDispo('ocupado', 'La hora de término debe ser posterior a la de inicio.'); return; }
                try {
                    const p = new URLSearchParams({ inicio, fin });
                    if (f.paciente_id.value) p.set('paciente', f.paciente_id.value);
                    const r = await api(`${cfg.apiDisponibilidad}?${p}`);
                    const porId = Object.fromEntries(r.especialistas.map(e => [String(e.id), e]));
                    // Marca en los selectores a quienes ya están ocupados.
                    [f.responsable_id, f.coterapeuta_id].forEach(sel => [...sel.options].forEach(o => {
                        if (!o.value) return;
                        const e = porId[o.value];
                        o.textContent = e ? `${e.nombre}${e.ocupado ? ` — ocupado (${e.conflictos.join(', ')})` : ''}` : o.textContent;
                    }));
                    const problemas = [];
                    if (r.paciente_ocupado) problemas.push('El paciente ya tiene una cita en ese horario.');
                    const resp = porId[f.responsable_id.value];
                    if (resp?.ocupado) problemas.push(`${resp.nombre} ya tiene una cita en ese horario.`);
                    const co = porId[f.coterapeuta_id.value];
                    if (co?.ocupado) problemas.push(`${co.nombre} ya tiene una cita en ese horario.`);
                    if (f.coterapeuta_id.value && f.coterapeuta_id.value === f.responsable_id.value) problemas.push('El co-terapeuta no puede ser el responsable.');
                    const libres = r.especialistas.filter(e => !e.ocupado && e.puede_ser_responsable).length;
                    problemas.length ? pintarDispo('ocupado', problemas.join(' '))
                        : pintarDispo('libre', f.responsable_id.value ? 'Horario disponible para los especialistas seleccionados.' : `${libres} especialista(s) disponibles en ese horario.`);
                } catch (e) { pintarDispo('neutro', e.message); }
            }, 250);
        }
        function pintarDispo(tipo, texto) { dispo.className = `estado-disponibilidad ${tipo}`; dispo.textContent = texto; }

        f.addEventListener('submit', async e => {
            e.preventDefault();
            e.stopImmediatePropagation();
            f.querySelectorAll('[data-error]').forEach(s => s.textContent = '');
            errores.classList.add('oculto');
            const datos = Object.fromEntries(new FormData(f).entries());
            datos.requiere_coterapeuta = f.requiere_coterapeuta.checked;
            if (!datos.coterapeuta_id) delete datos.coterapeuta_id;
            const boton = f.querySelector('button[type=submit]');
            boton.disabled = true;
            try {
                const r = await api(cfg.urlAgendar, { method: 'POST', body: datos });
                errores.className = 'alerta alerta-exito';
                errores.innerHTML = `${escapar(r.message)} <a href="${escapar(r.url)}">Ver cita</a>`;
                errores.classList.remove('oculto');
                estado.fecha = new Date(`${datos.fecha}T00:00:00`);
                cargar();
                f.reset();
                document.getElementById('cambiarPaciente').click();
                campoCo.classList.add('oculto');
            } catch (err) {
                errores.className = 'alerta alerta-error';
                const lista = err.datos?.errors || {};
                Object.entries(lista).forEach(([campo, msgs]) => {
                    const destino = f.querySelector(`[data-error="${campo}"]`);
                    if (destino) destino.textContent = msgs[0];
                });
                errores.innerHTML = escapar(Object.keys(lista).length ? 'Revisa los campos marcados.' : err.message);
                errores.classList.remove('oculto');
            }
            boton.disabled = false;
        }, true);

        if (cfg.abrirAgendar) abrirAgendar();
    }

    function abrirAgendar(fecha, hora) {
        if (!formulario) return;
        panel.classList.remove('oculto');
        raiz.classList.add('con-formulario');
        if (fecha) formulario.fecha.value = fecha;
        if (hora) { formulario.hora_inicio.value = hora; formulario.hora_inicio.dispatchEvent(new Event('change')); }
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        document.getElementById('buscarPaciente').focus({ preventScroll: true });
    }

    cargar();
})();