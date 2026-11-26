const API_BASE_URL = '/api';
const profileGrid = document.getElementById('profileGrid');
const directoryCount = document.getElementById('directoryCount');
const pageStatus = document.getElementById('pageStatus');
const profileDialog = document.getElementById('profileDialog');
const appointmentDialog = document.getElementById('appointmentDialog');
const authorizationDialog = document.getElementById('authorizationDialog');
const profileForm = document.getElementById('profileForm');
const appointmentForm = document.getElementById('appointmentForm');
const authorizationForm = document.getElementById('authorizationForm');
let therapists = [];
let selectedTherapist = null;
let selectedAppointment = null;
let pendingOperation = null;
let currentUser = null;
let canManageProfiles = false;

async function api(path, options = {}) {
    const response = await fetch(`${API_BASE_URL}${path}`, {
        credentials: 'same-origin',
        ...options,
        headers: { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...options.headers }
    });
    const payload = response.status === 204 ? null : await response.json().catch(() => null);
    if (!response.ok) {
        const error = new Error(payload?.message || 'No se pudo completar la solicitud.');
        error.status = response.status;
        throw error;
    }
    return payload;
}

function roleName(value) {
    const normalized = window.clinicaPermisos.normalizeRole(value);
    return ({ coordinador: 'Coordinador', titular: 'Titular', administrativo: 'Administrativo', terapeuta: 'Terapeuta', coterapeuta: 'Coterapeuta' })[normalized] || 'Sin rol';
}

function personRoles(person) {
    return window.clinicaPermisos.rolesFor(person);
}

function setStatus(element, message, isError = false) {
    element.textContent = message;
    element.classList.toggle('is-error', isError);
}

function makeCell(row, value) {
    const cell = document.createElement('td');
    cell.textContent = value || 'No registrado';
    row.appendChild(cell);
    return cell;
}

async function requireCoordinator() {
    currentUser = await window.clinicaPermisos.getUser();
    if (!window.clinicaPermisos.canAccessCoordination(currentUser)) {
        throw Object.assign(new Error('Esta página está disponible únicamente para coordinación.'), { status: 403 });
    }
    canManageProfiles = window.clinicaPermisos.isCoordinator(currentUser);
}

function renderTherapists() {
    const query = document.getElementById('profileSearch').value.trim().toLocaleLowerCase('es-MX');
    const filtered = therapists.filter((person) => `${person.nombreCompleto || person.nombre || ''} ${person.especialidad || ''}`.toLocaleLowerCase('es-MX').includes(query));
    directoryCount.textContent = `${filtered.length} perfil${filtered.length === 1 ? '' : 'es'}`;
    profileGrid.replaceChildren();
    if (!filtered.length) {
        const empty = document.createElement('p');
        empty.className = 'muted';
        empty.textContent = 'No hay perfiles que coincidan con la búsqueda.';
        profileGrid.appendChild(empty);
        return;
    }
    filtered.forEach((person) => {
        const card = document.createElement('article');
        card.className = 'profile-card';
        const photo = document.createElement('img');
        photo.src = person.fotoPerfil || person.fotoUrl || 'img/icono.png';
        photo.alt = `Foto de ${person.nombreCompleto || person.nombre || 'terapeuta'}`;
        photo.addEventListener('error', () => { photo.src = 'img/icono.png'; }, { once: true });
        const info = document.createElement('div');
        const name = document.createElement('h3');
        name.textContent = person.nombreCompleto || person.nombre || 'Perfil sin nombre';
        const role = document.createElement('p');
        role.className = 'muted';
        role.textContent = `${personRoles(person).map(roleName).join(' · ') || 'Sin rol'}${person.especialidad ? ` · ${person.especialidad}` : ''}`;
        info.append(name, role);
        const actions = document.createElement('div');
        actions.className = 'card-actions';
        const viewButton = document.createElement('button');
        viewButton.className = 'secondary-button';
        viewButton.type = 'button';
        viewButton.textContent = 'Ver perfil';
        viewButton.addEventListener('click', () => openTherapist(person.id));
        actions.appendChild(viewButton);
        if (canManageProfiles) {
            const deleteButton = document.createElement('button');
            deleteButton.className = 'danger-button';
            deleteButton.type = 'button';
            deleteButton.textContent = 'Eliminar';
            deleteButton.addEventListener('click', () => requestProfileDeletion(person));
            actions.appendChild(deleteButton);
        }
        card.append(photo, info, actions);
        profileGrid.appendChild(card);
    });
}

