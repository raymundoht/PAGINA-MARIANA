"use strict";

document.addEventListener("click", (evento) => {
    const enlace = evento.target.closest("a[data-dialogo]");
    if (!enlace || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) {
        return;
    }
    const dialogo = document.getElementById(enlace.hash.slice(1));
    if (dialogo && typeof dialogo.showModal === "function") {
        dialogo.showModal();
        evento.preventDefault();
    }
});

document.querySelectorAll("[data-aceptar]").forEach((formulario) => {
    const opciones = formulario.elements.duracion;
    const aviso = formulario.querySelector("[data-conflicto-actual]");
    const confirmar = formulario.querySelector('button[value="aceptar"]');
    const actualizar = () => {
        aviso.textContent = opciones.selectedOptions[0].dataset.conflicto;
        confirmar.disabled = aviso.textContent !== "";
    };
    opciones.addEventListener("change", actualizar);
    actualizar();
});

document.querySelectorAll("[data-editor-mensaje]").forEach((formulario) => {
    const mensaje = formulario.elements.mensaje;
    const actualizar = () => {
        const faltanDatos = /\[(?:precio|fecha|hora)\]/.test(mensaje.value);
        mensaje.setCustomValidity(faltanDatos ? "Completa los datos entre corchetes." : "");
    };
    mensaje.addEventListener("input", actualizar);
    actualizar();
});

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

// El último día nunca puede quedar antes del primero.
document.querySelectorAll("[data-periodo]").forEach((formulario) => {
    const { inicio, fin } = formulario.elements;
    inicio.addEventListener("change", () => {
        fin.min = inicio.value || inicio.min;
        if (!fin.value || fin.value < fin.min) {
            fin.value = fin.min;
        }
    });
});
