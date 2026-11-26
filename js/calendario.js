const API_BASE_URL = '/api';
const calendarGrid = document.getElementById('calendarGrid');
const monthTitle = document.getElementById('monthTitle');
const calendarStatus = document.getElementById('calendarStatus');
const calendarWorkspace = document.getElementById('calendarWorkspace');
const appointmentFormPanel = document.getElementById('appointmentFormPanel');
const appointmentForm = document.getElementById('appointmentForm');
const appointmentTitle = document.getElementById('appointmentTitle');
const appointmentDate = document.getElementById('appointmentDate');
const patientSelect = document.getElementById('patientSelect');
const startTime = document.getElementById('startTime');
const endTime = document.getElementById('endTime');
const therapistSelect = document.getElementById('therapistSelect');
const cotherapistSelect = document.getElementById('cotherapistSelect');
const availabilityStatus = document.getElementById('availabilityStatus');
const formStatus = document.getElementById('formStatus');
const appointmentTabs = document.getElementById('appointmentTabs');
const sessionProfilePhoto = document.getElementById('sessionProfilePhoto');
const sessionProfileName = document.getElementById('sessionProfileName');
const calendarAuthorizationDialog = document.getElementById('calendarAuthorizationDialog');
const calendarAuthorizationForm = document.getElementById('calendarAuthorizationForm');
const OPENING_MINUTES = 7 * 60;
const CLOSING_MINUTES = 21 * 60;

let displayedMonth = new Date();
let selectedDate = '';
let selectedAppointmentIndex = null;
let appointmentsByDate = new Map();
let currentUser = null;
let canManageCalendar = false;
let pendingCalendarOperation = null;

async function loadCurrentUser() {
    sessionProfilePhoto.src = currentUser.fotoPerfil || currentUser.fotoUrl || 'img/icono.png';
    sessionProfileName.textContent = currentUser.nombreCompleto || currentUser.nombre || 'Usuario';
}

function isAssignedToCurrentUser(appointment) {
    const assignedIds = [appointment.terapeutaId, appointment.coterapeutaId, appointment.responsableId]
        .filter((id) => id !== undefined && id !== null).map(String);
    return assignedIds.includes(String(currentUser.id));
}

function formatDate(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function formatMonthTitle(date) {
    return new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric' }).format(date);
}

function mondayFirstIndex(date) {
    return (date.getDay() + 6) % 7;
}

function todayDate() {
    return formatDate(new Date());
}

function drawCalendar() {
    const year = displayedMonth.getFullYear();
    const month = displayedMonth.getMonth();
    const firstDay = new Date(year, month, 1);
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const previousMonthDays = new Date(year, month, 0).getDate();
    const startIndex = mondayFirstIndex(firstDay);
    const totalCells = Math.ceil((startIndex + daysInMonth) / 7) * 7;
    const today = todayDate();

    monthTitle.textContent = formatMonthTitle(displayedMonth);
    calendarGrid.innerHTML = '';

    for (let cell = 0; cell < totalCells; cell += 1) {
        const dayOffset = cell - startIndex;
        const dayNumber = dayOffset + 1;
        const date = new Date(year, month, dayNumber);
        const dateButton = document.createElement('button');
        const dateValue = formatDate(date);
        const isCurrentMonth = dayOffset >= 0 && dayOffset < daysInMonth;
        const isPastDate = dateValue < today;
        const dayAppointments = appointmentsByDate.get(dateValue) || [];

        dateButton.type = 'button';
        dateButton.className = `calendar-day${isCurrentMonth ? '' : ' is-outside-month'}${isPastDate ? ' is-past' : ''}${dateValue === today ? ' is-today' : ''}${dateValue === selectedDate ? ' is-selected' : ''}`;
        dateButton.disabled = !isCurrentMonth;
        dateButton.setAttribute('aria-label', `${date.getDate()} de ${formatMonthTitle(date)}${isPastDate ? ', solo consulta' : ''}`);
        dateButton.innerHTML = `<span>${isCurrentMonth ? dayNumber : (dayOffset < 0 ? previousMonthDays + dayOffset + 1 : dayOffset - daysInMonth + 1)}</span>${dayAppointments.length ? `<i aria-label="${dayAppointments.length} cita(s)">${dayAppointments.length}</i>` : ''}`;
        dateButton.addEventListener('click', () => selectDate(dateValue));
        calendarGrid.appendChild(dateButton);
    }
}

async function loadAppointments() {
    calendarStatus.textContent = 'Cargando citas...';
    const month = `${displayedMonth.getFullYear()}-${String(displayedMonth.getMonth() + 1).padStart(2, '0')}`;

    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/citas?mes=${month}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('No se pudieron cargar las citas.');
        let appointments = await response.json();
        if (!window.clinicaPermisos.has(currentUser, 'calendar.read') && window.clinicaPermisos.has(currentUser, 'calendar.own')) {
            appointments = appointments.filter(isAssignedToCurrentUser);
        }
        appointmentsByDate = new Map();
        appointments.forEach((appointment) => {
            const dateAppointments = appointmentsByDate.get(appointment.fecha) || [];
            dateAppointments.push(appointment);
            appointmentsByDate.set(appointment.fecha, dateAppointments);
        });
        calendarStatus.textContent = '';
    } catch (error) {
        appointmentsByDate = new Map();
        calendarStatus.textContent = 'No se pudieron cargar las citas desde el servidor.';
    }
    drawCalendar();
}

