const loginForm = document.getElementById('loginForm');
const loginButton = document.getElementById('btnIniciar');
const loginStatus = document.getElementById('loginStatus');

function signIn() {
    const email = document.getElementById('nombre').value.trim().toLowerCase();
    const password = document.getElementById('password').value;
    if (!email || !password) {
        loginStatus.textContent = 'Ingresa tu correo y contraseña.';
        return;
    }

    loginStatus.textContent = 'El acceso debe validarse en el servicio de autenticación.';
}

loginForm.addEventListener('submit', (event) => {
    event.preventDefault();
    signIn();
});
loginButton.addEventListener('click', signIn);