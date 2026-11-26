const API_BASE_URL = '/api';
let currentUser = null;
let registro = {};
try {
    registro = JSON.parse(localStorage.getItem('perfilPaciente') || '{}');
} catch (error) {
    registro = {};
}
const datosTabla = document.getElementById('datosTabla');
const campos = [
    ['Nombre completo', 'nombreCompleto'], ['Correo electrónico', 'correoElectronico'],
    ['Dirección', 'direccion'], ['Teléfono celular', 'telefonoCelular'],
    ['Fecha de nacimiento', 'fechaNacimiento'], ['Edad', 'edad'], ['Sexo', 'sexo'],
    ['Licenciatura', 'licenciatura'], ['Semestre', 'semestre'], ['Matrícula', 'matricula'],
    ['Área de interés', 'areaInteres'], ['Rol', 'rol']
];

function renderProfile() {
    document.getElementById('nombreResumen').textContent = registro.nombreCompleto || 'Perfil sin nombre';
    document.getElementById('matriculaResumen').textContent = registro.matricula || 'Matrícula no registrada';
    if (registro.fotoPerfil || registro.fotoUrl) document.getElementById('fotoPerfil').src = registro.fotoPerfil || registro.fotoUrl;
    datosTabla.replaceChildren();
    campos.forEach(([etiqueta, clave]) => {
        const fila = document.createElement('div');
        fila.className = 'data-row';
        const label = document.createElement('span');
        label.textContent = etiqueta;
        const value = document.createElement('strong');
        value.textContent = registro[clave] || 'No registrado';
        fila.append(label, value);
        datosTabla.appendChild(fila);
    });
}

function formatAppointmentDate(value) {
    if (!value) return 'No registrada';
    const date = new Date(`${String(value).slice(0, 10)}T12:00:00`);
    return new Intl.DateTimeFormat('es-MX').format(date);
}

function renderAppointmentHistory(appointments) {
    const body = document.getElementById('citasTabla');
    body.replaceChildren();
    if (!appointments.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 4;
        cell.textContent = 'No hay citas registradas.';
        row.appendChild(cell);
        body.appendChild(row);
        return;
    }
    appointments.forEach((appointment) => {
        const row = document.createElement('tr');
        [appointment.terapeutaNombre || currentUser.nombreCompleto, formatAppointmentDate(appointment.fecha), appointment.horaInicio, appointment.horaFin].forEach((value) => {
            const cell = document.createElement('td');
            cell.textContent = value || 'No registrado';
            row.appendChild(cell);
        });
        body.appendChild(row);
    });
}

async function loadAppointmentHistory() {
    const dates = Array.from({ length: 12 }, (_, index) => {
        const date = new Date();
        date.setDate(1);
        date.setMonth(date.getMonth() - index);
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
    });
    const responses = await Promise.all(dates.map((month) => window.clinicaPermisos.request(`${API_BASE_URL}/citas?mes=${month}`, { headers: { Accept: 'application/json' } })));
    if (responses.some((response) => !response.ok)) throw new Error('No se pudo cargar el historial de citas.');
    const appointments = (await Promise.all(responses.map((response) => response.json()))).flat();
    const currentId = String(currentUser.id || '');
    const assignedAppointments = window.clinicaPermisos.isCoordinator(currentUser) ? appointments : appointments.filter((appointment) =>
        [appointment.terapeutaId, appointment.coterapeutaId, appointment.responsableId].some((id) => id !== undefined && String(id) === currentId)
    );
    renderAppointmentHistory(assignedAppointments.filter((appointment) => appointment.fecha <= new Date().toISOString().slice(0, 10)));
}

const passwordDialog = document.getElementById('passwordDialog');

function profileEditUrl(user = currentUser) {
    return 'registro.html?returnTo=perfil';
}

document.querySelectorAll('.password-toggle').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.target);
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        button.setAttribute('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña');
    });
});
document.getElementById('editarButton').addEventListener('click', async () => {
    let user;
    try {
        user = await window.clinicaPermisos.getUser();
        currentUser = user;
    } catch (error) {
        document.getElementById('estadoPerfil').textContent = 'Inicia sesión para modificar tu perfil.';
        return;
    }
    if (!window.clinicaPermisos.isCoordinator(user)) {
        window.location.href = profileEditUrl(user);
        return;
    }
    passwordDialog.showModal();
});
document.getElementById('passwordForm').addEventListener('submit', (event) => {
    event.preventDefault();
    const passwordInput = document.getElementById('passwordInput');
    const passwordError = document.getElementById('passwordError');
    if (passwordInput.value !== (registro.contrasena || '')) {
        passwordError.textContent = 'La contraseña no coincide.';
        return;
    }
    passwordDialog.close();
    window.location.href = profileEditUrl();
});

const recoveryDialog = document.getElementById('recoveryDialog');
document.getElementById('forgotPasswordButton').addEventListener('click', () => {
    passwordDialog.close();
    recoveryDialog.showModal();
});
document.getElementById('closeRecovery').addEventListener('click', () => recoveryDialog.close());
document.getElementById('recoveryForm').addEventListener('submit', (event) => {
    event.preventDefault();
    const error = document.getElementById('recoveryError');
    const newPassword = document.getElementById('newPassword').value;
    if (document.getElementById('recoveryEmail').value !== (registro.correoElectronico || '') || document.getElementById('recoveryMatricula').value !== (registro.matricula || '')) {
        error.textContent = 'El correo o la matrícula no coinciden.';
        return;
    }
    if (newPassword !== document.getElementById('newPasswordConfirmation').value) {
        error.textContent = 'Las nuevas contraseñas no coinciden.';
        return;
    }
    registro.contrasena = newPassword;
    localStorage.setItem('perfilPaciente', JSON.stringify(registro));
    recoveryDialog.close();
    document.getElementById('estadoPerfil').textContent = 'Contraseña actualizada correctamente.';
});

const expedienteDialog = document.getElementById('expedienteDialog');
document.getElementById('expedienteButton').addEventListener('click', () => {
    const documentos = registro.documentos || [];
    document.getElementById('documentosLista').innerHTML = documentos.map((documento) => `
        <div class="document-row"><span>${documento.nombre}</span><strong>${documento.archivo || 'Sin archivo subido'}</strong></div>
    `).join('') || '<p>No hay documentos registrados.</p>';
    expedienteDialog.showModal();
});
document.getElementById('cerrarExpediente').addEventListener('click', () => expedienteDialog.close());
document.getElementById('toolbarToggle').addEventListener('click', () => {
    const toolbar = document.getElementById('quickToolbar');
    const collapsed = toolbar.classList.toggle('is-collapsed');
    document.getElementById('toolbarToggle').textContent = collapsed ? '‹' : '›';
    document.getElementById('toolbarToggle').setAttribute('aria-expanded', String(!collapsed));
    document.getElementById('toolbarToggle').setAttribute('aria-label', collapsed ? 'Expandir barra de herramientas' : 'Contraer barra de herramientas');
});
document.getElementById('cerrarSesion').addEventListener('click', () => {
    localStorage.removeItem('perfilPaciente');
});

async function initializeProfile() {
    try {
        currentUser = await window.clinicaPermisos.getUser();
        registro = { ...registro, ...currentUser };
        renderProfile();
        await loadAppointmentHistory();
    } catch (error) {
        renderProfile();
        renderAppointmentHistory([]);
        document.getElementById('estadoPerfil').textContent = error.message || 'No se pudo cargar el perfil.';
        if (error.status === 401) window.location.href = 'login.html';
    }
}

initializeProfile();
