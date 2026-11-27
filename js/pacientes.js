const API_BASE_URL = '/api';
const patientForm = document.getElementById('patientForm');
const patientsTableBody = document.getElementById('patientsTableBody');
const directoryStatus = document.getElementById('directoryStatus');
const formStatus = document.getElementById('formStatus');
const patientCount = document.getElementById('patientCount');
const patientDetailsDialog = document.getElementById('patientDetailsDialog');
const detailsName = document.getElementById('detailsName');
const detailsBody = document.getElementById('detailsBody');
const diagnosisPdf = document.getElementById('diagnosticoPdf');
const pdfPreview = document.getElementById('pdfPreview');
const photoInput = document.getElementById('fotoPerfil');
const photoPreview = document.getElementById('photoPreview');
const diagnosisInput = document.getElementById('diagnostico');
const noDiagnosisInput = document.getElementById('sinDiagnostico');
const patientEditDialog = document.getElementById('patientEditDialog');
const patientEditForm = document.getElementById('patientEditForm');
const patientLogDialog = document.getElementById('patientLogDialog');
const bitacoraForm = document.getElementById('bitacoraForm');
const patientAuthorizationDialog = document.getElementById('patientAuthorizationDialog');
const patientAuthorizationForm = document.getElementById('patientAuthorizationForm');
let currentUser = null;
let selectedPatient = null;
let assignedAppointments = [];
let pendingPatientAction = null;

function formatDate(value) {
    if (!value) return 'No registrado';
    return new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium' }).format(new Date(value));
}

function formatTime(value) {
    return value ? String(value).slice(0, 5) : 'No registrado';
}

function showPatientDetails(patient) {
    selectedPatient = patient;
    detailsName.textContent = patient.nombreCompleto || 'Información completa';
    const fields = [
        ['Nombre completo', patient.nombreCompleto],
        ['Fecha de nacimiento', formatDate(patient.fechaNacimiento)],
        ['Nombre del tutor', patient.nombreTutor],
        ['Motivo de consulta', patient.motivoConsulta],
        ['Diagnóstico', patient.diagnostico || 'Sin diagnóstico'],
        ['Teléfono del tutor', patient.telefonoTutor],
        ['Teléfono de casa', patient.telefonoCasa],
        ['Correo del tutor', patient.correoTutor],
        ['Dirección', patient.direccion],
        ['Registrado el', `${formatDate(patient.fechaRegistro)} ${formatTime(patient.horaRegistro)}`],
        ['Ingresó', patient.ingresadoPor || patient.usuarioRegistro]
    ];
    detailsBody.innerHTML = fields.map(([label, value]) => `
        <div class="detail-row"><span>${label}</span><strong>${value || 'No registrado'}</strong></div>
    `).join('');
    document.getElementById('editPatientButton').hidden = !window.clinicaPermisos.has(currentUser, 'patient.update');
    document.getElementById('deletePatientButton').hidden = !window.clinicaPermisos.has(currentUser, 'patient.delete');
    patientDetailsDialog.showModal();
}

function renderPatients(patients) {
    patientCount.textContent = `${patients.length} paciente${patients.length === 1 ? '' : 's'}`;
    if (!patients.length) {
        patientsTableBody.innerHTML = '<tr><td colspan="7">No hay pacientes registrados.</td></tr>';
        return;
    }
    patientsTableBody.innerHTML = patients.map((patient) => `
        <tr>
            <td>${patient.nombreCompleto || 'No registrado'}</td>
            <td>${patient.area || patient.areaClinica || patient.especialidad || 'Sin área asignada'}</td>
            <td>${formatDate(patient.fechaRegistro)}</td>
            <td>${formatTime(patient.horaRegistro)}</td>
            <td>${patient.ingresadoPor || patient.usuarioRegistro || 'No registrado'}</td>
            <td><button class="info-button" type="button" data-action="info" data-patient-id="${patient.id}">Ver información</button></td>
            <td><button class="log-button" type="button" data-action="bitacora" data-patient-id="${patient.id}">Bitácora</button></td>
        </tr>
    `).join('');

    patientsTableBody.querySelectorAll('[data-action]').forEach((button) => {
        button.addEventListener('click', () => {
            if (button.dataset.action === 'info') loadPatientDetails(button.dataset.patientId);
            else openBitacora(button.dataset.patientId);
        });
    });
}

