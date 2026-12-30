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

// Al escribir una ciudad conocida, el país y la hora local se ponen solos.
document.querySelectorAll("[data-ciudad]").forEach((formulario) => {
    const { ciudad, pais, zona_horaria: zona } = formulario.elements;
    const { ciudades, zonas } = JSON.parse(formulario.querySelector("[data-catalogo]").textContent);
    const horaLocal = formulario.querySelector("[data-hora-local]");
    const plano = (texto) => texto.normalize("NFD").replace(/\p{M}/gu, "").trim().toLowerCase();
    const buscar = (conPais) => ciudades.filter(([nombre, suPais]) => plano(nombre) === plano(ciudad.value) && (!conPais || suPais === pais.value));

    const ponerZonas = () => {
        const conocida = buscar(true);
        const opciones = conocida.length === 1 ? [] : zonas[pais.value] ?? [];
        const elegida = zona.value;
        zona.replaceChildren(new Option("Elige la hora", ""), ...opciones.map(([valor, texto]) => new Option(texto, valor)));
        zona.value = opciones.some(([valor]) => valor === elegida) ? elegida : "";
        horaLocal.hidden = !opciones.length;
        zona.required = opciones.length > 0;
    };
    ciudad.addEventListener("input", () => {
        const iguales = buscar(false);
        if (iguales.length === 1) {
            pais.value = iguales[0][1];
        }
        ponerZonas();
    });
    pais.addEventListener("change", ponerZonas);
});

// Nueva cita: muestra las horas libres del día y solo pide el diseño cuando es flash.
document.querySelectorAll("[data-nueva-cita]").forEach((formulario) => {
    const { sede_id: sede, fecha, hora, tamano, tipo, diseno } = formulario.elements;
    const cuadro = formulario.querySelector("[data-horas-libres]");
    let consulta = 0;

    const marcar = () => cuadro.querySelectorAll("button").forEach((boton) => boton.setAttribute("aria-pressed", String(boton.textContent === hora.value)));
    const buscar = async () => {
        const turno = ++consulta;
        cuadro.hidden = true;
        if (!sede.value || !fecha.value) {
            return;
        }
        try {
            const parametros = new URLSearchParams({ sede: sede.value, mes: fecha.value.slice(0, 7), tamano: tamano.value || "chico" });
            const respuesta = await fetch(`../api/disponibilidad.php?${parametros}`);
            if (!respuesta.ok) {
                return;
            }
            const horas = (await respuesta.json()).dias[fecha.value] ?? [];
            if (turno !== consulta) {
                return;
            }
            const texto = document.createElement("p");
            texto.textContent = horas.length ? "Horas libres ese día. Toca una:" : "No tienes horas libres ese día en esta ciudad.";
            cuadro.replaceChildren(texto, ...horas.map((libre) => {
                const boton = document.createElement("button");
                boton.type = "button";
                boton.textContent = libre;
                boton.addEventListener("click", () => { hora.value = libre; marcar(); });
                return boton;
            }));
            marcar();
            cuadro.hidden = false;
        } catch { /* Sin conexión se puede escribir la hora a mano. */ }
    };
    [sede, fecha, tamano].forEach((campo) => campo.addEventListener("change", buscar));
    hora.addEventListener("change", marcar);
    const soloFlash = () => {
        formulario.querySelector("[data-solo-flash]").hidden = tipo.value !== "flash";
        if (tipo.value !== "flash") {
            diseno.value = "";
        }
    };
    tipo.addEventListener("change", soloFlash);
    soloFlash();
    buscar();
});

