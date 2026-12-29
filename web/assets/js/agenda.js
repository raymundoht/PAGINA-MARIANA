const dateKey = (date) => date.toISOString().slice(0, 10);
const utcDate = (date) => new Date(`${date}T00:00:00Z`);
const dayOffset = (date) => (date.getUTCDay() + 6) % 7;
const addDays = (date, delta) => new Date(date.getTime() + delta * 86400000);

function stayMonths(stays) {
  const months = new Set();
  for (const stay of stays) {
    const first = utcDate(`${stay.inicio.slice(0, 7)}-01`);
    for (let month = first; dateKey(month) <= stay.fin; month.setUTCMonth(month.getUTCMonth() + 1)) {
      months.add(dateKey(month).slice(0, 7));
    }
  }
  return [...months].sort();
}

function makeButton(label) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'button';
  button.textContent = label;
  return button;
}

async function photoAsJpeg(file) {
  if (!/^(image\/(jpeg|png|webp))$/i.test(file.type) && (file.type || !/\.(jpe?g|png|webp)$/i.test(file.name))) {
    throw new Error('formato');
  }
  const source = URL.createObjectURL(file);
  try {
    const image = new Image();
    image.src = source;
    await image.decode();
    const scale = Math.min(1, 2000 / Math.max(image.naturalWidth, image.naturalHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    const jpeg = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.87));
    if (!jpeg || jpeg.type !== 'image/jpeg') throw new Error('formato');
    if (jpeg.size > 8 * 1024 * 1024) throw new Error('peso');
    return jpeg;
  } finally {
    URL.revokeObjectURL(source);
  }
}

function escapeCalendarText(value) {
  return value.replaceAll('\\', '\\\\').replace(/\r\n|\r|\n/g, '\\n').replace(/[,;]/g, '\\$&');
}

function foldCalendarLine(line) {
  const encoder = new TextEncoder();
  let bytes = 0;
  let result = '';
  for (const char of line) {
    const width = encoder.encode(char).length;
    if (bytes + width > 75) {
      result += '\r\n ';
      bytes = 1;
    }
    result += char;
    bytes += width;
  }
  return result;
}

const durationBySize = { chico: 120, mediano: 180, grande: 360, nose: 120 };
const fieldsByStep = [
  ['sede_id'],
  ['tipo', 'diseno', 'idea', 'tamano', 'zona_cuerpo', 'fotos'],
  ['fecha', 'hora'],
  ['nombre', 'telefono', 'instagram', 'mayor_edad'],
];

function calendarInstant(wallTime, zone) {
  if (!zone) return null;
  try {
    const offset = new Intl.DateTimeFormat('en', { timeZone: zone, timeZoneName: 'longOffset' });
    const offsetAt = (time) => {
      const label = offset.formatToParts(time).find(({ type }) => type === 'timeZoneName').value;
      const parts = /^GMT([+-])(\d{2}):(\d{2})$/.exec(label);
      return parts ? (parts[1] === '-' ? -1 : 1) * (+parts[2] * 60 + +parts[3]) * 60000 : 0;
    };
    return new Date(+wallTime - offsetAt(+wallTime - offsetAt(wallTime)));
  } catch {
    return null;
  }
}