async function loadPatients() {
    directoryStatus.textContent = 'Cargando pacientes...';
    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('No se pudieron cargar los pacientes.');
        const patients = await response.json();
        renderPatients(patients);
        directoryStatus.textContent = '';
    } catch (error) {
        patientCount.textContent = 'Sin conexión';
        patientsTableBody.innerHTML = '<tr><td colspan="7">No se pudo conectar con el directorio.</td></tr>';
        directoryStatus.textContent = 'Los pacientes deben cargarse desde el servidor PostgreSQL.';
        directoryStatus.className = 'status-message is-error';
    }
}

async function loadPatientDetails(patientId) {
    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes/${encodeURIComponent(patientId)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('No se pudo cargar el expediente.');
        showPatientDetails(await response.json());
    } catch (error) {
        directoryStatus.textContent = 'No se pudo cargar la información completa del paciente.';
        directoryStatus.className = 'status-message is-error';
    }
}

function askCoordinatorApproval(description, action) {
    if (!window.confirm(description)) return;
    document.getElementById('patientAuthorizationDescription').textContent = description;
    document.getElementById('patientCoordinatorPassword').value = '';
    document.getElementById('patientAuthorizationStatus').textContent = '';
    pendingPatientAction = action;
    patientAuthorizationDialog.showModal();
}

function openPatientEditor() {
    if (!selectedPatient || !window.clinicaPermisos.has(currentUser, 'patient.update')) return;
    const fields = {
        editPatientName: selectedPatient.nombreCompleto,
        editPatientBirth: selectedPatient.fechaNacimiento,
        editTutorName: selectedPatient.nombreTutor,
        editReason: selectedPatient.motivoConsulta,
        editDiagnosis: selectedPatient.diagnostico,
        editTutorPhone: selectedPatient.telefonoTutor,
        editHomePhone: selectedPatient.telefonoCasa,
        editTutorEmail: selectedPatient.correoTutor,
        editAddress: selectedPatient.direccion
    };
    Object.entries(fields).forEach(([id, value]) => { document.getElementById(id).value = value || ''; });
    document.getElementById('patientEditStatus').textContent = '';
    patientDetailsDialog.close();
    patientEditDialog.showModal();
}

async function deleteSelectedPatient() {
    if (!selectedPatient || !window.clinicaPermisos.has(currentUser, 'patient.delete')) return;
    const patient = selectedPatient;
    askCoordinatorApproval(`¿Eliminar el expediente de ${patient.nombreCompleto}? Confirma con la contraseña del coordinador.`, async (password) => {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes/${encodeURIComponent(patient.id)}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ coordinatorPassword: password })
        });
        if (!response.ok) throw new Error('No se pudo eliminar el expediente.');
        patientAuthorizationDialog.close();
        patientDetailsDialog.close();
        await loadPatients();
        directoryStatus.textContent = 'Paciente eliminado.';
    });
}

function appendLogCell(row, value) {
    const cell = document.createElement('td');
    cell.textContent = value || 'No registrado';
    row.appendChild(cell);
}