function renderDetails(person) {
    const fields = [
        ['Nombre', person.nombreCompleto || person.nombre],
        ['Correo', person.correoElectronico || person.correo],
        ['Teléfono', person.telefonoCelular || person.telefono],
        ['Matrícula', person.matricula],
        ['Licenciatura', person.licenciatura],
        ['Semestre', person.semestre]
    ];
    const details = document.getElementById('profileDetails');
    details.replaceChildren();
    fields.forEach(([label, value]) => {
        const item = document.createElement('div');
        const title = document.createElement('span');
        title.textContent = label;
        const content = document.createElement('strong');
        content.textContent = value || 'No registrado';
        item.append(title, content);
        details.appendChild(item);
    });
    document.getElementById('profileTitle').textContent = person.nombreCompleto || person.nombre || 'Perfil terapéutico';
    document.getElementById('specialtyInput').value = person.especialidad || '';
    document.getElementById('specialtyInput').readOnly = !canManageProfiles;
    const selectedRoles = new Set(personRoles(person));
    document.querySelectorAll('#roleFields input[name="roles"]').forEach((checkbox) => {
        checkbox.checked = selectedRoles.has(checkbox.value);
        checkbox.disabled = !canManageProfiles;
    });
    document.getElementById('profileSaveButton').hidden = !canManageProfiles;
    document.getElementById('deleteProfileButton').hidden = !canManageProfiles;
}

function renderAppointments(appointments) {
    const body = document.getElementById('appointmentsBody');
    body.replaceChildren();
    if (!appointments.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 7;
        cell.textContent = 'No hay citas asignadas.';
        row.appendChild(cell);
        body.appendChild(row);
        return;
    }
    appointments.forEach((appointment) => {
        const row = document.createElement('tr');
        makeCell(row, appointment.fecha);
        makeCell(row, `${appointment.horaInicio || '--:--'} - ${appointment.horaFin || '--:--'}`);
        makeCell(row, appointment.pacienteNombre || appointment.nombrePaciente);
        makeCell(row, appointment.area);
        makeCell(row, appointment.modulo);
        row.appendChild(renderAppointmentBitacora(appointment));
        const actionsCell = document.createElement('td');
        if (canManageProfiles) {
            const edit = document.createElement('button');
            edit.className = 'table-action';
            edit.type = 'button';
            edit.textContent = 'Editar';
            edit.addEventListener('click', () => openAppointment(appointment));
            const remove = document.createElement('button');
            remove.className = 'table-action is-danger';
            remove.type = 'button';
            remove.textContent = 'Eliminar';
            remove.addEventListener('click', () => requestAppointmentDeletion(appointment));
            actionsCell.append(edit, remove);
        } else {
            actionsCell.textContent = 'Solo lectura';
        }
        row.appendChild(actionsCell);
        body.appendChild(row);
    });
}

