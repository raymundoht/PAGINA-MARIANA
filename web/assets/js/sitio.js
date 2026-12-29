import { initTrabajos } from './trabajos.js';
import { initAgenda } from './agenda.js';

const { locale, loadingPlaces, emptyPlaces, strings } = JSON.parse(document.querySelector('#site-copy').textContent);
const translate = (key, values = {}) => strings[key].replace(/\{(\w+)\}/g, (_, name) => values[name] ?? '');
const shortDate = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' });
const dateRange = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
const formatDate = (date, formatter = shortDate) => formatter.format(new Date(`${date}T00:00:00Z`));

// El año solo se escribe cuando la estancia cruza de un año a otro.
function rangeText({ inicio, fin }) {
  const formatter = inicio.slice(0, 4) === fin.slice(0, 4) ? shortDate : dateRange;
  const sameMonth = inicio.slice(0, 7) === fin.slice(0, 7) && !locale.startsWith('en');
  return translate('date_range', {
    start: sameMonth ? String(Number(inicio.slice(8))) : formatDate(inicio, formatter),
    end: formatDate(fin, formatter),
  });
}

function fitHeroName() {
  const name = document.querySelector('.hero-name');
  const title = name.parentElement;
  let lastWidth = 0;
  let inkWidth = 0;
  function fit(force = false) {
    const width = title.clientWidth;
    if (!width) return;
    if (!inkWidth || force) {
      name.style.fontSize = '100px';
      inkWidth = name.offsetWidth;
      name.style.removeProperty('font-size');
    }
    if (!inkWidth) return;
    const size = 100 * width / inkWidth;
    if (width !== lastWidth || force) {
      title.style.setProperty('--name-size', `${size}px`);
      lastWidth = width;
    }
    title.style.setProperty('--name-scale', String(Math.min(1, title.clientHeight * 0.82 / size)));
  }
  new ResizeObserver(() => fit()).observe(title);
  document.fonts.load('100 100px Antonio', 'Mariana').then(() => fit(true)).catch(() => {});
  fit();
}

const itinerary = document.querySelector('#itinerary');
const template = document.querySelector('#stay-template');
const status = document.querySelector('#places-status');
const placesEmpty = document.querySelector('#places-empty');
const retry = document.querySelector('.places-retry');
const locationLine = document.querySelector('#live-location');
const agenda = initAgenda({ locale, strings, translate, loadPlaces });

function renderPlaces({ hoy, sedes }) {
  const stays = sedes.flatMap((sede) => sede.estancias.map((stay) => ({ sede, stay })));
  stays.sort((a, b) => a.stay.inicio.localeCompare(b.stay.inicio));
  const rows = [
    ...stays,
    ...sedes.filter((sede) => !sede.estancias.length).map((sede) => ({ sede, stay: null })),
  ];

  itinerary.replaceChildren(...rows.map(({ sede, stay }) => {
    const row = template.content.firstElementChild.cloneNode(true);
    row.querySelector('.stay-city').textContent = sede.ciudad;
    row.querySelector('.stay-country').textContent = sede.pais;
    row.querySelector('.stay-dates').textContent = stay
      ? rangeText(stay)
      : strings.announce;
    const here = row.querySelector('.stay-here');
    if (stay && hoy && String(hoy.sede_id) === String(sede.id) && hoy.hasta === stay.fin) {
      here.textContent = strings.here;
      here.hidden = false;
    }
    const link = row.querySelector('a');
    link.textContent = stay ? strings.book : strings.notify_me;
    if (stay) link.setAttribute('aria-label', translate('book_at', { city: sede.ciudad }));
    link.hidden = false;
    link.addEventListener('click', () => agenda.selectPlace(String(sede.id), true, stay?.inicio.slice(0, 7)));
    return row;
  }));
  placesEmpty.hidden = stays.length > 0;

  const next = stays[0];
  const text = hoy
    ? translate('now', { city: hoy.ciudad, date: formatDate(hoy.hasta) })
    : next && translate('future', { city: next.sede.ciudad, date: formatDate(next.stay.inicio) });
  locationLine.textContent = text || '';
  locationLine.hidden = !text;
}

async function loadPlaces(event) {
  const requester = event?.currentTarget;
  status.textContent = loadingPlaces;
  agenda.setPlacesStatus(loadingPlaces);
  retry.hidden = true;
  try {
    const response = await fetch('api/sedes.php', { cache: 'no-store' });
    if (!response.ok) throw new Error('Could not load locations');
    const data = await response.json();
    renderPlaces(data);
    status.textContent = '';
    agenda.setPlaces(data.sedes, emptyPlaces);
    if (requester === retry) {
      itinerary.querySelector('.stay-city')?.focus();
    } else if (requester) {
      document.querySelector('#sede_id').focus();
    }
  } catch {
    status.textContent = strings.places_error;
    placesEmpty.hidden = false;
    retry.hidden = false;
    agenda.setPlacesStatus(strings.places_error, true);
    requester?.focus();
  }
}

retry.addEventListener('click', loadPlaces);
const hero = document.querySelector('.hero');
const heroCopy = document.querySelector('.hero-copy');
new ResizeObserver(() => {
  const space = parseFloat(getComputedStyle(hero).paddingBottom);
  hero.parentElement.style.setProperty('--hero-copy', `${heroCopy.offsetHeight + space}px`);
}).observe(heroCopy);
fitHeroName();
initTrabajos({
  wantDesign: (design) => agenda.selectDesign(design),
  wantSimilar: (photo) => agenda.selectReference(photo),
});
loadPlaces();

// El menú marca en qué apartado vas.
const sections = new Map([...document.querySelectorAll('.site-nav a')].map((link) => [document.querySelector(link.hash), link]));
const reader = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
  sections.get(target).toggleAttribute('aria-current', isIntersecting);
  if (isIntersecting) sections.get(target).setAttribute('aria-current', 'location');
}), { rootMargin: '-45% 0px -54% 0px' });
sections.forEach((_, section) => reader.observe(section));
