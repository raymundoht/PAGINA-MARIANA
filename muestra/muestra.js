// Muestra para GitHub Pages: responde con datos inventados lo que en el sistema real responde el servidor.
(() => {
  const TEXT = {
    es: ['Muestra: las solicitudes no se envían', 'Muestra con datos inventados', 'Es una muestra: aquí no se guardan cambios.'],
    en: ['Preview: requests are not sent', '', ''],
    fr: ['Aperçu : les demandes ne sont pas envoyées', '', ''],
  };
  const words = TEXT[document.documentElement.lang] ?? TEXT.es;
  const panel = document.documentElement.hasAttribute('data-panel');
  const css = document.createElement('style');
  css.textContent = `.muestra{z-index:20;padding:.45rem 1rem;border-radius:99rem;background:#15171a;color:#fff;font:600 .8rem/1.3 "Hanken Grotesk",sans-serif}
.muestra--pagina{position:fixed;inset:auto .75rem .75rem auto}
.muestra--nota{width:fit-content;margin:0 0 1rem;border-radius:1rem}
@media(max-width:40rem){.muestra--pagina span{display:none}}
.muestra--panel{width:fit-content;max-width:calc(100% - 6.5rem);margin:0 0 1rem}
:root[data-tema=oscuro] .muestra{background:#f1f2f4;color:#111316}
.muestra--aviso{position:fixed;inset:1rem 1rem auto;width:fit-content;margin:auto;padding:.8rem 1.4rem;font-size:1rem}`;
  document.head.append(css);

  addEventListener('DOMContentLoaded', () => {
    const badge = document.createElement('p');
    badge.className = `muestra muestra--${panel ? 'panel' : 'pagina'}`;
    const [label, detail] = words[panel ? 1 : 0].split(/(?= ?:)/);
    const rest = document.createElement('span');
    rest.textContent = detail ?? '';
    badge.append(label, rest);
    if (panel) document.querySelector('.encabezado').after(badge);
    else document.body.append(badge);
    if (panel) return;
    const note = document.createElement('p');
    note.className = 'muestra muestra--nota';
    note.textContent = words[0];
    document.querySelector('#agenda-title')?.after(note);
  });

  const realFetch = window.fetch.bind(window);
  let data;
  const cargar = () => data ??= realFetch(`${panel ? '../' : ''}muestra/datos.json`).then((response) => response.json());
  const reply = (body, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
  window.fetch = async (resource, options) => {
    const url = new URL(typeof resource === 'string' ? resource : resource.url, location.href);
    const endpoint = url.pathname.match(/\/api\/(\w+)\.php$/)?.[1];
    if (!endpoint) return realFetch(resource, options);
    const { sedes, dias } = await cargar();
    if (endpoint === 'sedes') return reply(sedes);
    if (endpoint === 'espera') return reply({ ok: true }, 201);
    if (endpoint === 'disponibilidad') {
      const { sede, mes, tamano } = Object.fromEntries(url.searchParams);
      const today = new Date().toISOString().slice(0, 10);
      const open = Object.entries(dias[`${sede}|${mes}|${tamano}`] ?? {}).filter(([day]) => day > today);
      return reply({ mes, dias: Object.fromEntries(open) });
    }
    const venue = sedes.sedes.find(({ id }) => String(id) === options.body.get('sede_id'));
    return reply({ folio: 'MUESTRA', ciudad: venue.ciudad, fecha: options.body.get('fecha'), hora: options.body.get('hora') }, 201);
  };

  if (panel) {
    let timer;
    const notice = () => {
      document.querySelector('.muestra--aviso')?.remove();
      const box = document.createElement('p');
      box.className = 'muestra muestra--aviso';
      box.setAttribute('role', 'status');
      box.textContent = words[2];
      (document.querySelector('dialog[open]') ?? document.body).append(box);
      clearTimeout(timer);
      timer = setTimeout(() => box.remove(), 3500);
    };
    addEventListener('submit', (event) => {
      if ((event.submitter?.getAttribute('formmethod') ?? event.target.getAttribute('method')) === 'dialog') return;
      event.preventDefault();
      notice();
    }, true);
    addEventListener('click', (event) => {
      if (!event.target.closest('a[data-sin-muestra]')) return;
      event.preventDefault();
      notice();
    }, true);
  }
})();
