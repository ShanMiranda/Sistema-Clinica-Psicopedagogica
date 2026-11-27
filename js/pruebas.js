const API_BASE_URL = '/api';
let currentUser = null;
const specialties = [
    { name: 'Terapia de lenguaje', slug: 'terapia-de-lenguaje' },
    { name: 'Neuropsicología', slug: 'neuropsicologia' },
    { name: 'Estimulación temprana', slug: 'estimulacion-temprana' },
    { name: 'Terapia ocupacional', slug: 'terapia-ocupacional' },
    { name: 'Habilidades sociales', slug: 'habilidades-sociales' }
];

const recommendations = [
    ['Cada pequeño avance cuenta. Observa el proceso con paciencia y reconoce el esfuerzo.', 'Acompañamiento psicológico'],
    ['Escuchar sin juzgar abre un espacio seguro para comprender lo que la persona necesita.', 'Comunicación terapéutica'],
    ['La constancia y la calma ayudan a convertir los ejercicios en aprendizajes significativos.', 'Intervención clínica'],
    ['Nombrar las emociones es un primer paso para aprender a regularlas.', 'Educación emocional']
];

const specialtyWheel = document.getElementById('specialtyWheel');
const specialtyStage = document.querySelector('.semicircle-stage');
const selectedSpecialty = document.getElementById('selectedSpecialty');
const wheelStatus = document.getElementById('wheelStatus');
const specialtySegments = [];
let rotation = 0;
let recommendationIndex = Math.floor(Math.random() * recommendations.length);

function renderSpecialties() {
    specialties.forEach((specialty, index) => {
        const segment = document.createElement('a');
        const angle = -90 + (index * (360 / specialties.length));
        segment.className = 'specialty-segment';
        segment.href = `pruebas.html?area=${encodeURIComponent(specialty.slug)}`;
        segment.textContent = specialty.name;
        segment.dataset.index = index;
        segment.style.left = `${50 + (Math.cos(angle * Math.PI / 180) * 39)}%`;
        segment.style.top = `${50 + (Math.sin(angle * Math.PI / 180) * 39)}%`;
        segment.addEventListener('click', (event) => {
            event.preventDefault();
            document.querySelectorAll('.specialty-segment').forEach((item) => item.classList.remove('is-active'));
            segment.classList.add('is-active');
            selectedSpecialty.textContent = specialty.name;
            wheelStatus.textContent = `Área seleccionada: ${specialty.name}. Elige una evaluación para continuar.`;
            showAssessmentPanel(specialty);
            history.replaceState(null, '', `pruebas.html?area=${encodeURIComponent(specialty.slug)}`);
        });
        specialtyWheel.appendChild(segment);
        specialtySegments.push({ element: segment, angle });
    });
    updateSegmentLabels();
}

function rotateWheel(direction) {
    rotation += direction * (360 / specialties.length);
    specialtyWheel.style.transform = `rotate(${rotation}deg)`;
    updateSegmentLabels();
}

function updateSegmentLabels() {
    const wheelRadius = specialtyWheel.clientWidth * 0.39;
    const visibleSegments = [...specialtySegments]
        .map((segmentData) => {
            const currentAngle = (segmentData.angle + rotation) * Math.PI / 180;
            return {
                ...segmentData,
                centerX: Math.cos(currentAngle) * wheelRadius
            };
        })
        .sort((first, second) => second.centerX - first.centerX)
        .slice(0, 2);
    const visibleElements = new Set(visibleSegments.map((segmentData) => segmentData.element));

    specialtySegments.forEach(({ element }) => {
        const visible = visibleElements.has(element);
        const segmentData = visibleSegments.find((item) => item.element === element);
        const labelHalfWidth = element.offsetWidth / 2;
        const labelHalfHeight = element.offsetHeight / 2;
        const visibleEdge = labelHalfWidth + 12;
        const centerY = visible ? specialtyStage.clientHeight / 2 + Math.sin((segmentData.angle + rotation) * Math.PI / 180) * wheelRadius : 0;
        const minCenterY = labelHalfHeight + 12;
        const maxCenterY = specialtyStage.clientHeight - labelHalfHeight - 12;
        const horizontalAdjustment = visible && segmentData.centerX < visibleEdge ? visibleEdge - segmentData.centerX : 0;
        const verticalAdjustment = visible ? Math.max(minCenterY - centerY, Math.min(maxCenterY - centerY, 0)) : 0;
        element.style.transform = `translate(calc(-50% + ${horizontalAdjustment}px), calc(-50% + ${verticalAdjustment}px)) rotate(${-rotation}deg)`;
        element.classList.toggle('is-partially-hidden', !visible);
        element.setAttribute('aria-hidden', String(!visible));
    });
}


