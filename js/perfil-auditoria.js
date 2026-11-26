const API_BASE_URL = '/api';
const auditStatus = document.getElementById('auditStatus');
const auditTable = document.getElementById('auditTable');
const coordinatorLink = document.getElementById('coordinadorNav');

function appendAuditCell(row, value) {
    const cell = document.createElement('td');
    cell.textContent = value || 'No registrado';
    row.appendChild(cell);
}

function renderAudit(events) {
    auditTable.replaceChildren();
    if (!events.length) {
        auditStatus.textContent = 'No hay movimientos registrados.';
        return;
    }
    events.forEach((event) => {
        const row = document.createElement('tr');
        const responsible = event.responsable?.nombreCompleto || event.responsableNombre || event.responsable;
        appendAuditCell(row, event.fecha);
        appendAuditCell(row, event.hora);
        appendAuditCell(row, event.movimiento);
        appendAuditCell(row, responsible);
        auditTable.appendChild(row);
    });
    auditStatus.textContent = '';
}

async function loadAudit() {
    try {
        const response = await fetch(`${API_BASE_URL}/perfil/me/eventos`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw new Error('No se pudo cargar el historial de movimientos.');
        const payload = await response.json();
        const events = Array.isArray(payload) ? payload : payload.eventos || payload.items || [];
        renderAudit(events);
    } catch (error) {
        auditStatus.textContent = 'No se pudo conectar con el historial de PostgreSQL.';
    }
}

async function initializeRoleNavigation() {
    try {
        const user = await window.clinicaPermisos.getUser();
        coordinatorLink.hidden = !window.clinicaPermisos.canAccessCoordination(user);
        document.getElementById('auditSection').hidden = !window.clinicaPermisos.has(user, 'audit.read');
        if (window.clinicaPermisos.has(user, 'audit.read')) await loadAudit();
    } catch (error) {
        coordinatorLink.hidden = true;
        document.getElementById('auditSection').hidden = true;
    }
}

initializeRoleNavigation();