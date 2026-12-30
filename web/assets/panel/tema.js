"use strict";

// Se carga antes de dibujar la página para que no parpadee en claro. Sin elección guardada, sigue al teléfono.
(() => {
    const raiz = document.documentElement;
    const sistema = matchMedia("(prefers-color-scheme: dark)");
    let elegido = "auto";
    const leer = () => {
        try {
            elegido = localStorage.getItem("tema") ?? "auto";
        } catch { /* Sin almacenamiento, el cambio dura solo en esta página. */ }
    };
    const aplicar = () => {
        const oscuro = elegido === "oscuro" || (elegido !== "claro" && sistema.matches);
        raiz.dataset.tema = oscuro ? "oscuro" : "claro";
        document.querySelector('meta[name="theme-color"]')?.setAttribute("content", oscuro ? "#111316" : "#F3F4F5");
        document.querySelectorAll("[data-cambiar-tema]").forEach((boton) => {
            const texto = oscuro ? "Tema claro" : "Tema oscuro";
            boton.setAttribute("aria-label", texto);
            const rotulo = boton.querySelector("span");
            if (rotulo) {
                rotulo.textContent = texto;
            }
        });
        document.querySelectorAll("input[name=tema]").forEach((opcion) => { opcion.checked = opcion.value === elegido; });
    };
    const elegir = (tema) => {
        elegido = tema;
        try {
            localStorage.setItem("tema", tema);
        } catch { /* Igual que arriba. */ }
        aplicar();
    };

    leer();
    aplicar();
    sistema.addEventListener("change", aplicar);
    addEventListener("storage", () => { leer(); aplicar(); });
    addEventListener("pageshow", () => { leer(); aplicar(); });
    document.addEventListener("DOMContentLoaded", aplicar);
    document.addEventListener("click", (evento) => {
        if (evento.target.closest("[data-cambiar-tema]")) {
            elegir(raiz.dataset.tema === "oscuro" ? "claro" : "oscuro");
        }
    });
    document.addEventListener("change", (evento) => {
        if (evento.target.matches("input[name=tema]")) {
            elegir(evento.target.value);
        }
    });
})();