function renderAppointmentBitacora(appointment) {
    const cell = document.createElement('td');
    const records = appointment.bitacora || appointment.registrosBitacora || [];
    if (!records.length) {
        cell.textContent = 'Sin registros';
        return cell;
    }
    const details = document.createElement('details');
    details.className = 'appointment-bitacora';
    const summary = document.createElement('summary');
    summary.textContent = `Ver bitácora (${records.length})`;
    details.appendChild(summary);
    records.forEach((record) => {
        const entry = document.createElement('div');
        entry.className = 'appointment-bitacora-entry';
        [
            ['Ingreso / salida', `${record.horaIngreso || record.horaInicio || '--:--'} / ${record.horaSalida || record.horaFin || '--:--'}`],
            ['Paciente', record.nombrePaciente || appointment.pacienteNombre],
            ['Área / módulo', `${record.areaAtencion || record.area || appointment.area || 'No registrado'} · ${record.modulo || appointment.modulo || 'No registrado'}`],
            ['Objetivo trabajado', record.objetivoTrabajado],
            ['Descripción', record.descripcionActividad],
            ['Responsable', record.responsableNombre || record.responsable?.nombreCompleto || record.responsable]
        ].forEach(([label, value]) => {
            const field = document.createElement('p');
            const heading = document.createElement('strong');
            heading.textContent = `${label}: `;
            field.append(heading, document.createTextNode(value || 'No registrado'));
            entry.appendChild(field);
        });
        details.appendChild(entry);
    });
    cell.appendChild(details);
    return cell;
}

async function openTherapist(id) {
    setStatus(document.getElementById('profileStatus'), 'Cargando perfil y citas...');
    try {
        const person = await api(`/coordinacion/terapeutas/${encodeURIComponent(id)}`);
        selectedTherapist = person;
        renderDetails(person);
        renderAppointments(person.citas || []);
        setStatus(document.getElementById('profileStatus'), '');
        profileDialog.showModal();
    } catch (error) {
        setStatus(pageStatus, error.message, true);
    }
}

function askForPassword(description, operation) {
    document.getElementById('authorizationDescription').textContent = description;
    document.getElementById('coordinatorPassword').value = '';
    setStatus(document.getElementById('authorizationStatus'), '');
    pendingOperation = operation;
    authorizationDialog.showModal();
}

function requestProfileDeletion(person) {
    if (!canManageProfiles) return;
    const name = person.nombreCompleto || person.nombre || 'este perfil';
    if (!window.confirm(`¿Eliminar el perfil de ${name}? Esta acción no se puede deshacer.`)) return;
    askForPassword(`Se eliminará el perfil de ${name} y sus relaciones según las reglas del servidor.`, async (password) => {
        await api(`/coordinacion/terapeutas/${encodeURIComponent(person.id)}/eliminar`, { method: 'POST', body: JSON.stringify({ password }) });
        profileDialog.close();
        await loadTherapists();
        setStatus(pageStatus, 'Perfil eliminado.');
    });
}

function openAppointment(appointment) {
    if (!canManageProfiles) return;
    selectedAppointment = appointment;
    document.getElementById('appointmentDate').value = appointment.fecha || '';
    document.getElementById('appointmentStart').value = String(appointment.horaInicio || '').slice(0, 5);
    document.getElementById('appointmentEnd').value = String(appointment.horaFin || '').slice(0, 5);
    document.getElementById('appointmentArea').value = appointment.area || '';
    document.getElementById('appointmentModule').value = appointment.modulo || '';
    setStatus(document.getElementById('appointmentStatus'), '');
    appointmentDialog.showModal();
}

function requestAppointmentDeletion(appointment) {
    if (!canManageProfiles) return;
    if (!window.confirm(`¿Eliminar la cita del ${appointment.fecha} de ${appointment.horaInicio || ''}?`)) return;
    askForPassword('Confirma tu contraseña para eliminar esta cita.', async (password) => {
        await api(`/coordinacion/citas/${encodeURIComponent(appointment.id)}/eliminar`, { method: 'POST', body: JSON.stringify({ password }) });
        await refreshSelectedTherapist();
    });
}

async function refreshSelectedTherapist() {
    if (!selectedTherapist) return;
    const person = await api(`/coordinacion/terapeutas/${encodeURIComponent(selectedTherapist.id)}`);
    selectedTherapist = person;
    renderDetails(person);
    renderAppointments(person.citas || []);
}