async function loadPatients() {
    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/pacientes`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('No se pudieron cargar los pacientes.');
        const patients = await response.json();
        patients.forEach((patient) => {
            const option = document.createElement('option');
            option.value = patient.id;
            option.textContent = patient.nombreCompleto;
            patientSelect.appendChild(option);
        });
    } catch (error) {
        patientSelect.innerHTML = '<option value="">No se pudieron cargar pacientes</option>';
        patientSelect.disabled = true;
    }
}

async function loadTherapists() {
    if (!canManageCalendar) return;
    try {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/coordinacion/terapeutas`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw new Error('No se pudieron cargar terapeutas.');
        const profiles = await response.json();
        const assignableProfiles = profiles.filter((profile) => window.clinicaPermisos.rolesFor(profile).some((role) => ['terapeuta', 'coterapeuta'].includes(role)));
        assignableProfiles.forEach((profile) => {
            const option = new Option(profile.nombreCompleto || profile.nombre || 'Terapeuta', profile.id);
            const profileRoles = window.clinicaPermisos.rolesFor(profile);
            if (profileRoles.includes('terapeuta')) therapistSelect.add(option.cloneNode(true));
            if (profileRoles.includes('coterapeuta')) cotherapistSelect.add(option);
        });
    } catch (error) {
        therapistSelect.innerHTML = '<option value="">No se pudieron cargar terapeutas</option>';
        therapistSelect.disabled = true;
    }
}

function selectDate(date) {
    selectedDate = date;
    appointmentDate.value = date;
    appointmentFormPanel.classList.add('is-visible');
    calendarWorkspace.classList.add('has-selection');
    const appointments = appointmentsByDate.get(date) || [];
    selectedAppointmentIndex = appointments.length ? 0 : null;
    renderAppointmentTabs();
    drawCalendar();
    configureAppointmentPanel();
}

function renderAppointmentTabs() {
    const appointments = appointmentsByDate.get(selectedDate) || [];
    const isPastDate = selectedDate < todayDate();
    appointmentTabs.innerHTML = '';

    appointments.forEach((appointment, index) => {
        const tab = document.createElement('button');
        tab.type = 'button';
        tab.className = `appointment-tab${selectedAppointmentIndex === index ? ' is-active' : ''}`;
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-selected', String(selectedAppointmentIndex === index));
        tab.textContent = `Cita ${index + 1} · ${appointment.horaInicio || '--:--'}`;
        tab.addEventListener('click', () => {
            selectedAppointmentIndex = index;
            renderAppointmentTabs();
            configureAppointmentPanel();
        });
        appointmentTabs.appendChild(tab);
    });

    if (canManageCalendar && !isPastDate) {
        const newTab = document.createElement('button');
        newTab.type = 'button';
        newTab.className = `appointment-tab appointment-tab-new${selectedAppointmentIndex === null ? ' is-active' : ''}`;
        newTab.setAttribute('role', 'tab');
        newTab.setAttribute('aria-selected', String(selectedAppointmentIndex === null));
        newTab.textContent = appointments.length ? '+ Agregar otra cita' : '+ Nueva cita';
        newTab.addEventListener('click', () => {
            selectedAppointmentIndex = null;
            renderAppointmentTabs();
            configureAppointmentPanel();
        });
        appointmentTabs.appendChild(newTab);
    }
}