function showAssessmentPanel(specialty) {
    const panel = document.getElementById('assessmentPanel');
    const title = document.getElementById('assessmentTitle');
    const content = document.getElementById('assessmentContent');
    if (!panel || !title || !content) return;
    title.textContent = specialty.name;
    content.replaceChildren();
    const card = document.createElement('article');
    card.className = 'assessment-card';
    const heading = document.createElement('h3');
    heading.textContent = `Evaluaciones de ${specialty.name}`;
    const description = document.createElement('p');
    description.textContent = 'Aquí se mostrarán los test asignados a esta especialidad. Selecciona una evaluación para consultar sus instrucciones e iniciar el registro de resultados.';
    const action = document.createElement('a');
    action.className = 'assessment-action';
    action.href = `pruebas.html?area=${encodeURIComponent(specialty.slug)}`;
    action.textContent = 'Abrir módulo del área';
    card.append(heading, description, action);
    content.append(card);
    panel.hidden = false;
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function selectAreaFromQuery() {
    const slug = new URLSearchParams(window.location.search).get('area');
    if (!slug) return;
    const specialty = specialties.find((item) => item.slug === slug);
    if (!specialty) return;
    const segment = specialtySegments.find((item) => item.element.dataset.index === String(specialties.indexOf(specialty)));
    if (segment) {
        segment.element.classList.add('is-active');
        selectedSpecialty.textContent = specialty.name;
        showAssessmentPanel(specialty);
    }
}

function renderRecommendation() {
    const [text, source] = recommendations[recommendationIndex];
    document.getElementById('recommendationText').textContent = text;
    document.getElementById('recommendationSource').textContent = source;
}

async function loadCurrentUser() {
    try {
        const user = currentUser || await window.clinicaPermisos.getUser();
        document.getElementById('sessionProfilePhoto').src = user.fotoPerfil || user.fotoUrl || 'img/icono.png';
        document.getElementById('sessionProfileName').textContent = user.nombreCompleto || user.nombre || 'Usuario';
    } catch (error) {
        document.getElementById('sessionProfileName').textContent = 'Usuario';
    }
}

document.getElementById('rotateLeft').addEventListener('click', () => rotateWheel(-1));
document.getElementById('rotateRight').addEventListener('click', () => rotateWheel(1));
document.getElementById('nextRecommendation').addEventListener('click', () => {
    recommendationIndex = (recommendationIndex + 1) % recommendations.length;
    renderRecommendation();
});
document.getElementById('toolbarToggle').addEventListener('click', () => {
    const toolbar = document.getElementById('quickToolbar');
    const collapsed = toolbar.classList.toggle('is-collapsed');
    const toggle = document.getElementById('toolbarToggle');
    toggle.textContent = collapsed ? '‹' : '›';
    toggle.setAttribute('aria-expanded', String(!collapsed));
    toggle.setAttribute('aria-label', collapsed ? 'Expandir barra de herramientas' : 'Contraer barra de herramientas');
});

async function initializeTests() {
    try {
        currentUser = await window.clinicaPermisos.getUser();
        await loadCurrentUser();
        if (!window.clinicaPermisos.has(currentUser, 'tests.use')) {
            document.getElementById('testsWorkspace').hidden = true;
            const status = document.getElementById('testsAccessStatus');
            status.hidden = false;
            status.textContent = 'Tu rango no tiene acceso a Pruebas.';
            return;
        }
        renderSpecialties();
        renderRecommendation();
        selectAreaFromQuery();
    } catch (error) {
        const status = document.getElementById('testsAccessStatus');
        status.hidden = false;
        status.textContent = error.message || 'Inicia sesión para continuar.';
        if (error.status === 401) window.location.href = 'login.html';
    }
}

initializeTests();
window.addEventListener('resize', updateSegmentLabels);
setInterval(() => {
    recommendationIndex = (recommendationIndex + 1) % recommendations.length;
    renderRecommendation();
}, 10000);
setInterval(() => rotateWheel(1), 7000);
