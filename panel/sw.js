"use strict";

// Vive aparte de la página: recibe los avisos aunque la app esté cerrada.
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (evento) => evento.waitUntil(self.clients.claim()));

self.addEventListener("push", (evento) => {
    let aviso = {};
    try {
        aviso = evento.data.json();
    } catch {
        // Aun sin datos, el teléfono exige mostrar algo.
    }
    evento.waitUntil(Promise.all([
        self.registration.showNotification(aviso.titulo ?? "Agenda Mariana", {
            body: aviso.texto ?? "Tienes una novedad en tu agenda.",
            icon: "../web/assets/panel/icono-192.png",
            data: { url: aviso.url ?? "index.html" },
        }),
        Number.isInteger(aviso.pendientes) ? navigator.setAppBadge?.(aviso.pendientes)?.catch(() => {}) : null,
    ]));
});

self.addEventListener("notificationclick", (evento) => {
    evento.notification.close();
    const destino = new URL(evento.notification.data.url, self.registration.scope).href;
    evento.waitUntil((async () => {
        const [abierta] = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
        if (!abierta) {
            return self.clients.openWindow(destino);
        }
        await abierta.focus();
        return abierta.navigate(destino).catch(() => self.clients.openWindow(destino));
    })());
});
