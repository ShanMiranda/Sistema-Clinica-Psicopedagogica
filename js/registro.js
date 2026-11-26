const pdfInputs = [
    document.getElementById('pdfFile1'),
    document.getElementById('pdfFile2'),
    document.getElementById('pdfFile3'),
    document.getElementById('pdfFile4'),
    document.getElementById('pdfFile5'),
    document.getElementById('pdfFile6')
];
const registroForm = document.getElementById('formulario');
const pageParams = new URLSearchParams(window.location.search);
const returningToProfile = pageParams.get('returnTo') === 'perfil';
let profileBeingEdited = null;

if (returningToProfile) {
    const returnLink = document.getElementById('profileReturnLink');
    returnLink.hidden = false;
    returnLink.href = 'perfil.html';
    try {
        profileBeingEdited = JSON.parse(localStorage.getItem('perfilPaciente') || '{}');
    } catch (error) {
        profileBeingEdited = {};
    }
}

function prefillProfileForm(profile) {
    Object.entries(profile).forEach(([name, value]) => {
        const field = registroForm.elements.namedItem(name);
        if (!field || value === undefined || value === null) return;
        if (field instanceof RadioNodeList) {
            const values = String(value).split(/\s*,\s*/);
            [...field].forEach((option) => { option.checked = values.includes(option.value); });
            return;
        }
        if (field.type !== 'file') field.value = value;
    });
    const photoInput = document.getElementById('fotoPerfil');
    photoInput.required = false;
    document.getElementById('contrasena').required = false;
    document.getElementById('confirmarContrasena').required = false;
    document.getElementById('confirmarContrasena').value = profile.contrasena || '';
}

if (returningToProfile && profileBeingEdited) prefillProfileForm(profileBeingEdited);

const pdfNames = [
    document.getElementById('pdfName1'),
    document.getElementById('pdfName2'),
    document.getElementById('pdfName3'),
    document.getElementById('pdfName4'),
    document.getElementById('pdfName5'),
    document.getElementById('pdfName6')
];

const pdfFrames = [
    document.getElementById('pdfPreview1'),
    document.getElementById('pdfPreview2'),
    document.getElementById('pdfPreview3'),
    document.getElementById('pdfPreview4'),
    document.getElementById('pdfPreview5'),
    document.getElementById('pdfPreview6')
];

pdfInputs.forEach((input, index) => {
    input.addEventListener('change', function () {
        const file = this.files[0];

        if (file && file.type === 'application/pdf') {
            const url = URL.createObjectURL(file);
            pdfNames[index].textContent = file.name;
            pdfFrames[index].src = url;
        } else {
            pdfNames[index].textContent = '';
            pdfFrames[index].src = '';
            alert('Selecciona un archivo PDF válido');
        }
    });
});

const fechaSolicitud = document.getElementById('fechaSolicitud');
const horaSolicitud = document.getElementById('horaSolicitud');
const experienciaSi = document.getElementById('experienciaSi');
const experienciaNo = document.getElementById('experienciaNo');
const experienciaExtra = document.getElementById('experienciaExtra');

const now = new Date();
const fecha = now.toLocaleDateString('es-MX');
const hora = now.toLocaleTimeString('es-MX');

fechaSolicitud.textContent = fecha;
horaSolicitud.textContent = hora;

function alternarExperiencia() {
    if (experienciaSi.checked) {
        experienciaExtra.style.display = 'block';
    } else {
        experienciaExtra.style.display = 'none';
    }
}

experienciaSi.addEventListener('change', alternarExperiencia);
experienciaNo.addEventListener('change', alternarExperiencia);

document.querySelectorAll('.password-toggle').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.target);
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        button.setAttribute('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña');
    });
});

const contrasena = document.getElementById('contrasena');
const confirmarContrasena = document.getElementById('confirmarContrasena');
const contrasenaMensaje = document.getElementById('contrasenaMensaje');

function validarContrasenas() {
    if (!confirmarContrasena.value) {
        contrasenaMensaje.textContent = '';
        return false;
    }
    const coinciden = contrasena.value === confirmarContrasena.value;
    contrasenaMensaje.textContent = coinciden ? 'Las contraseñas coinciden.' : 'Las contraseñas no coinciden.';
    contrasenaMensaje.className = `password-message ${coinciden ? 'is-valid' : 'is-invalid'}`;
    return coinciden;
}

contrasena.addEventListener('input', validarContrasenas);
confirmarContrasena.addEventListener('input', validarContrasenas);

function registrarPerfil() {
    if (!document.getElementById('formulario').reportValidity() || !validarContrasenas()) {
        contrasenaMensaje.textContent = 'Confirma que ambas contraseñas sean iguales.';
        contrasenaMensaje.className = 'password-message is-invalid';
        return;
    }
    const formulario = document.getElementById('formulario');
    const datos = Object.fromEntries(new FormData(formulario).entries());
    const foto = document.getElementById('fotoPerfil').files[0];
    const documentos = pdfInputs.map((input, index) => ({
        nombre: ['Currículum', 'Historial académico', 'CURP', 'Comprobante de domicilio', 'INE', 'Cursos'][index],
        archivo: input.files[0]?.name || profileBeingEdited?.documentos?.[index]?.archivo || ''
    }));

    datos.sexo = formulario.querySelector('input[name="sexo"]:checked')?.value || '';
    datos.modalidad = [...formulario.querySelectorAll('input[name="modalidad"]:checked')].map((input) => input.value).join(', ');
    datos.areaInteres = [...formulario.querySelectorAll('input[name="areaInteres"]:checked')].map((input) => input.value).join(', ');
    datos.documentos = documentos;
    datos.fotoPerfil = profileBeingEdited?.fotoPerfil || '';
    if (returningToProfile && !datos.contrasena) datos.contrasena = profileBeingEdited?.contrasena || '';

    const guardarRegistro = (fotoData) => {
        datos.fotoPerfil = fotoData || profileBeingEdited?.fotoPerfil || '';
        localStorage.setItem('perfilPaciente', JSON.stringify(datos));
        document.getElementById('resultado').textContent = returningToProfile ? 'Perfil actualizado.' : 'Registro exitoso';
        if (returningToProfile) {
            window.location.href = returnLinkUrl();
            return;
        }
        alert('Se registró exitosamente');
    };

    if (foto) {
        const lector = new FileReader();
        lector.addEventListener('load', () => guardarRegistro(lector.result));
        lector.readAsDataURL(foto);
        return;
    }

    guardarRegistro('');
}

function returnLinkUrl() {
    return 'perfil.html';
}