// Avisos en el teléfono. En iPhone solo existen cuando la agenda se abre desde la pantalla de inicio.
(() => {
    const puede = "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
    const esIphone = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
    const instalada = matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
    const muestra = document.documentElement.hasAttribute("data-panel");

    if (puede && Notification.permission === "granted") {
        const pendientes = Number.parseInt(document.querySelector(".globo")?.textContent ?? "0", 10);
        navigator.setAppBadge?.(pendientes)?.catch(() => {});
    }
    const invitacion = document.querySelector("[data-invita-avisos]");
    if (invitacion) {
        const faltaInstalar = !instalada && matchMedia("(pointer: coarse)").matches;
        const faltanAvisos = instalada && puede && Notification.permission === "default";
        if (faltanAvisos) {
            invitacion.querySelector("[data-invita-titulo]").textContent = "Recibe un aviso con cada cita nueva";
            invitacion.querySelector("[data-invita-texto]").textContent = "Aunque tengas la app cerrada.";
            invitacion.querySelector("[data-invita-boton]").textContent = "Activar";
        }
        invitacion.hidden = !(faltaInstalar || faltanAvisos);
    }

    const pagina = document.querySelector("[data-avisos]");
    if (!pagina) {
        return;
    }
    const estado = pagina.querySelector("[data-estado-avisos]");
    const botones = Object.fromEntries([...pagina.querySelectorAll("[data-accion-avisos]")].map((boton) => [boton.dataset.accionAvisos, boton]));
    pagina.querySelector("[data-instalar]").hidden = instalada;
    // Cada navegador guarda la opción en un lugar distinto: solo se muestran los pasos del que está abierto.
    const agente = navigator.userAgent;
    const navegador = /Instagram|FBAN|FBAV|; wv\)/.test(agente) ? "dentro"
        : esIphone ? (/CriOS/.test(agente) ? "chrome" : "safari") : /Android/.test(agente) ? "android" : "computadora";
    const mostrarPasos = (cual) => pagina.querySelectorAll("[data-pasos]").forEach((pasos) => { pasos.hidden = pasos.dataset.pasos !== cual; });
    mostrarPasos(navegador);
    const instalar = pagina.querySelector("[data-instalar-app]");
    addEventListener("beforeinstallprompt", (evento) => {
        // Chrome en Android y en computadora permite instalar con un solo botón.
        evento.preventDefault();
        instalar.hidden = false;
        mostrarPasos("");
        instalar.onclick = async () => {
            instalar.hidden = true;
            evento.prompt();
            if ((await evento.userChoice).outcome !== "accepted") {
                mostrarPasos(navegador);
            }
        };
    });
    addEventListener("appinstalled", () => { pagina.querySelector("[data-instalar]").hidden = true; });
    const mostrar = (texto, visibles) => {
        estado.textContent = texto;
        Object.entries(botones).forEach(([accion, boton]) => { boton.hidden = !visibles.includes(accion); });
    };
    const LISTO = "Los avisos están activos en este dispositivo.";
    const BLOQUEADO = "Los avisos están bloqueados. Actívalos en Configuración, Notificaciones, Agenda, y vuelve a abrir la app.";

    const enviar = async (accion, suscripcion) => {
        const datos = new FormData();
        datos.set("csrf", pagina.querySelector("[name=csrf]")?.value ?? "");
        datos.set("accion", accion);
        if (suscripcion) {
            datos.set("suscripcion", JSON.stringify(suscripcion));
        }
        const respuesta = await fetch("avisos.php", { method: "POST", body: datos });
        return respuesta.ok && (await respuesta.json()).ok;
    };
    const ejemplo = (registro) => registro.showNotification("Nueva solicitud de cita", {
        body: "Sofía, Denver, 5 feb a las 14:00 (ejemplo)", icon: "../web/assets/panel/logo-192.png", data: { url: "index.html" },
    });

    const acciones = {
        async activar() {
            // El permiso se pide primero: el teléfono solo lo acepta justo después del toque.
            const permiso = await Notification.requestPermission();
            if (permiso !== "granted") {
                mostrar(permiso === "denied" ? BLOQUEADO : "Para avisarte, toca Permitir cuando el teléfono lo pregunte.", permiso === "denied" ? [] : ["activar"]);
                return;
            }
            const registro = await navigator.serviceWorker.ready;
            if (muestra) {
                await ejemplo(registro);
                mostrar("Así se verán tus avisos. Esta es una muestra: los avisos reales llegan cuando la agenda esté en su propio sitio.", ["probar"]);
                return;
            }
            const clave = Uint8Array.from(atob(pagina.dataset.avisos.replace(/-/g, "+").replace(/_/g, "/")), (letra) => letra.charCodeAt(0));
            const suscripcion = await registro.pushManager.getSubscription()
                ?? await registro.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: clave });
            const llego = await enviar("activar", suscripcion);
            mostrar(llego ? `${LISTO} Te mandamos uno de prueba.` : "No pudimos mandar el aviso de prueba. Vuelve a intentarlo.", llego ? ["probar", "desactivar"] : ["activar"]);
        },
        async probar() {
            const llego = muestra ? (await ejemplo(await navigator.serviceWorker.ready), true) : await enviar("probar");
            estado.textContent = llego ? "Listo, te mandamos un aviso." : "No llegó. Desactiva los avisos y actívalos otra vez.";
        },
        async desactivar() {
            await (await (await navigator.serviceWorker.ready).pushManager.getSubscription())?.unsubscribe();
            await enviar("desactivar");
            mostrar("Ya no recibirás avisos en este dispositivo.", ["activar"]);
        },
    };
    Object.entries(botones).forEach(([accion, boton]) => boton.addEventListener("click", async () => {
        boton.disabled = true;
        try {
            await acciones[accion]();
        } catch {
            estado.textContent = "Algo falló. Revisa tu conexión y vuelve a intentarlo.";
        } finally {
            boton.disabled = false;
        }
    }));

    if (!puede) {
        mostrar(esIphone && !instalada ? "Primero instala la app con los pasos de arriba. Después ábrela desde su ícono, entra a Ajustes y activa los avisos."
            : "Este navegador no puede recibir avisos. Actualiza tu teléfono o abre la agenda desde tu pantalla de inicio.", []);
        return;
    }
    navigator.serviceWorker.register("sw.js").then(async (registro) => {
        if (Notification.permission === "denied") {
            mostrar(BLOQUEADO, []);
        } else if (await registro.pushManager.getSubscription()) {
            mostrar(LISTO, ["probar", "desactivar"]);
        } else {
            mostrar(estado.textContent, ["activar"]);
        }
    }).catch(() => mostrar("No pudimos preparar los avisos. Vuelve a abrir esta página.", []));
})();

document.querySelector("[data-copiar-link]")?.addEventListener("click", async (evento) => {
    const link = new URL(evento.currentTarget.dataset.copiarLink, location.href).href;
    const estado = document.querySelector("[data-link-copiado]");
    try {
        await navigator.clipboard.writeText(link);
        estado.textContent = "Link copiado.";
    } catch {
        estado.textContent = link; // Sin permiso para copiar: se muestra para copiarlo a mano.
    }
});

document.querySelector("[data-ver-qr]")?.addEventListener("click", (evento) => {
    const boton = evento.currentTarget;
    const cuadro = document.querySelector("[data-qr]");
    const abrir = cuadro.hidden;
    if (abrir && !cuadro.firstChild) {
        cuadro.innerHTML = codigoQr(new URL(document.querySelector("[data-copiar-link]").dataset.copiarLink, location.href).href);
    }
    cuadro.hidden = !abrir;
    boton.setAttribute("aria-expanded", String(abrir));
    boton.textContent = abrir ? "Ocultar código QR" : "Mostrar código QR";
    if (abrir) {
        cuadro.scrollIntoView({ block: "center" }); // En el celular, la barra de abajo lo taparía.
    }
});