function renderBitacora(records) {
    const rows = document.getElementById('bitacoraRows');
    rows.replaceChildren();
    if (!records.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 8;
        cell.textContent = 'No hay seguimientos registrados.';
        row.appendChild(cell);
        rows.appendChild(row);
        return;
    }
    records.forEach((record) => {
        const row = document.createElement('tr');
        appendLogCell(row, record.horaIngreso || record.horaInicio);
        appendLogCell(row, record.horaSalida || record.horaFin);
        appendLogCell(row, record.nombrePaciente || selectedPatient.nombreCompleto);
        appendLogCell(row, record.areaAtencion || record.especialidad || record.area);
        appendLogCell(row, record.modulo);
        appendLogCell(row, record.objetivoTrabajado);
        appendLogCell(row, record.descripcionActividad);
        appendLogCell(row, record.responsable?.nombreCompleto || record.responsableNombre || record.responsable);
        rows.appendChild(row);
    });
}

function updateAppointmentSummary() {
    const appointment = assignedAppointments.find((item) => String(item.id) === document.getElementById('logAppointmentSelect').value);
    const summary = document.getElementById('logAppointmentSummary');
    if (!appointment) {
        summary.textContent = '';
        return;
    }
    summary.textContent = `Ingreso ${formatTime(appointment.horaInicio)} · salida ${formatTime(appointment.horaFin)} · ${appointment.especialidad || appointment.areaAtencion || appointment.areaClinica || 'Área pendiente'} · ${appointment.modulo || appointment.modulos || 'Módulo pendiente'}`;
}

async function openBitacora(patientId, refresh = false) {
    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes/${encodeURIComponent(patientId)}/bitacora`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw new Error('No se pudo cargar la bitácora.');
        const payload = await response.json();
        selectedPatient = payload.paciente || await fetchPatient(patientId);
        const records = payload.registros || payload.bitacora || [];
        assignedAppointments = payload.citasAsignadas || [];
        document.getElementById('logPatientName').textContent = `Bitácora · ${selectedPatient.nombreCompleto}`;
        document.getElementById('bitacoraStatus').textContent = '';
        renderBitacora(records);
        const select = document.getElementById('logAppointmentSelect');
        select.replaceChildren(new Option('Selecciona una cita asignada', ''));
        const writableAppointments = assignedAppointments.filter((appointment) => appointment.puedeRegistrarBitacora === true || (
            window.clinicaPermisos.has(currentUser, 'bitacora.write') &&
            [appointment.terapeutaId, appointment.coterapeutaId, appointment.responsableId].map(String).includes(String(currentUser.id))
        ));
        writableAppointments.forEach((appointment) => {
            const label = `${appointment.fecha || ''} · ${formatTime(appointment.horaInicio)}-${formatTime(appointment.horaFin)} · ${appointment.modulo || appointment.modulos || 'Cita'}`;
            select.add(new Option(label, appointment.id));
        });
        bitacoraForm.hidden = !writableAppointments.length;
        document.getElementById('logAppointmentSummary').textContent = writableAppointments.length ? 'El horario, paciente, área y módulo provienen de la cita asignada.' : '';
        if (!refresh && !patientLogDialog.open) patientLogDialog.showModal();
    } catch (error) {
        directoryStatus.textContent = error.message || 'No se pudo abrir la bitácora.';
        directoryStatus.className = 'status-message is-error';
    }
}

async function fetchPatient(patientId) {
    const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes/${encodeURIComponent(patientId)}`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
    });
    if (!response.ok) throw new Error('No se pudo cargar el paciente.');
    return response.json();
}