async function loadTherapists() {
    setStatus(pageStatus, '');
    directoryCount.textContent = 'Cargando perfiles...';
    try {
        therapists = await api('/coordinacion/terapeutas');
        renderTherapists();
    } catch (error) {
        directoryCount.textContent = 'Sin conexión';
        setStatus(pageStatus, error.message || 'No se pudieron cargar los perfiles.', true);
    }
}

profileForm.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!selectedTherapist || !canManageProfiles) return;
    if (!window.confirm('¿Guardar la especialidad y el rol seleccionados?')) return;
    const changes = {
        especialidad: document.getElementById('specialtyInput').value.trim(),
        roles: [...document.querySelectorAll('#roleFields input[name="roles"]:checked')].map((checkbox) => checkbox.value)
    };
    if (!changes.roles.length) {
        setStatus(document.getElementById('profileStatus'), 'Asigna al menos un rango.', true);
        return;
    }
    askForPassword('Confirma tu contraseña para cambiar la especialidad o el rol.', async (password) => {
        await api(`/coordinacion/terapeutas/${encodeURIComponent(selectedTherapist.id)}`, { method: 'PATCH', body: JSON.stringify({ ...changes, password }) });
        await loadTherapists();
        await refreshSelectedTherapist();
        setStatus(document.getElementById('profileStatus'), 'Cambios guardados.');
    });
});

appointmentForm.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!selectedAppointment) return;
    if (!window.confirm('¿Guardar los cambios de esta cita?')) return;
    const changes = Object.fromEntries(new FormData(appointmentForm).entries());
    askForPassword('Confirma tu contraseña para modificar esta cita.', async (password) => {
        await api(`/coordinacion/citas/${encodeURIComponent(selectedAppointment.id)}`, { method: 'PATCH', body: JSON.stringify({ ...changes, password }) });
        appointmentDialog.close();
        await refreshSelectedTherapist();
    });
});

authorizationForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!pendingOperation) return;
    const button = authorizationForm.querySelector('[type="submit"]');
    button.disabled = true;
    setStatus(document.getElementById('authorizationStatus'), 'Validando y procesando...');
    try {
        await pendingOperation(document.getElementById('coordinatorPassword').value);
        pendingOperation = null;
        authorizationDialog.close();
    } catch (error) {
        setStatus(document.getElementById('authorizationStatus'), error.message || 'No se pudo autorizar la acción.', true);
    } finally {
        button.disabled = false;
        document.getElementById('coordinatorPassword').value = '';
    }
});

document.querySelectorAll('[data-close]').forEach((button) => {
    button.addEventListener('click', () => document.getElementById(button.dataset.close).close());
});
document.getElementById('profileSearch').addEventListener('input', renderTherapists);
document.getElementById('deleteProfileButton').addEventListener('click', () => {
    if (selectedTherapist && canManageProfiles) requestProfileDeletion(selectedTherapist);
});
document.getElementById('toolbarToggle').addEventListener('click', () => {
    const toolbar = document.getElementById('quickToolbar');
    const toggle = document.getElementById('toolbarToggle');
    const collapsed = toolbar.classList.toggle('is-collapsed');
    toggle.textContent = collapsed ? '‹' : '›';
    toggle.setAttribute('aria-expanded', String(!collapsed));
    toggle.setAttribute('aria-label', collapsed ? 'Expandir barra de herramientas' : 'Contraer barra de herramientas');
});

(async function initialize() {
    try {
        await requireCoordinator();
        await loadTherapists();
    } catch (error) {
        profileGrid.replaceChildren();
        directoryCount.textContent = 'Acceso restringido';
        setStatus(pageStatus, error.status === 401 ? 'Inicia sesión para continuar.' : error.message, true);
        if (error.status === 401) window.location.href = 'login.html';
    }
})();