function configureAppointmentPanel() {
    const selectedAppointments = appointmentsByDate.get(selectedDate) || [];
    const appointment = selectedAppointmentIndex === null ? null : selectedAppointments[selectedAppointmentIndex];
    const readOnly = !canManageCalendar || (!appointment && selectedDate < todayDate());
    const editableFields = appointmentForm.querySelectorAll('select, input:not([type="hidden"]), .time-step-button');
    const confirmButton = document.querySelector('.confirm-appointment');
    const deleteButton = document.getElementById('deleteAppointmentButton');

    appointmentForm.classList.toggle('is-readonly', readOnly);
    confirmButton.hidden = readOnly;
    confirmButton.textContent = appointment ? 'Guardar cambios' : 'Confirmar cita';
    deleteButton.hidden = readOnly || !appointment;
    editableFields.forEach((field) => {
        field.disabled = readOnly;
    });

    appointmentForm.reset();
    appointmentDate.value = selectedDate;
    if (readOnly) {
        appointmentTitle.textContent = appointment ? (selectedDate < todayDate() ? 'Cita realizada' : 'Cita agendada') : 'Sin cita realizada';
        formStatus.textContent = appointment ? 'Esta información es solo de consulta.' : 'No hay una cita registrada para esta fecha.';
        formStatus.className = 'status-message';
        if (appointment) {
            const patientName = appointment.pacienteNombre || appointment.nombrePaciente || '';
            if (appointment.pacienteId && patientName && ![...patientSelect.options].some((option) => option.value === String(appointment.pacienteId))) {
                patientSelect.add(new Option(patientName, appointment.pacienteId));
            }
            patientSelect.value = String(appointment.pacienteId || '');
            startTime.value = appointment.horaInicio || '';
            endTime.value = appointment.horaFin || '';
            document.getElementById('modules').value = appointment.modulos || '';
            document.getElementById('clinicArea').value = appointment.areaClinica || '';
            therapistSelect.value = String(appointment.terapeutaId || '');
            cotherapistSelect.value = String(appointment.coterapeutaId || '');
            const therapistName = appointment.terapeutaNombre || '';
            const cotherapistName = appointment.coterapeutaNombre || '';
            availabilityStatus.textContent = [patientName && `Paciente: ${patientName}`, therapistName && `Terapeuta: ${therapistName}`, cotherapistName && `Coterapeuta: ${cotherapistName}`].filter(Boolean).join(' · ');
        }
        return;
    }

    appointmentTitle.textContent = `${appointment ? 'Editar cita' : 'Nueva cita'} · ${new Intl.DateTimeFormat('es-MX', { dateStyle: 'long' }).format(new Date(`${selectedDate}T12:00:00`))}`;
    formStatus.textContent = '';
    availabilityStatus.textContent = '';
    if (appointment) {
        if (appointment.pacienteId && appointment.pacienteNombre && ![...patientSelect.options].some((option) => option.value === String(appointment.pacienteId))) {
            patientSelect.add(new Option(appointment.pacienteNombre, appointment.pacienteId));
        }
        patientSelect.value = String(appointment.pacienteId || '');
        startTime.value = appointment.horaInicio || '';
        endTime.value = appointment.horaFin || '';
        document.getElementById('modules').value = appointment.modulos || '';
        document.getElementById('clinicArea').value = appointment.areaClinica || '';
        therapistSelect.value = String(appointment.terapeutaId || '');
        cotherapistSelect.value = String(appointment.coterapeutaId || '');
    } else {
        startTime.focus();
    }
}

async function checkAvailability() {
    if (!canManageCalendar || !appointmentDate.value || !startTime.value || !endTime.value) return;
    availabilityStatus.textContent = 'Verificando disponibilidad...';
    try {
        const params = new URLSearchParams({ fecha: appointmentDate.value, horaInicio: startTime.value, horaFin: endTime.value });
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/citas/disponibilidad?${params}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('No se pudo verificar el horario.');
        const result = await response.json();
        availabilityStatus.textContent = result.disponible ? 'Horario disponible.' : 'Ese horario ya está ocupado.';
        availabilityStatus.className = `status-message ${result.disponible ? 'is-success' : 'is-error'}`;
    } catch (error) {
        availabilityStatus.textContent = 'No se pudo verificar la disponibilidad.';
        availabilityStatus.className = 'status-message is-error';
    }
}