patientEditForm.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!selectedPatient || !window.clinicaPermisos.has(currentUser, 'patient.update')) return;
    const changes = Object.fromEntries(new FormData(patientEditForm).entries());
    const patient = selectedPatient;
    askCoordinatorApproval(`¿Guardar los cambios del expediente de ${patient.nombreCompleto}?`, async (password) => {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes/${encodeURIComponent(patient.id)}`, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ ...changes, coordinatorPassword: password })
        });
        if (!response.ok) throw new Error('No se pudieron guardar los cambios.');
        patientEditDialog.close();
        await loadPatients();
        directoryStatus.textContent = 'Paciente actualizado.';
    });
});

bitacoraForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const citaId = document.getElementById('logAppointmentSelect').value;
    if (!selectedPatient || !citaId || !window.clinicaPermisos.has(currentUser, 'bitacora.write')) return;
    const payload = Object.fromEntries(new FormData(bitacoraForm).entries());
    const status = document.getElementById('bitacoraStatus');
    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes/${encodeURIComponent(selectedPatient.id)}/bitacora`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(payload)
        });
        if (!response.ok) throw new Error('No se pudo guardar el seguimiento.');
        bitacoraForm.reset();
        await openBitacora(selectedPatient.id, true);
        status.textContent = 'Seguimiento guardado.';
    } catch (error) {
        status.textContent = error.message;
        status.className = 'status-message is-error';
    }
});

document.getElementById('logAppointmentSelect').addEventListener('change', updateAppointmentSummary);
document.getElementById('editPatientButton').addEventListener('click', openPatientEditor);
document.getElementById('deletePatientButton').addEventListener('click', deleteSelectedPatient);
patientAuthorizationForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!pendingPatientAction) return;
    const button = patientAuthorizationForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
        await pendingPatientAction(document.getElementById('patientCoordinatorPassword').value);
        pendingPatientAction = null;
        patientAuthorizationDialog.close();
    } catch (error) {
        const status = document.getElementById('patientAuthorizationStatus');
        status.textContent = error.message || 'No se pudo completar la acción.';
        status.className = 'status-message is-error';
    } finally {
        button.disabled = false;
        document.getElementById('patientCoordinatorPassword').value = '';
    }
});
document.querySelectorAll('[data-close]').forEach((button) => {
    button.addEventListener('click', () => document.getElementById(button.dataset.close).close());
});

diagnosisPdf.addEventListener('change', () => {
    const file = diagnosisPdf.files[0];
    if (!file) {
        pdfPreview.src = '';
        return;
    }
    if (file.type !== 'application/pdf') {
        diagnosisPdf.value = '';
        pdfPreview.src = '';
        formStatus.textContent = 'Selecciona un archivo PDF válido.';
        formStatus.className = 'status-message is-error';
        return;
    }
    pdfPreview.src = URL.createObjectURL(file);
});

photoInput.addEventListener('change', () => {
    const file = photoInput.files[0];
    if (!file) {
        photoPreview.src = 'img/icono.png';
        return;
    }
    if (!file.type.startsWith('image/')) {
        photoInput.value = '';
        photoPreview.src = 'img/icono.png';
        formStatus.textContent = 'Selecciona una imagen válida.';
        formStatus.className = 'status-message is-error';
        return;
    }
    photoPreview.src = URL.createObjectURL(file);
});

noDiagnosisInput.addEventListener('change', () => {
    diagnosisInput.disabled = noDiagnosisInput.checked;
    if (noDiagnosisInput.checked) diagnosisInput.value = '';
});

patientForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    formStatus.textContent = 'Guardando paciente...';
    formStatus.className = 'status-message';
    const formData = new FormData(patientForm);
    formData.set('sinDiagnostico', String(noDiagnosisInput.checked));

    if (!window.clinicaPermisos.has(currentUser, 'patient.create')) return;

    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            body: formData
        });
        if (!response.ok) throw new Error('No se pudo guardar el paciente.');
        patientForm.reset();
        diagnosisInput.disabled = false;
        pdfPreview.src = '';
        photoPreview.src = 'img/icono.png';
        formStatus.textContent = 'Paciente registrado correctamente.';
        formStatus.className = 'status-message is-success';
        await loadPatients();
    } catch (error) {
        formStatus.textContent = 'No se pudo guardar el paciente. Intenta nuevamente.';
        formStatus.className = 'status-message is-error';
    }
});

