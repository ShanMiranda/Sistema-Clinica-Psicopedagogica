const boton = document.querySelector(".btniniciar");
const circulo = document.querySelector(".circulo");

boton.addEventListener("click", function() {
    circulo.classList.add("salir");
    setTimeout(function() {
        window.location.href = "login.html";
    }, 1000);
});