async function requestCalendarAuthorization(description, operation) {
    if (!window.confirm(description)) return;
    if (!window.clinicaPermisos.isCoordinator(currentUser)) {
        await operation('');
        return;
    }
    document.getElementById('calendarAuthorizationDescription').textContent = description;
    document.getElementById('calendarCoordinatorPassword').value = '';
    document.getElementById('calendarAuthorizationStatus').textContent = '';
    pendingCalendarOperation = operation;
    calendarAuthorizationDialog.showModal();
}

async function saveCalendarAppointment(payload, appointment, coordinatorPassword) {
    const editing = Boolean(appointment);
    const path = editing ? `${API_BASE_URL}/citas/${encodeURIComponent(appointment.id)}` : `${API_BASE_URL}/citas`;
    const response = await window.clinicaPermisos.request(path, {
        method: editing ? 'PATCH' : 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ ...payload, ...(coordinatorPassword ? { coordinatorPassword } : {}) })
    });
    if (!response.ok) throw new Error('No se pudo guardar la cita.');
    formStatus.textContent = editing ? 'Cita actualizada correctamente.' : 'Cita confirmada correctamente.';
    formStatus.className = 'status-message is-success';
    selectedDate = '';
    selectedAppointmentIndex = null;
    appointmentFormPanel.classList.remove('is-visible');
    calendarWorkspace.classList.remove('has-selection');
    await loadAppointments();
}

