(() => {
    'use strict';

    const $ = (selector) => document.querySelector(selector);
    const tbody = $('#patientsTableBody');
    const search = $('#patientSearch');
    const areaFilter = $('#patientAreaFilter');
    const areasDialog = $('#patientAreasDialog');
    const areasList = $('#patientAreasList');
    const areasMetric = $('#areasMetric');
    const areasStatus = $('#patientAreasStatus');
    const metricDialog = $('#patientMetricDialog');
    const metricTitle = $('#patientMetricTitle');
    const metricEyebrow = $('#patientMetricEyebrow');
    const metricDescription = $('#patientMetricDescription');
    const metricSummary = $('#patientMetricSummary');
    const metricList = $('#patientMetricList');
    const metricStatus = $('#patientMetricStatus');

    if (!tbody) return;

    const normalize = (value) => String(value || '').trim().toLocaleLowerCase('es-MX');
    const getPatientRows = () => [...tbody.querySelectorAll('tr')].filter((row) =>
        row.querySelectorAll('td').length >= 7 &&
        !/no hay pacientes|no se pudo conectar|cargando pacientes/i.test(row.innerText)
    );
    const getRowData = (row) => ({
        row,
        name: row.cells[0]?.textContent.trim() || 'Paciente sin nombre',
        area: row.cells[1]?.textContent.trim() || 'Sin área asignada',
        date: row.cells[2]?.textContent.trim() || 'Sin fecha',
        time: row.cells[3]?.textContent.trim() || '—',
        registeredBy: row.cells[4]?.textContent.trim() || '—',
        infoButton: row.querySelector('[data-action="info"]'),
        logButton: row.querySelector('[data-action="bitacora"]')
    });

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, (char) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[char]);
    }

    function updateCounts() {
        const rows = getPatientRows();
        const count = rows.length;
        const patientMetric = $('#patientMetric');
        const recordMetric = $('#recordMetric');
        if (patientMetric) patientMetric.textContent = String(count);
        // En el diseño actual, cada paciente registrado tiene un expediente asociado.
        if (recordMetric) recordMetric.textContent = String(count);

        const counts = new Map();
        rows.forEach((row) => {
            const area = (row.cells[1]?.textContent || '').trim();
            if (!area || normalize(area) === 'sin área asignada') return;
            counts.set(area, (counts.get(area) || 0) + 1);
        });
        if (areasMetric) areasMetric.textContent = String(counts.size);
        renderAreas(counts);
    }

    function openMetricDialog(kind) {
        const rows = getPatientRows().map(getRowData);
        if (!metricDialog) return;
        metricList.innerHTML = '';
        metricSummary.innerHTML = '';
        metricStatus.textContent = '';

        const configs = {
            patients: {
                eyebrow: 'DIRECTORIO CLÍNICO',
                title: 'Pacientes registrados',
                description: 'Consulta el registro y abre directamente el expediente o la bitácora de cada paciente.',
                summary: `${rows.length} paciente${rows.length === 1 ? '' : 's'} en el directorio`,
                empty: 'No hay pacientes disponibles. Cuando registres pacientes, aparecerán aquí.',
                actionLabel: 'Ver expediente', action: 'info'
            },
            records: {
                eyebrow: 'EXPEDIENTES',
                title: 'Expedientes registrados',
                description: 'Cada paciente tiene una ficha clínica. Abre una ficha para revisar sus datos, motivo de consulta y diagnóstico registrado.',
                summary: `${rows.length} expediente${rows.length === 1 ? '' : 's'} asociado${rows.length === 1 ? '' : 's'} a pacientes`,
                empty: 'Todavía no hay expedientes porque no hay pacientes registrados.',
                actionLabel: 'Abrir expediente', action: 'info'
            },
            logs: {
                eyebrow: 'SEGUIMIENTO CLÍNICO',
                title: 'Seleccionar paciente para bitácora',
                description: 'Elige un paciente para abrir su historial de seguimiento. Las entradas y citas disponibles se consultan en la bitácora individual.',
                summary: `${rows.length} paciente${rows.length === 1 ? '' : 's'} disponible${rows.length === 1 ? '' : 's'} para consultar`,
                empty: 'No hay pacientes para consultar. Registra uno primero.',
                actionLabel: 'Abrir bitácora', action: 'bitacora'
            }
        };
        const config = configs[kind];
        metricEyebrow.textContent = config.eyebrow;
        metricTitle.textContent = config.title;
        metricDescription.textContent = config.description;
        metricSummary.innerHTML = `<strong>${escapeHtml(config.summary)}</strong>`;

        if (!rows.length) {
            metricList.innerHTML = `<div class="metric-empty"><span aria-hidden="true">ⓘ</span><p>${escapeHtml(config.empty)}</p><button type="button" class="primary-button" data-register-patient>＋ Registrar paciente</button></div>`;
            metricList.querySelector('[data-register-patient]')?.addEventListener('click', () => {
                metricDialog.close();
                $('#togglePatientForm')?.click();
            });
        } else {
            metricList.innerHTML = rows.map((patient, index) => `
                <article class="metric-patient-row">
                    <div class="metric-patient-avatar" aria-hidden="true">${escapeHtml(initials(patient.name))}</div>
                    <div class="metric-patient-main">
                        <strong>${escapeHtml(patient.name)}</strong>
                        <span>${escapeHtml(patient.area)}</span>
                        <small>Registro: ${escapeHtml(patient.date)} · ${escapeHtml(patient.time)}</small>
                    </div>
                    <button class="secondary-button metric-row-action" type="button" data-row-index="${index}">${config.actionLabel}</button>
                </article>
            `).join('');
            metricList.querySelectorAll('[data-row-index]').forEach((button) => {
                button.addEventListener('click', () => {
                    const patient = rows[Number(button.dataset.rowIndex)];
                    const target = config.action === 'info' ? patient.infoButton : patient.logButton;
                    if (!target) {
                        metricStatus.textContent = config.action === 'info'
                            ? 'No se encontró la acción para abrir este expediente.'
                            : 'No se encontró la acción para abrir esta bitácora.';
                        return;
                    }
                    metricDialog.close();
                    target.click();
                });
            });
        }
        metricDialog.showModal();
    }

    function initials(name) {
        return String(name).split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || 'P';
    }

    function renderAreas(counts) {
        if (!areasList) return;
        if (!counts.size) {
            areasList.innerHTML = '<p class="areas-empty">Todavía no hay pacientes con un área clínica asignada.</p>';
            if (areasStatus) areasStatus.textContent = 'Cuando existan pacientes clasificados por especialidad, aparecerán aquí.';
            return;
        }
        if (areasStatus) areasStatus.textContent = `${[...counts.values()].reduce((total, value) => total + value, 0)} pacientes con área asignada.`;
        areasList.innerHTML = [...counts.entries()]
            .sort(([a], [b]) => a.localeCompare(b, 'es'))
            .map(([area, count]) => `
                <button type="button" class="patient-area-option" data-area="${escapeHtml(area)}">
                    <span>${escapeHtml(area)}</span><strong>${count}</strong>
                    <small>${count === 1 ? 'paciente' : 'pacientes'} · Ver casos de esta área</small>
                </button>`).join('');

        areasList.querySelectorAll('[data-area]').forEach((button) => {
            button.addEventListener('click', () => {
                const area = button.dataset.area;
                if (areaFilter) {
                    let option = [...areaFilter.options].find((item) => normalize(item.value) === normalize(area));
                    if (!option) {
                        option = new Option(area, area);
                        areaFilter.add(option);
                    }
                    areaFilter.value = option.value;
                    areaFilter.dispatchEvent(new Event('change', { bubbles: true }));
                }
                areasDialog?.close();
                const directory = $('.dashboard-directory');
                directory?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                const directoryStatus = $('#directoryStatus');
                if (directoryStatus) directoryStatus.textContent = `Directorio filtrado por el área: ${area}.`;
            });
        });
    }

    $('#metricPatientsAction')?.addEventListener('click', () => openMetricDialog('patients'));
    $('#metricRecordsAction')?.addEventListener('click', () => openMetricDialog('records'));
    $('#metricLogAction')?.addEventListener('click', () => openMetricDialog('logs'));
    $('#metricAreasAction')?.addEventListener('click', () => {
        updateCounts();
        if (areasDialog && !areasDialog.open) areasDialog.showModal();
    });

    $('#refreshPatients')?.addEventListener('click', () => window.setTimeout(updateCounts, 300));
    if ('MutationObserver' in window) {
        new MutationObserver(updateCounts).observe(tbody, { childList: true, subtree: true, characterData: true });
    }
    search?.addEventListener('input', () => window.setTimeout(updateCounts, 0));
    areaFilter?.addEventListener('change', () => window.setTimeout(updateCounts, 0));
    updateCounts();
})();