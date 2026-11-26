(() => {
    const API_BASE_URL = '/api';
    const roleAliases = { administrador: 'administrativo' };
    const roleCapabilities = {
        coordinador: ['*'],
        administrativo: ['calendar.manage', 'coordination.read', 'patient.read', 'patient.create', 'patient.update', 'patient.delete', 'profile.edit'],
        titular: ['calendar.read', 'tests.use', 'patient.read', 'patient.create', 'patient.update', 'patient.delete', 'profile.edit'],
        terapeuta: ['calendar.own', 'tests.use', 'patient.read', 'patient.create', 'patient.update', 'patient.delete', 'profile.edit', 'bitacora.read', 'bitacora.write'],
        coterapeuta: ['calendar.own', 'tests.use', 'patient.read', 'patient.create', 'patient.update', 'patient.delete', 'profile.edit', 'bitacora.read', 'bitacora.write']
    };

    function normalizeRole(role) {
        const normalized = String(role || '').trim().toLowerCase();
        return roleAliases[normalized] || normalized;
    }

    function rolesFor(user) {
        const rawRoles = user?.roles || user?.rangos || user?.rol || user?.role || [];
        const roleValues = Array.isArray(rawRoles) ? rawRoles : String(rawRoles).split(/[;,|/]/).flatMap((role) => role.split('-'));
        return [...new Set(roleValues.map(normalizeRole).filter(Boolean))];
    }

    async function getUser() {
        const response = await fetch(`${API_BASE_URL}/perfil/me`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw Object.assign(new Error('Inicia sesión para continuar.'), { status: response.status });
        const user = await response.json();
        const authenticatedUser = { ...user, roles: rolesFor(user) };
        applyNavigation(authenticatedUser);
        return authenticatedUser;
    }

    function has(user, capability) {
        return rolesFor(user).some((role) => {
            const capabilities = roleCapabilities[role] || [];
            return capabilities.includes('*') || capabilities.includes(capability);
        });
    }

    function isCoordinator(user) {
        return rolesFor(user).includes('coordinador');
    }

    function canAccessCoordination(user) {
        return has(user, 'coordination.read');
    }

    function needsCoordinatorApproval(user) {
        return !isCoordinator(user);
    }

    function applyNavigation(user) {
        document.querySelectorAll('.toolbar-links').forEach((toolbar) => {
            if (toolbar.querySelector('a[href*="coordinacion.html"]')) return;
            const link = document.createElement('a');
            link.href = 'coordinacion.html';
            link.title = 'Equipo';
            link.setAttribute('aria-label', 'Equipo');
            link.innerHTML = '<span aria-hidden="true">⚙</span><small>Equipo</small>';
            const homeLink = toolbar.querySelector('a[href*="home.html"]');
            toolbar.insertBefore(link, homeLink || null);
        });
        document.querySelectorAll('.toolbar-links a').forEach((link) => {
            const page = new URL(link.getAttribute('href'), window.location.href).pathname.split('/').pop();
            const allowed = page === 'pruebas.html' ? has(user, 'tests.use')
                : page === 'calendario.html' ? has(user, 'calendar.read') || has(user, 'calendar.own') || has(user, 'calendar.manage')
                    : page === 'pacientes.html' ? has(user, 'patient.read')
                        : page === 'coordinacion.html' ? canAccessCoordination(user)
                            : true;
            link.style.display = allowed ? '' : 'none';
        });
    }

    async function request(input, options = {}) {
        return fetch(input, { credentials: 'same-origin', ...options });
    }

    try {
        Object.keys(sessionStorage).filter((key) => key.startsWith('clinica-demo-')).forEach((key) => sessionStorage.removeItem(key));
    } catch (error) {
    }

    window.clinicaPermisos = { getUser, rolesFor, normalizeRole, has, isCoordinator, canAccessCoordination, needsCoordinatorApproval, applyNavigation, request };
})();