async function deleteSelectedAppointment() {
    const appointments = appointmentsByDate.get(selectedDate) || [];
    const appointment = appointments[selectedAppointmentIndex];
    if (!appointment || !canManageCalendar) return;
    await requestCalendarAuthorization(`¿Eliminar la cita de ${appointment.pacienteNombre || 'este paciente'} el ${appointment.fecha} a las ${appointment.horaInicio}?`, async (coordinatorPassword) => {
        const response = await window.clinicaPermisos.request(`${API_BASE_URL}/citas/${encodeURIComponent(appointment.id)}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            ...(coordinatorPassword ? { body: JSON.stringify({ coordinatorPassword }) } : {})
        });
        if (!response.ok) throw new Error('No se pudo eliminar la cita.');
        calendarAuthorizationDialog.close();
        appointmentFormPanel.classList.remove('is-visible');
        calendarWorkspace.classList.remove('has-selection');
        selectedDate = '';
        selectedAppointmentIndex = null;
        await loadAppointments();
    });
}

appointmentForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!canManageCalendar) return;
    if (!appointmentDate.value || appointmentDate.value < todayDate()) {
        formStatus.textContent = 'Solo puedes agendar citas para hoy o fechas posteriores.';
        formStatus.className = 'status-message is-error';
        return;
    }
    formStatus.textContent = 'Guardando cita...';
    const payload = Object.fromEntries(new FormData(appointmentForm).entries());
    const existingAppointments = appointmentsByDate.get(payload.fecha) || [];
    const currentAppointment = selectedAppointmentIndex === null ? null : existingAppointments[selectedAppointmentIndex];
    const newStart = payload.horaInicio;
    const newEnd = payload.horaFin;
    const startMinutes = Number(newStart.slice(0, 2)) * 60 + Number(newStart.slice(3));
    const endMinutes = Number(newEnd.slice(0, 2)) * 60 + Number(newEnd.slice(3));
    if (startMinutes < OPENING_MINUTES || endMinutes > CLOSING_MINUTES) {
        formStatus.textContent = 'La clínica atiende únicamente de 07:00 a 21:00.';
        formStatus.className = 'status-message is-error';
        return;
    }
    const hasOverlap = existingAppointments.some((appointment) => appointment.id !== currentAppointment?.id && newStart < appointment.horaFin && newEnd > appointment.horaInicio);
    if (hasOverlap) {
        formStatus.textContent = 'Ese horario ya está ocupado. Elige otro horario del mismo día.';
        formStatus.className = 'status-message is-error';
        return;
    }
    if (newEnd <= newStart) {
        formStatus.textContent = 'La hora de culminación debe ser posterior a la hora de inicio.';
        formStatus.className = 'status-message is-error';
        return;
    }

    try {
        await requestCalendarAuthorization(currentAppointment ? '¿Confirmas los cambios de esta cita?' : '¿Confirmas el registro de esta cita?', async (password) => {
            await saveCalendarAppointment(payload, currentAppointment, password);
            calendarAuthorizationDialog.close();
        });
    } catch (error) {
        formStatus.textContent = 'No se pudo confirmar la cita. Intenta nuevamente.';
        formStatus.className = 'status-message is-error';
    }
});

document.getElementById('deleteAppointmentButton').addEventListener('click', deleteSelectedAppointment);
calendarAuthorizationForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!pendingCalendarOperation) return;
    const button = calendarAuthorizationForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
        await pendingCalendarOperation(document.getElementById('calendarCoordinatorPassword').value);
        pendingCalendarOperation = null;
        calendarAuthorizationDialog.close();
    } catch (error) {
        const status = document.getElementById('calendarAuthorizationStatus');
        status.textContent = error.message || 'No se pudo autorizar la acción.';
        status.className = 'status-message is-error';
    } finally {
        button.disabled = false;
        document.getElementById('calendarCoordinatorPassword').value = '';
    }
});
document.getElementById('closeCalendarAuthorization').addEventListener('click', () => {
    pendingCalendarOperation = null;
    calendarAuthorizationDialog.close();
});

[startTime, endTime].forEach((input) => input.addEventListener('change', checkAvailability));
document.querySelectorAll('.time-step-button').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.target);
        const currentMinutes = input.value ? (Number(input.value.slice(0, 2)) * 60) + Number(input.value.slice(3)) : 8 * 60;
        const nextMinutes = Math.min(CLOSING_MINUTES, Math.max(OPENING_MINUTES, currentMinutes + Number(button.dataset.step)));
        input.value = `${String(Math.floor(nextMinutes / 60)).padStart(2, '0')}:${String(nextMinutes % 60).padStart(2, '0')}`;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
});
document.getElementById('previousMonth').addEventListener('click', () => {
    displayedMonth = new Date(displayedMonth.getFullYear(), displayedMonth.getMonth() - 1, 1);
    loadAppointments();
});
document.getElementById('nextMonth').addEventListener('click', () => {
    displayedMonth = new Date(displayedMonth.getFullYear(), displayedMonth.getMonth() + 1, 1);
    loadAppointments();
});
document.getElementById('todayButton').addEventListener('click', () => {
    displayedMonth = new Date();
    loadAppointments();
});
document.getElementById('closeAppointmentForm').addEventListener('click', () => {
    appointmentFormPanel.classList.remove('is-visible');
    calendarWorkspace.classList.remove('has-selection');
    selectedDate = '';
    selectedAppointmentIndex = null;
    appointmentTabs.innerHTML = '';
    drawCalendar();
});

document.getElementById('toolbarToggle').addEventListener('click', () => {
    const toolbar = document.getElementById('quickToolbar');
    const collapsed = toolbar.classList.toggle('is-collapsed');
    const toggle = document.getElementById('toolbarToggle');
    toggle.textContent = collapsed ? '‹' : '›';
    toggle.setAttribute('aria-expanded', String(!collapsed));
    toggle.setAttribute('aria-label', collapsed ? 'Expandir barra de herramientas' : 'Contraer barra de herramientas');
});

async function initializeCalendar() {
    try {
        currentUser = await window.clinicaPermisos.getUser();
        canManageCalendar = window.clinicaPermisos.has(currentUser, 'calendar.manage');
        const canViewCalendar = canManageCalendar || window.clinicaPermisos.has(currentUser, 'calendar.read') || window.clinicaPermisos.has(currentUser, 'calendar.own');
        if (!canViewCalendar) throw Object.assign(new Error('No tienes permiso para consultar el calendario.'), { status: 403 });
        loadCurrentUser();
        drawCalendar();
        await Promise.all([loadAppointments(), loadPatients(), loadTherapists()]);
    } catch (error) {
        calendarStatus.textContent = error.message || 'No se pudo validar el acceso al calendario.';
        if (error.status === 401) window.location.href = 'login.html';
        appointmentFormPanel.hidden = true;
    }
}

initializeCalendar();
