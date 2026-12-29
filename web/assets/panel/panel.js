"use strict";

const botonCancelar = document.querySelector("[data-dialogo]");
const dialogo = document.querySelector("dialog#cancelacion");

if (botonCancelar && dialogo && typeof dialogo.showModal === "function") {
    botonCancelar.addEventListener("click", (evento) => {
        if (evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) {
            return;
        }
        dialogo.showModal();
        evento.preventDefault();
    });
}

const horarios = document.querySelector("[data-horarios]");

if (horarios) {
    const lista = horarios.querySelector("[data-horarios-lista]");
    const plantilla = horarios.querySelector("[data-plantilla-hora]");
    const agregar = horarios.querySelector("[data-agregar-hora]");

    const actualizar = () => {
        agregar.disabled = lista.children.length >= 42;
    };

    horarios.addEventListener("click", (evento) => {
        if (evento.target.closest("[data-agregar-hora]")) {
            evento.preventDefault();
            const fila = plantilla.content.cloneNode(true);
            const campo = fila.querySelector("input");
            lista.append(fila);
            actualizar();
            campo.focus();
        }

        const quitar = evento.target.closest("[data-quitar-hora]");
        if (quitar) {
            evento.preventDefault();
            const fila = quitar.closest("[data-campo-horario]");
            const siguiente = fila.nextElementSibling || fila.previousElementSibling;
            fila.remove();
            actualizar();
            (siguiente?.querySelector("input") || agregar).focus();
        }
    });

    actualizar();
}