function downloadCalendar({ folio, ciudad, fecha, hora, zona_horaria, duracion }, title, reference) {
  const stamp = (date) => date.toISOString().slice(0, 19).replace(/[-:]/g, '');
  const wallTime = new Date(`${fecha}T${hora}:00Z`);
  const instant = calendarInstant(wallTime, zona_horaria);
  const start = instant ?? wallTime;
  const end = new Date(+start + duracion * 60000);
  const suffix = instant ? 'Z' : '';
  const calendar = [
    'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Mariana Sketch//Appointments//EN', 'CALSCALE:GREGORIAN',
    'BEGIN:VEVENT', `UID:${escapeCalendarText(folio)}@mariana.sketch`, `DTSTAMP:${stamp(new Date())}Z`,
    `DTSTART:${stamp(start)}${suffix}`, `DTEND:${stamp(end)}${suffix}`, `SUMMARY:${escapeCalendarText(title)}`,
    `LOCATION:${escapeCalendarText(ciudad)}`, `DESCRIPTION:${escapeCalendarText(reference)}`,
    'STATUS:TENTATIVE', 'END:VEVENT', 'END:VCALENDAR', '',
  ].map(foldCalendarLine).join('\r\n');
  const url = URL.createObjectURL(new Blob([calendar], { type: 'text/calendar;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = `mariana-sketch-${folio}.ics`;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function makeChoice(name, value) {
  const label = document.createElement('label');
  label.className = 'agenda-choice';
  const input = document.createElement('input');
  input.type = 'radio';
  input.name = name;
  input.value = value;
  input.setAttribute('aria-describedby', `error-${name}`);
  label.append(input);
  return label;
}

export function initAgenda({ locale, strings, translate, loadPlaces }) {
  const get = (id) => document.getElementById(id);
  const section = get('agendar');
  const layout = get('agenda-layout');
  const panels = layout.querySelectorAll('[data-agenda-step]');
  const heading = get('agenda-step-title');
  const stepCount = get('agenda-step-count');
  const stepName = get('agenda-step-name');
  const back = get('agenda-back');
  const forward = get('agenda-next');
  const agendaPlaces = get('agenda-places');
  const placesRetry = get('agenda-retry-places');
  const placeGroup = get('sede_id');
  const placeOptions = get('agenda-venues');
  const flashOptions = get('flash-options');
  const designsList = get('agenda-design-options');
  const wait = get('agenda-wait');
  const waitForm = get('wait-form');
  const waitTitle = get('wait-title');
  const waitStatus = get('wait-status');
  const waitSubmit = get('submit-wait');
  const monthLabel = get('calendar-month');
  const previous = get('previous-month');
  const next = get('next-month');
  const grid = get('date-grid');
  const calendarStatus = get('calendar-status');
  const calendarRetry = get('calendar-retry');
  const timePicker = get('time-picker');
  const times = get('times');
  const status = get('booking-status');
  const submitStatus = get('submit-status');
  const form = get('booking');
  const submit = get('submit-booking');
  const fileInput = get('fotos');
  const previews = get('photo-previews');
  const success = get('booking-success');
  const designs = JSON.parse(get('agenda-designs').textContent);
  const labels = JSON.parse(get('agenda-labels').textContent);
  const photos = [];
  const format = (options) => new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' });
  const monthFormat = format({ month: 'long', year: 'numeric' });
  const dateFormat = format({ month: 'long', day: 'numeric' });
  const rangeDate = format({ year: 'numeric', month: 'long', day: 'numeric' });
  const fullDate = format({ weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
  const weekShort = format({ weekday: 'short' });
  const weekLong = format({ weekday: 'long' });
  const weekdayNames = Array.from({ length: 7 }, (_, index) => {
    const date = addDays(utcDate('2027-01-04'), index);
    return { short: weekShort.format(date), long: weekLong.format(date) };
  });
  let step = 1;
  let venues = new Map();
  let venue = null;
  let months = [];
  let month = '';
  let available = {};
  let selectedDay = '';
  let selectedTime = '';
  let selectedHours = [];
  let slotSize = '';
  let loadedSize = '';
  let activeRequest;
  let loading = false;
  let busy = false;
  let processingPhotos = false;
  let waitReceipt;
  let receipt;

  const size = () => form.elements.tamano.value;
  const type = () => form.elements.tipo.value;
  const design = () => form.elements.diseno.value;
  const canBook = () => months.length > 0;

  function updateActions() {
    back.hidden = step === 1;
    forward.hidden = step === 4 || (step === 1 && (!venues.size || (venue && !canBook())));
    submit.hidden = step !== 4;
    back.disabled = busy;
    forward.disabled = busy || (step === 2 && processingPhotos) || (step === 3 && loading);
    submit.disabled = busy || processingPhotos;
    waitSubmit.disabled = busy;
  }

  function showStep(target, focus = true) {
    const direction = Math.sign(target - step);
    step = target;
    panels.forEach((panel) => { panel.hidden = Number(panel.dataset.agendaStep) !== step; });
    layout.querySelectorAll('[data-segment]').forEach((segment) => {
      segment.classList.toggle('is-filled', Number(segment.dataset.segment) <= step);
    });
    if (direction && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      [...panels].filter((panel) => !panel.hidden).forEach((panel) => panel.animate(
        [{ opacity: 0, translate: `${direction * 2.5}rem` }, { opacity: 1, translate: '0' }],
        { duration: 380, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' },
      ));
    }
    stepCount.textContent = translate('step_count', { step });
    stepName.textContent = labels.steps[step - 1];
    submitStatus.textContent = '';
    updateActions();
    if (focus) heading.focus();
    if (step === 2 && type() === 'flash' && design()) {
      const chosen = form.querySelector('[name="diseno"]:checked').closest('label');
      designsList.scrollTop = Math.max(0, chosen.offsetTop - 4);
    }
    if (step === 3 && size() && loadedSize !== size() && !loading) {
      const targetMonth = selectedDay.slice(0, 7) || month || months[0];
      if (targetMonth) loadMonth(targetMonth, { scan: !month && !selectedDay });
    }
    if (step === 4) updateReview();
  }

  function fieldControls(name, prefix = '') {
    return layout.querySelectorAll(`[aria-describedby~="${prefix}error-${name}"]`);
  }

  function setError(name, message = '', prefix = '') {
    const error = get(`${prefix}error-${name}`);
    if (!error) return;
    error.textContent = message;
    error.hidden = !message;
    fieldControls(name, prefix).forEach((control) => {
      if (message) control.setAttribute('aria-invalid', 'true');
      else control.removeAttribute('aria-invalid');
    });
  }

  function focusField(name, prefix = '') {
    if (name === 'diseno' && type() === 'flash') updateDesign(true);
    let control = [...fieldControls(name, prefix)].find((item) =>
      !item.disabled && !item.closest('[hidden]') && !item.matches('fieldset'));
    if (control === grid) control = grid.querySelector('[tabindex="0"]');
    if (control === times) control = times.querySelector('button');
    if (name === 'hora' && !control) control = grid.querySelector('[tabindex="0"]');
    if (name === 'diseno' && !control) control = form.querySelector('[name="tipo"]:checked');
    (control ?? (prefix ? waitStatus : heading)).focus();
  }

  function rangeLabel({ inicio, fin }) {
    const start = utcDate(inicio);
    const end = utcDate(fin);
    if (inicio === fin) return dateFormat.format(start);
    if (inicio.slice(0, 4) !== fin.slice(0, 4)) {
      return translate('date_range', { start: rangeDate.format(start), end: rangeDate.format(end) });
    }
    const sameMonth = inicio.slice(0, 7) === fin.slice(0, 7);
    const shortStart = sameMonth && !locale.startsWith('en');
    return translate('date_range', {
      start: shortStart ? String(start.getUTCDate()) : dateFormat.format(start),
      end: sameMonth && locale.startsWith('en') ? String(end.getUTCDate()) : dateFormat.format(end),
    });
  }

  function setPlacesStatus(message, error = false) {
    agendaPlaces.textContent = message;
    placesRetry.hidden = !error;
  }

  function setPlaces(sedes, emptyMessage) {
    venues = new Map(sedes.map((sede) => [String(sede.id), sede]));
    // Primero la ciudad que sigue en el viaje; al final, las que no tienen fechas.
    const firstStay = (sede) => sede.estancias[0]?.inicio ?? '9999';
    const ordered = [...sedes].sort((a, b) => firstStay(a).localeCompare(firstStay(b)));
    placeOptions.replaceChildren(...ordered.map((sede) => {
      const label = makeChoice('sede_id', String(sede.id));
      label.querySelector('input').required = true;
      const details = document.createElement('span');
      const city = document.createElement('strong');
      const country = document.createElement('span');
      city.textContent = sede.ciudad;
      country.textContent = sede.pais;
      details.append(city, country);
      const dates = document.createElement('span');
      dates.className = 'agenda-venue-dates';
      dates.append(...(sede.estancias.length ? sede.estancias.map(rangeLabel) : [strings.announce]).map((text) => {
        const line = document.createElement('span');
        line.textContent = text;
        return line;
      }));
      label.append(details, dates);
      return label;
    }));
    placeGroup.hidden = !venues.size;
    setPlacesStatus(venues.size ? '' : emptyMessage);
    applyPlace(venues.get(String(venue?.id)) ?? null);
    if (step > 1 && !canBook()) showStep(1, false);
  }

  function invalidateAvailability() {
    activeRequest?.abort();
    available = {};
    selectedHours = [];
    loadedSize = '';
    loading = false;
    grid.removeAttribute('aria-busy');
    calendarStatus.textContent = '';
    calendarRetry.hidden = true;
    renderTimes();
  }

  function applyPlace(chosen) {
    const newMonths = chosen ? stayMonths(chosen.estancias) : [];
    const changed = venue?.id !== chosen?.id || months.join() !== newMonths.join();
    venue = chosen;
    months = newMonths;
    for (const option of placeOptions.querySelectorAll('input')) {
      option.checked = option.value === String(venue?.id);
    }
    if (changed) {
      month = selectedDay = selectedTime = slotSize = '';
      invalidateAvailability();
      status.textContent = '';
      ['sede_id', 'fecha', 'hora'].forEach((name) => setError(name));
    }
    get('local-time').textContent = venue ? translate('local_time', { city: venue.ciudad }) : '';
    wait.hidden = !venue || canBook();
    if (!wait.hidden) {
      const notified = waitReceipt === venue.id;
      waitTitle.textContent = translate('wait_title', { city: venue.ciudad });
      waitForm.hidden = notified;
      waitStatus.textContent = notified ? translate('wait_success', { city: venue.ciudad }) : '';
    }
    if (changed) {
      ['nombre', 'telefono'].forEach((name) => setError(name, '', 'wait-'));
    }
    renderDesignNote();
    updateActions();
  }

  function reopen() {
    receipt = null;
    success.hidden = true;
    layout.hidden = false;
  }

  function selectPlace(id, scroll = false, startMonth = '') {
    const chosen = venues.get(String(id));
    if (busy || !chosen) return;
    reopen();
    applyPlace(chosen);
    // Cada estancia abre el calendario en su propio mes, aunque la ciudad se repita en el año.
    if (months.includes(startMonth) && month !== startMonth && !selectedDay.startsWith(startMonth)) {
      selectedDay = selectedTime = slotSize = '';
      invalidateAvailability();
      month = startMonth;
    }
    showStep(1, scroll);
    if (scroll) section.scrollIntoView();
  }

  function renderDesignNote() {
    const note = get('agenda-design-note');
    const image = type() === 'flash' ? designs[design()]?.image
      : type() === 'propia' ? photos.find((photo) => photo.reference)?.reference : '';
    note.hidden = !image;
    note.replaceChildren();
    if (!image) return;
    const thumbnail = new Image();
    thumbnail.src = image;
    thumbnail.alt = '';
    const text = document.createElement('span');
    text.textContent = type() === 'flash' ? strings.design_ready : strings.reference_ready;
    note.append(thumbnail, text);
  }

  // Con un diseño ya elegido basta con verlo: la lista se abre solo si quiere cambiarlo.
  const ideaLabel = get('idea-label');
  const ideaLabelText = ideaLabel.textContent;
  const ideaHelpText = get('idea-help').textContent;
  const hasDesign = () => type() === 'flash' && Boolean(designs[design()]);

  function updateDesign(open = false) {
    const collapsed = hasDesign() && !open;
    flashOptions.classList.toggle('is-chosen', collapsed);
    get('change-design').hidden = !collapsed;
    ideaLabel.textContent = hasDesign() ? strings.design_changes : ideaLabelText;
    get('idea-help').textContent = hasDesign() ? strings.design_changes_help : ideaHelpText;
    form.elements.idea.required = !hasDesign();
    if (hasDesign()) setError('idea');
    renderDesignNote();
  }

  get('change-design').addEventListener('click', () => {
    updateDesign(true);
    form.querySelector('[name="diseno"]:checked').focus();
  });

  function updateType() {
    flashOptions.hidden = type() !== 'flash';
    get('cover-help').classList.toggle('is-required', type() === 'coverup');
    if (type() !== 'coverup') setError('fotos');
    updateDesign();
  }

  function goToRequest() {
    updateType();
    showStep(canBook() ? 2 : 1);
    if (window.location.hash !== '#agendar') window.history.pushState(null, '', '#agendar');
    section.scrollIntoView();
  }

  // Adjunta el tatuaje que le gustó como foto de referencia. Solo se conserva el último elegido.
  async function selectReference(url) {
    if (busy || processingPhotos) return;
    reopen();
    form.elements.tipo.value = 'propia';
    setError('tipo');
    const previous = photos.findIndex((photo) => photo.reference);
    if (previous >= 0) URL.revokeObjectURL(photos.splice(previous, 1)[0].url);
    const added = photos.length < 3 && addPhotos(async () => [await (await fetch(url)).blob()], url);
    goToRequest();
    await added;
    renderDesignNote();
  }

  function selectDesign(key) {
    if (busy || !Object.hasOwn(designs, key)) return;
    reopen();
    form.elements.tipo.value = 'flash';
    form.elements.diseno.value = key;
    setError('tipo');
    setError('diseno');
    goToRequest();
  }

  for (const [key, { name, image }] of Object.entries(designs)) {
    const option = makeChoice('diseno', key);
    const thumbnail = document.createElement('img');
    thumbnail.src = image;
    thumbnail.alt = name;
    thumbnail.loading = 'lazy';
    thumbnail.decoding = 'async';
    option.classList.add('agenda-design-option');
    option.append(thumbnail);
    designsList.append(option);
  }

  function renderTimes() {
    timePicker.hidden = !loadedSize || !selectedDay || !selectedHours.length || !selectedDay.startsWith(month);
    times.replaceChildren(...selectedHours.map((hour) => {
      const button = makeButton(hour);
      button.setAttribute('aria-pressed', String(hour === selectedTime && slotSize === size()));
      button.addEventListener('click', () => {
        if (loading || loadedSize !== size()) return;
        selectedTime = hour;
        slotSize = size();
        setError('hora');
        status.textContent = '';
        [...times.children].forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
      });
      return button;
    }));
  }

  function setActiveDay(button, focus = false) {
    if (!button) return;
    const active = grid.querySelector('button[tabindex="0"]');
    if (active) active.tabIndex = -1;
    button.tabIndex = 0;
    if (focus) button.focus();
  }

  function gridElement(role) {
    const element = document.createElement('div');
    element.setAttribute('role', role);
    return element;
  }

  function renderCalendar(focusDay = '') {
    grid.replaceChildren();
    if (!month) return;
    const first = utcDate(`${month}-01`);
    monthLabel.textContent = monthFormat.format(first);
    const monthIndex = months.indexOf(month);
    previous.disabled = monthIndex <= 0;
    next.disabled = monthIndex === months.length - 1;
    const weekdays = gridElement('row');
    weekdayNames.forEach(({ short, long }) => {
      const header = gridElement('columnheader');
      header.textContent = short;
      header.setAttribute('aria-label', long);
      weekdays.append(header);
    });
    grid.append(weekdays);

    let day = addDays(first, -dayOffset(first));
    do {
      const week = gridElement('row');
      for (let weekday = 0; weekday < 7; weekday++, day = addDays(day, 1)) {
        const cell = gridElement('gridcell');
        const key = dateKey(day);
        if (key.startsWith(month)) {
          const button = makeButton(String(day.getUTCDate()));
          button.className = 'day';
          button.dataset.date = key;
          button.tabIndex = -1;
          button.setAttribute('aria-label', fullDate.format(day));
          button.setAttribute('aria-disabled', String(!available[key]?.length));
          button.setAttribute('aria-pressed', String(selectedDay === key && Boolean(available[key]?.length)));
          cell.append(button);
        }
        week.append(cell);
      }
      grid.append(week);
    } while (dateKey(day).startsWith(month));

    const preferredDay = focusDay || (selectedDay.startsWith(month) ? selectedDay : Object.keys(available).sort()[0]);
    const target = [...grid.querySelectorAll('button')].find((button) => button.dataset.date === preferredDay);
    setActiveDay(target ?? grid.querySelector('button'));
  }

  async function loadMonth(targetMonth, { scan = false, focusDay = '' } = {}) {
    if (!targetMonth) return;
    activeRequest?.abort();
    const controller = new AbortController();
    activeRequest = controller;
    const candidates = scan ? months.slice(months.indexOf(targetMonth)) : [targetMonth];
    const requestedSize = size();
    month = targetMonth;
    available = {};
    loadedSize = '';
    loading = true;
    calendarRetry.hidden = true;
    calendarStatus.textContent = strings.availability_loading;
    grid.setAttribute('aria-busy', 'true');
    updateActions();
    renderCalendar(focusDay);
    if (focusDay && step === 3) grid.querySelector('[tabindex="0"]')?.focus();
    renderTimes();
    try {
      for (const candidate of candidates) {
        month = candidate;
        const query = new URLSearchParams({ sede: venue.id, mes: candidate, tamano: requestedSize });
        const response = await fetch(`api/disponibilidad.php?${query}`, { signal: controller.signal, cache: 'no-store' });
        if (!response.ok) throw new Error('Could not load times');
        const data = await response.json();
        if (controller.signal.aborted) return;
        if (data.mes !== candidate || !data.dias || typeof data.dias !== 'object') throw new Error('Invalid calendar response');
        available = data.dias;
        if (Object.keys(available).length) break;
      }
      loadedSize = requestedSize;
      if (selectedDay.startsWith(month)) {
        selectedHours = [...(available[selectedDay] ?? [])].sort();
        if (selectedTime && !selectedHours.includes(selectedTime)) {
          if (slotSize !== requestedSize) status.textContent = strings.size_conflict;
          selectedTime = slotSize = '';
        } else if (selectedTime) {
          slotSize = requestedSize;
        }
        if (!selectedHours.length) selectedDay = '';
      }
      calendarStatus.textContent = Object.keys(available).length ? '' : strings.no_availability;
    } catch {
      if (controller.signal.aborted) return;
      calendarStatus.textContent = strings.availability_error;
      calendarRetry.hidden = false;
    } finally {
      if (!controller.signal.aborted) {
        loading = false;
        grid.removeAttribute('aria-busy');
        const focusedDay = grid.contains(document.activeElement) ? document.activeElement.dataset.date : '';
        renderCalendar(focusedDay || focusDay);
        if (focusedDay && step === 3) grid.querySelector('[tabindex="0"]')?.focus();
        renderTimes();
        updateActions();
      }
    }
  }

  placesRetry.addEventListener('click', loadPlaces);
  placeOptions.addEventListener('change', (event) => applyPlace(venues.get(event.target.value)));
  previous.addEventListener('click', () => loadMonth(months[months.indexOf(month) - 1]));
  next.addEventListener('click', () => loadMonth(months[months.indexOf(month) + 1]));
  calendarRetry.addEventListener('click', () => loadMonth(month, { focusDay: selectedDay || `${month}-01` }));

  grid.addEventListener('click', (event) => {
    const button = event.target.closest('.day');
    if (!button || busy || loading) return;
    setActiveDay(button);
    if (button.getAttribute('aria-disabled') === 'true') return;
    const day = button.dataset.date;
    if (day !== selectedDay) selectedTime = slotSize = '';
    selectedDay = day;
    selectedHours = [...available[day]].sort();
    setError('fecha');
    setError('hora');
    status.textContent = '';
    grid.querySelectorAll('[aria-pressed=true]').forEach((item) => item.setAttribute('aria-pressed', 'false'));
    button.setAttribute('aria-pressed', 'true');
    renderTimes();
  });

  grid.addEventListener('keydown', (event) => {
    const button = event.target.closest('.day');
    const delta = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
    if (!button || !delta) return;
    event.preventDefault();
    const day = dateKey(addDays(utcDate(button.dataset.date), delta));
    const targetMonth = day.slice(0, 7);
    if (targetMonth === month) {
      setActiveDay(grid.querySelector(`[data-date="${day}"]`), true);
    } else if (months.includes(targetMonth)) {
      loadMonth(targetMonth, { focusDay: day });
    }
  });

  function renderPhotos(focusIndex = -1) {
    previews.replaceChildren(...photos.map(({ url }, index) => {
      const item = document.createElement('li');
      const image = new Image();
      const number = index + 1;
      image.src = url;
      image.alt = translate('photo_preview', { number });
      const remove = makeButton(translate('remove_photo', { number }));
      remove.addEventListener('click', () => {
        const [removed] = photos.splice(index, 1);
        URL.revokeObjectURL(removed.url);
        setError('fotos');
        renderPhotos(index);
        renderDesignNote();
      });
      item.append(image, remove);
      return item;
    }));
    if (focusIndex >= 0) {
      const nearest = previews.children[Math.min(focusIndex, photos.length - 1)];
      (nearest?.querySelector('button') ?? fileInput).focus();
    }
  }

  async function addPhotos(readFiles, reference = '') {
    processingPhotos = true;
    fileInput.disabled = true;
    get('photos-status').textContent = strings.processing_photos;
    updateActions();
    try {
      const prepared = [];
      for (const file of await readFiles()) prepared.push(await photoAsJpeg(file));
      photos.push(...prepared.map((jpeg) => ({ jpeg, reference, url: URL.createObjectURL(jpeg) })));
    } catch (error) {
      setError('fotos', error.message === 'peso' ? strings.errors.peso : strings.errors.formato);
    } finally {
      processingPhotos = false;
      fileInput.disabled = false;
      get('photos-status').textContent = '';
      renderPhotos();
      updateActions();
    }
  }

  fileInput.addEventListener('change', () => {
    const files = [...fileInput.files];
    fileInput.value = '';
    setError('fotos');
    if (!files.length) return;
    if (files.length > 3 - photos.length) {
      setError('fotos', strings.errors.demasiadas);
      return;
    }
    addPhotos(() => files);
  });

  function reviewImage(source) {
    const image = new Image();
    image.src = source;
    image.alt = '';
    image.className = 'agenda-review-image';
    return image;
  }

  function reviewGroups() {
    const values = form.elements;
    const handle = values.instagram.value.trim().replace(/^@+/, '');
    const contact = [
      values.nombre.value.trim() || strings.not_provided,
      values.telefono.value.trim() || strings.not_provided,
      handle ? '@' + handle : strings.no_instagram,
      values.mayor_edad.checked ? strings.adult_yes : strings.adult_no,
    ];
    return [
      [venue.ciudad, venue.pais],
      [
        labels.types[type()],
        type() !== 'flash' ? '' : hasDesign() ? reviewImage(designs[design()].image) : labels.unknownDesign,
        values.idea.value.trim() || (hasDesign() ? strings.design_as_is : ''), labels.sizes[size()], values.zona_cuerpo.value.trim(),
        translate('photo_count', { count: photos.length }),
      ].filter(Boolean),
      [fullDate.format(utcDate(selectedDay)), `${selectedTime} (${translate('local_time', { city: venue.ciudad })})`],
      contact,
    ];
  }

  function renderReview(container, groups, editable = false) {
    container.replaceChildren(...groups.map((lines, index) => {
      const item = document.createElement('div');
      item.className = 'agenda-review-group';
      const header = document.createElement('div');
      const title = document.createElement('h5');
      title.textContent = labels.steps[index];
      header.append(title);
      if (editable) {
        const button = makeButton(strings.edit);
        button.classList.add('agenda-edit');
        button.setAttribute('aria-label', translate('edit_section', { label: labels.steps[index] }));
        button.addEventListener('click', () => {
          showStep(index + 1);
          if (index === 3) get('nombre').focus();
        });
        header.append(button);
      }
      item.append(header);
      for (const line of lines) {
        const text = document.createElement('p');
        text.append(line);
        item.append(text);
      }
      return item;
    }));
  }

  function updateReview() {
    renderReview(get('agenda-review'), reviewGroups(), true);
  }

  function contactErrors(values) {
    const errors = {};
    const name = values.nombre.value.trim();
    const phone = values.telefono.value.trim();
    const handle = values.instagram?.value.trim().replace(/^@+/, '');
    if (!name) errors.nombre = strings.errors.requerido;
    if (!phone) errors.telefono = strings.errors.requerido;
    else if (!/^\+[1-9]\d{6,14}$/.test(phone.replace(/[ .()-]/g, ''))) errors.telefono = strings.phone_error;
    if (handle && !/^[\w.]{1,30}$/.test(handle)) errors.instagram = strings.instagram_error;
    if (values.mayor_edad && !values.mayor_edad.checked) errors.mayor_edad = strings.adult_error;
    return errors;
  }

  function validate(target) {
    const values = form.elements;
    let errors = {};
    if (target === 1) {
      if (!venue) errors.sede_id = strings.choose_place;
      else if (!canBook()) return false;
    }
    if (target === 2) {
      if (!type()) errors.tipo = strings.errors.requerido;
      if (!hasDesign() && !values.idea.value.trim()) errors.idea = strings.errors.requerido;
      if (!size()) errors.tamano = strings.errors.requerido;
      if (!values.zona_cuerpo.value.trim()) errors.zona_cuerpo = strings.errors.requerido;
      if (type() === 'coverup' && !photos.length) errors.fotos = strings.cover_photo_error;
    }
    if (target === 3) {
      if (!selectedDay) errors.fecha = strings.choose_day;
      else if (!selectedTime || slotSize !== size()) errors.hora = strings.choose_time;
    }
    if (target === 4) errors = contactErrors(values);

    fieldsByStep[target - 1].forEach((name) => setError(name, errors[name]));
    const first = Object.keys(errors)[0];
    if (!first) return true;
    if (step !== target) showStep(target);
    submitStatus.textContent = strings.check_fields;
    focusField(first);
    return false;
  }

  function moveForward() {
    if (busy || processingPhotos || (step === 3 && loading)) return;
    submitStatus.textContent = '';
    if (step < 4 && validate(step)) showStep(step + 1);
  }

  forward.addEventListener('click', moveForward);
  back.addEventListener('click', () => showStep(step - 1));

  form.addEventListener('input', (event) => {
    const control = event.target;
    if (control.name) setError(control.name);
    submitStatus.textContent = '';
    if (step === 4 && control.name) updateReview();
  });
  form.addEventListener('change', (event) => {
    if (event.target.name === 'tipo') updateType();
    if (event.target.name === 'diseno') updateDesign(true);
    if (event.target.name === 'tamano') invalidateAvailability();
  });
  waitForm.addEventListener('input', (event) => {
    if (event.target.name) setError(event.target.name, '', 'wait-');
    waitStatus.textContent = '';
  });

  function cleanContact(payload) {
    const phone = payload.get('telefono').trim().replace(/[ .()-]/g, '');
    payload.set('nombre', payload.get('nombre').trim());
    payload.set('telefono', phone);
    payload.set('sede_id', String(venue.id));
  }

  function setBusy(value) {
    busy = value;
    for (const element of [form, waitForm, placeGroup]) {
      element.inert = value;
    }
    form.setAttribute('aria-busy', String(value));
    waitForm.setAttribute('aria-busy', String(value));
    updateActions();
  }

  async function send(endpoint, payload, message) {
    setBusy(true);
    message.textContent = strings.sending;
    try {
      const response = await fetch(endpoint, { method: 'POST', body: payload });
      const data = [201, 422].includes(response.status) ? await response.json() : null;
      return { code: response.status, data };
    } catch {
      return { code: 0, data: null };
    } finally {
      setBusy(false);
      message.textContent = '';
    }
  }

  function serverMessage(name, code) {
    if (name === 'telefono' && code === 'invalido') return strings.phone_error;
    if (name === 'fotos' && code === 'requerido') return strings.cover_photo_error;
    if (name === 'mayor_edad') return strings.adult_error;
    return strings.errors[code] ?? strings.errors.invalido;
  }

  function showSendError(code, message) {
    message.textContent = code === 429 ? strings.rate_limit : strings.send_error;
    message.focus();
  }

  waitForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy || !venue || canBook()) return;
    const errors = contactErrors(waitForm.elements);
    const first = Object.keys(errors)[0];
    if (first) {
      Object.entries(errors).forEach(([name, message]) => setError(name, message, 'wait-'));
      focusField(first, 'wait-');
      return;
    }
    const payload = new FormData(waitForm);
    cleanContact(payload);
    const { code, data } = await send(waitForm.action, payload, waitStatus);
    if (code === 201 && data?.ok) {
      waitReceipt = venue.id;
      waitForm.reset();
      waitForm.hidden = true;
      waitStatus.textContent = translate('wait_success', { city: venue.ciudad });
      waitStatus.focus();
    } else if (code === 422 && data?.campos) {
      const fields = Object.keys(data.campos).filter((name) => ['nombre', 'telefono'].includes(name));
      fields.forEach((name) => setError(name, serverMessage(name, data.campos[name]), 'wait-'));
      if (Object.hasOwn(data.campos, 'sede_id')) {
        setError('sede_id', serverMessage('sede_id', data.campos.sede_id));
        focusField('sede_id');
      } else if (fields.length) {
        focusField(fields[0], 'wait-');
      } else {
        showSendError(code, waitStatus);
      }
    } else {
      showSendError(code, waitStatus);
    }
  });

  function showSuccess(data, groups) {
    receipt = { ...data, zona_horaria: data.zona_horaria ?? venue.zona_horaria, duracion: Number(data.duracion) || durationBySize[size()] };
    get('booking-folio').textContent = translate('folio', { folio: data.folio });
    get('booking-receipt').textContent = translate('receipt_copy', {
      date: fullDate.format(utcDate(data.fecha)), time: data.hora, city: data.ciudad,
    });
    renderReview(get('booking-confirmed-summary'), groups);
    form.reset();
    photos.splice(0).forEach(({ url }) => URL.revokeObjectURL(url));
    renderPhotos();
    updateType();
    applyPlace(null);
    layout.hidden = true;
    success.hidden = false;
    success.querySelector('h3').focus();
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy || processingPhotos) return;
    if (step !== 4) return moveForward();
    if (![1, 2, 3, 4].every(validate)) return;

    const payload = new FormData(form);
    cleanContact(payload);
    payload.set('fecha', selectedDay);
    payload.set('hora', selectedTime);
    for (const field of ['instagram', 'idea', 'zona_cuerpo']) payload.set(field, payload.get(field).trim());
    if (type() !== 'flash') payload.delete('diseno');
    if (hasDesign() && !payload.get('idea')) payload.set('idea', strings.design_as_is);
    photos.forEach(({ jpeg }, index) => payload.append('fotos[]', jpeg, `referencia-${index + 1}.jpg`));

    const groups = reviewGroups();
    const { code, data } = await send(form.action, payload, submitStatus);
    if (code === 201 && data?.folio) {
      showSuccess(data, groups);
    } else if (code === 409) {
      const conflictMonth = selectedDay.slice(0, 7);
      selectedTime = slotSize = '';
      status.textContent = strings.occupied;
      showStep(3);
      loadMonth(conflictMonth);
    } else if (code === 422 && data?.campos) {
      const errors = Object.fromEntries(Object.entries(data.campos).map(([name, reason]) =>
        [name === 'fotos[]' ? 'fotos' : name, reason]));
      const target = fieldsByStep.findIndex((fields) => fields.some((name) => Object.hasOwn(errors, name)));
      if (target < 0) return showSendError(code, submitStatus);
      showStep(target + 1);
      fieldsByStep.flat().forEach((name) => {
        if (Object.hasOwn(errors, name)) setError(name, serverMessage(name, errors[name]));
      });
      submitStatus.textContent = strings.check_fields;
      focusField(fieldsByStep[target].find((name) => Object.hasOwn(errors, name)));
    } else {
      showSendError(code, submitStatus);
    }
  });

  get('download-appointment').addEventListener('click', () => {
    if (receipt) downloadCalendar(receipt, strings.event_title, translate('folio', { folio: receipt.folio }));
  });

  showStep(1, false);
  get('agenda-card').hidden = false;
  return { selectPlace, setPlaces, setPlacesStatus, selectDesign, selectReference };
}