document.getElementById('closeDetails').addEventListener('click', () => patientDetailsDialog.close());
document.getElementById('toolbarToggle').addEventListener('click', () => {
    const toolbar = document.getElementById('quickToolbar');
    const collapsed = toolbar.classList.toggle('is-collapsed');
    const toggle = document.getElementById('toolbarToggle');
    toggle.textContent = collapsed ? '‹' : '›';
    toggle.setAttribute('aria-expanded', String(!collapsed));
    toggle.setAttribute('aria-label', collapsed ? 'Expandir barra de herramientas' : 'Contraer barra de herramientas');
});

async function initializePatients() {
    try {
        currentUser = await window.clinicaPermisos.getUser();
        if (!window.clinicaPermisos.has(currentUser, 'patient.read')) {
            throw Object.assign(new Error('No tienes permiso para consultar pacientes.'), { status: 403 });
        }
        if (!window.clinicaPermisos.has(currentUser, 'patient.create')) {
            document.querySelector('.patient-form-panel').hidden = true;
        }
        await loadPatients();
    } catch (error) {
        directoryStatus.textContent = error.message || 'No se pudo validar tu acceso.';
        directoryStatus.className = 'status-message is-error';
        if (error.status === 401) window.location.href = 'login.html';
    }
}

initializePatients();


// Controles visuales del directorio: búsqueda, filtro y alta de pacientes.
(() => {
    const search = document.getElementById('patientSearch');
    const areaFilter = document.getElementById('patientAreaFilter');
    const panel = document.getElementById('newPatientPanel');
    const toggle = document.getElementById('togglePatientForm');
    const close = document.getElementById('closePatientForm');
    const refresh = document.getElementById('refreshPatients');
    const tbody = document.getElementById('patientsTableBody');
    const countMetric = document.getElementById('patientMetric');
    const recordMetric = document.getElementById('recordMetric');
    function filterRows() {
        if (!tbody) return;
        const q = (search?.value || '').trim().toLocaleLowerCase('es-MX');
        const area = (areaFilter?.value || '').toLocaleLowerCase('es-MX');
        let visible = 0;
        [...tbody.querySelectorAll('tr')].forEach(row => {
            const text = row.innerText.toLocaleLowerCase('es-MX');
            const cells = row.querySelectorAll('td');
            const rowArea = (cells[1]?.innerText || '').toLocaleLowerCase('es-MX');
            const show = (!q || text.includes(q)) && (!area || rowArea.includes(area));
            row.hidden = !show; if (show && cells.length > 1) visible++;
        });
    }
    function syncMetrics() {
        if (!tbody) return;
        const rows = [...tbody.querySelectorAll('tr')].filter(r => r.querySelectorAll('td').length > 1);
        if (countMetric) countMetric.textContent = rows.length ? String(rows.length) : '0';
        if (recordMetric) recordMetric.textContent = rows.length ? String(rows.length) : '0';
        if (areaFilter) {
            const previous = areaFilter.value;
            const areas = [...new Set(rows.map(r => r.querySelectorAll('td')[1]?.innerText.trim()).filter(a => a && a !== 'Sin área asignada'))].sort((a,b)=>a.localeCompare(b,'es'));
            areaFilter.innerHTML = '<option value="">Todas las áreas</option>' + areas.map(a => `<option value="${a.replaceAll('&','&amp;').replaceAll('"','&quot;')}">${a}</option>`).join('');
            areaFilter.value = previous;
        }
        filterRows();
    }
    toggle?.addEventListener('click', () => { panel.hidden = !panel.hidden; if (!panel.hidden) panel.scrollIntoView({behavior:'smooth',block:'start'}); });
    close?.addEventListener('click', () => { panel.hidden = true; });
    refresh?.addEventListener('click', () => window.location.reload());
    search?.addEventListener('input', filterRows); areaFilter?.addEventListener('change', filterRows);
    if (tbody) new MutationObserver(syncMetrics).observe(tbody,{childList:true,subtree:true});
    syncMetrics();
})();
