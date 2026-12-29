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

function downloadCalendar({ folio, ciudad, fecha, hora }, title, reference) {
  const stamp = (date) => date.toISOString().slice(0, 19).replace(/[-:]/g, '');
  const start = new Date(`${fecha}T${hora}:00Z`);
  const end = new Date(start.getTime() + 2 * 60 * 60 * 1000);
  const calendar = [
    'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Mariana Sketch//Appointments//EN', 'CALSCALE:GREGORIAN',
    'BEGIN:VEVENT', `UID:${escapeCalendarText(folio)}@mariana.sketch`, `DTSTAMP:${stamp(new Date())}Z`,
    `DTSTART:${stamp(start)}`, `DTEND:${stamp(end)}`, `SUMMARY:${escapeCalendarText(title)}`,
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

export function initAgenda({ locale, strings, translate, loadPlaces }) {
  const get = (id) => document.getElementById(id);
  const layout = get('agenda-layout');
  const agendaPlaces = get('agenda-places');
  const placesRetry = get('agenda-retry-places');
  const picker = get('picker');
  const placeSelect = get('sede_id');
  const calendar = get('calendar');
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
  const formFields = get('booking-fields');
  const submit = get('submit-booking');
  const fileInput = get('fotos');
  const previews = get('photo-previews');
  const success = get('booking-success');
  const photos = [];
  const format = (options) => new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' });
  const monthFormat = format({ month: 'long', year: 'numeric' });
  const dayFormat = format({ weekday: 'long', month: 'long', day: 'numeric' });
  const fullDate = format({ weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
  const weekShort = format({ weekday: 'short' });
  const weekLong = format({ weekday: 'long' });
  const weekdayNames = Array.from({ length: 7 }, (_, index) => {
    const date = addDays(utcDate('2027-01-04'), index);
    return { short: weekShort.format(date), long: weekLong.format(date) };
  });
  let venues = new Map();
  let venue = null;
  let months = [];
  let month = '';
  let available = {};
  let selectedDay = '';
  let selectedTime = '';
  let selectedHours = [];
  let activeRequest;
  let busy = false;
  let processingPhotos = false;
  let receipt;

  function summary(city, day = '', time = '') {
    return [city, day && dayFormat.format(utcDate(day)), time].filter(Boolean).join(', ');
  }

  function updateSummary() {
    get('appointment-summary').textContent = venue
      ? summary(venue.ciudad, selectedDay, selectedTime)
      : strings.summary_empty;
    submit.disabled = busy || processingPhotos || !selectedTime;
  }

  function clearField(name) {
    const error = get(`error-${name}`);
    if (!error) return;
    error.hidden = true;
    error.textContent = '';
    document.querySelectorAll(`[aria-describedby~="error-${name}"]`).forEach((control) => {
      control.removeAttribute('aria-invalid');
    });
  }

  function showFieldError(name, message) {
    if (!/^[a-z_]+$/.test(name)) return false;
    const error = get(`error-${name}`);
    if (!error || error.parentElement.closest('[hidden]')) return false;
    error.textContent = message;
    error.hidden = false;
    document.querySelectorAll(`[aria-describedby~="error-${name}"]`).forEach((control) => {
      control.setAttribute('aria-invalid', 'true');
    });
    return true;
  }

  function focusFirstError() {
    const first = layout.querySelector('[aria-invalid=true]');
    if (!first) {
      submitStatus.focus();
    } else if (first === grid) {
      grid.querySelector('[tabindex="0"]')?.focus();
    } else if (first === times) {
      times.querySelector('button')?.focus();
    } else {
      first.focus();
    }
  }

  function renderTimes() {
    timePicker.hidden = !selectedDay || !selectedHours.length;
    get('local-time').textContent = venue ? translate('local_time', { city: venue.ciudad }) : '';
    times.replaceChildren(...selectedHours.map((hour) => {
      const button = makeButton(hour);
      button.setAttribute('aria-pressed', String(hour === selectedTime));
      button.addEventListener('click', () => {
        selectedTime = hour;
        form.hidden = false;
        clearField('hora');
        status.textContent = '';
        submitStatus.textContent = '';
        [...times.children].forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
        updateSummary();
      });
      return button;
    }));
  }

  function setActiveDay(button, focus = false) {
    const active = grid.querySelector('button[tabindex="0"]');
    if (active) active.tabIndex = -1;
    if (!button) return;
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
          button.setAttribute('aria-pressed', String(selectedDay === key));
          cell.append(button);
        }
        week.append(cell);
      }
      grid.append(week);
    } while (dateKey(day).startsWith(month));

    const preferredDay = focusDay || (selectedDay.startsWith(month) ? selectedDay : Object.keys(available).sort()[0]);
    const target = [...grid.querySelectorAll('button')].find((button) => button.dataset.date === preferredDay);
    setActiveDay(target ?? grid.querySelector('button'), Boolean(focusDay));
  }

  async function loadMonth(targetMonth, { scan = false, focusDay = '', conflict = false } = {}) {
    activeRequest?.abort();
    const controller = new AbortController();
    activeRequest = controller;
    const candidates = scan ? months.slice(months.indexOf(targetMonth)) : [targetMonth];
    const venueId = venue.id;
    let current = targetMonth;
    month = targetMonth;
    available = {};
    calendar.hidden = false;
    calendarRetry.hidden = true;
    calendarStatus.textContent = strings.availability_loading;
    grid.setAttribute('aria-busy', 'true');
    renderCalendar();
    try {
      for (const candidate of candidates) {
        current = candidate;
        const query = new URLSearchParams({ sede: venueId, mes: candidate });
        const response = await fetch(`api/disponibilidad.php?${query}`, { signal: controller.signal, cache: 'no-store' });
        if (!response.ok) throw new Error('Could not load times');
        const data = await response.json();
        if (controller.signal.aborted) return;
        if (data.mes !== candidate || !data.dias || typeof data.dias !== 'object') throw new Error('Invalid calendar response');
        available = data.dias;
        if (Object.keys(available).length) {
          month = candidate;
          break;
        }
      }
      if (selectedDay.startsWith(month)) {
        selectedHours = [...(available[selectedDay] ?? [])].sort();
        if (!selectedHours.includes(selectedTime)) selectedTime = '';
        if (!selectedHours.length) selectedDay = '';
        renderTimes();
        updateSummary();
      }
      grid.removeAttribute('aria-busy');
      calendarStatus.textContent = Object.keys(available).length ? '' : strings.no_availability;
      renderCalendar(focusDay);
      if (conflict && document.activeElement === status) {
        (times.querySelector('button') ?? grid.querySelector('button[aria-disabled="false"]') ?? grid.querySelector('button'))?.focus();
      }
    } catch {
      if (controller.signal.aborted) return;
      month = current;
      grid.removeAttribute('aria-busy');
      calendarStatus.textContent = strings.availability_error;
      calendarRetry.hidden = false;
      renderCalendar(focusDay);
      if (conflict && document.activeElement === status) calendarRetry.focus();
    }
  }

  function selectPlace(id, focus = false) {
    if (busy) return;
    if (receipt) {
      receipt = null;
      success.hidden = true;
      layout.hidden = false;
    }
    const chosen = venues.get(id) ?? null;
    if (focus) placeSelect.focus({ preventScroll: true });
    if (chosen === venue) return;
    activeRequest?.abort();
    venue = chosen;
    placeSelect.value = venue ? id : '';
    months = venue ? stayMonths(venue.estancias) : [];
    month = '';
    selectedDay = '';
    selectedTime = '';
    selectedHours = [];
    calendar.hidden = true;
    renderTimes();
    updateSummary();
    status.textContent = '';
    submitStatus.textContent = '';
    ['sede_id', 'fecha', 'hora'].forEach(clearField);
    if (months.length) loadMonth(months[0], { scan: true });
  }

  function setPlacesStatus(message, error = false) {
    agendaPlaces.textContent = message;
    placesRetry.hidden = !error;
  }

  function setPlaces(sedes, emptyMessage) {
    venues = new Map(sedes.map((sede) => [String(sede.id), sede]));
    const bookable = sedes.filter((sede) => sede.estancias.length);
    placeSelect.replaceChildren(new Option(strings.choose_place, ''));
    for (const sede of sedes) {
      const label = sede.nombre && sede.nombre !== sede.ciudad ? `${sede.ciudad}, ${sede.nombre}` : sede.ciudad;
      const option = new Option(sede.estancias.length ? label : `${label} (${strings.announce})`, String(sede.id));
      option.disabled = !sede.estancias.length;
      placeSelect.add(option);
    }
    layout.hidden = !bookable.length;
    setPlacesStatus(bookable.length ? '' : emptyMessage);
    if (!bookable.length) return;
    updateSummary();
    if (bookable.length === 1) selectPlace(String(bookable[0].id));
  }

  placesRetry.addEventListener('click', loadPlaces);
  placeSelect.addEventListener('change', () => selectPlace(placeSelect.value));
  previous.addEventListener('click', () => loadMonth(months[months.indexOf(month) - 1]));
  next.addEventListener('click', () => loadMonth(months[months.indexOf(month) + 1]));
  calendarRetry.addEventListener('click', () => loadMonth(month, { scan: !selectedDay && !selectedTime, focusDay: `${month}-01` }));

  grid.addEventListener('click', (event) => {
    const button = event.target.closest('.day');
    if (!button || busy) return;
    setActiveDay(button);
    if (button.getAttribute('aria-disabled') === 'true') return;
    const day = button.dataset.date;
    if (day !== selectedDay) selectedTime = '';
    selectedDay = day;
    selectedHours = [...available[day]].sort();
    clearField('fecha');
    clearField('hora');
    status.textContent = '';
    submitStatus.textContent = '';
    grid.querySelectorAll('[aria-pressed=true]').forEach((item) => item.setAttribute('aria-pressed', 'false'));
    button.setAttribute('aria-pressed', 'true');
    renderTimes();
    updateSummary();
  });

  grid.addEventListener('keydown', (event) => {
    const button = event.target.closest('.day');
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
    if (!button || !step) return;
    event.preventDefault();
    const day = dateKey(addDays(utcDate(button.dataset.date), step));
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
        clearField('fotos');
        renderPhotos(index);
      });
      item.append(image, remove);
      return item;
    }));
    if (focusIndex >= 0) {
      const nearest = previews.children[Math.min(focusIndex, photos.length - 1)];
      (nearest?.querySelector('button') ?? fileInput).focus();
    }
  }

  fileInput.addEventListener('change', async () => {
    const files = [...fileInput.files];
    fileInput.value = '';
    clearField('fotos');
    if (!files.length) return;
    if (files.length > 3 - photos.length) {
      showFieldError('fotos', strings.errors.demasiadas);
      return;
    }
    processingPhotos = true;
    fileInput.disabled = true;
    get('photos-status').textContent = strings.processing_photos;
    updateSummary();
    try {
      for (const file of files) {
        const jpeg = await photoAsJpeg(file);
        photos.push({ jpeg, url: URL.createObjectURL(jpeg) });
      }
    } catch (error) {
      showFieldError('fotos', error.message === 'peso' ? strings.errors.peso : strings.errors.formato);
    } finally {
      processingPhotos = false;
      fileInput.disabled = false;
      get('photos-status').textContent = '';
      renderPhotos();
      updateSummary();
    }
  });

  form.addEventListener('input', (event) => {
    clearField(event.target.name);
    submitStatus.textContent = '';
  });

  function setBusy(value) {
    busy = value;
    formFields.disabled = value;
    picker.inert = value;
    form.setAttribute('aria-busy', String(value));
    if (value) submit.dataset.label = submit.textContent;
    submit.textContent = value ? strings.sending : submit.dataset.label;
    updateSummary();
  }

  function showSuccess(data) {
    receipt = data;
    const reference = translate('folio', { folio: data.folio });
    get('booking-folio').textContent = reference;
    get('booking-confirmed-summary').textContent = summary(data.ciudad, data.fecha, data.hora);
    form.reset();
    form.hidden = true;
    photos.splice(0).forEach(({ url }) => URL.revokeObjectURL(url));
    renderPhotos();
    venue = null;
    placeSelect.value = '';
    layout.hidden = true;
    success.hidden = false;
    success.querySelector('h3').focus();
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy || processingPhotos || !selectedTime) return;
    ['nombre', 'telefono', 'instagram', 'idea', 'zona_cuerpo', 'tamano', 'mayor_edad'].forEach(clearField);
    const payload = new FormData(form);
    const name = payload.get('nombre').trim();
    const idea = payload.get('idea').trim();
    const phone = payload.get('telefono').trim();
    const digits = phone.replace(/\D/g, '');
    let invalid = false;
    if (!name) invalid = showFieldError('nombre', strings.errors.requerido) || invalid;
    if (!/^\+?[\d\s().-]+$/.test(phone) || digits.length < 7 || digits.length > 15) {
      invalid = showFieldError('telefono', phone ? strings.phone_error : strings.errors.requerido) || invalid;
    }
    if (!idea) invalid = showFieldError('idea', strings.errors.requerido) || invalid;
    if (!payload.has('mayor_edad')) invalid = showFieldError('mayor_edad', strings.adult_error) || invalid;
    if (invalid) {
      submitStatus.textContent = strings.check_fields;
      focusFirstError();
      return;
    }

    payload.set('nombre', name);
    payload.set('idea', idea);
    payload.set('telefono', (phone.startsWith('+') ? '+' : '') + digits);
    payload.set('sede_id', String(venue.id));
    payload.set('fecha', selectedDay);
    payload.set('hora', selectedTime);
    for (const field of ['instagram', 'zona_cuerpo']) payload.set(field, payload.get(field).trim());
    payload.set('tamano', payload.get('tamano') ?? '');
    photos.forEach(({ jpeg }, index) => payload.append('fotos[]', jpeg, `referencia-${index + 1}.jpg`));

    setBusy(true);
    submitStatus.textContent = strings.sending;
    let response;
    let data;
    try {
      response = await fetch('api/citas.php', { method: 'POST', body: payload });
      if (response.status === 201 || response.status === 422) data = await response.json();
    } catch {
      response = null;
    } finally {
      setBusy(false);
      submitStatus.textContent = '';
    }

    if (response?.status === 201 && data?.folio) {
      showSuccess(data);
    } else if (response?.status === 409) {
      selectedTime = '';
      selectedHours = [];
      renderTimes();
      updateSummary();
      status.textContent = strings.occupied;
      status.focus();
      loadMonth(selectedDay.slice(0, 7), { conflict: true });
    } else if (response?.status === 422 && data?.campos && Object.keys(data.campos).length) {
      Object.entries(data.campos).forEach(([field, code]) => {
        const name = field === 'fotos[]' ? 'fotos' : field;
        const message = name === 'telefono' && code === 'invalido' ? strings.phone_error : strings.errors[code];
        showFieldError(name, message ?? strings.errors.invalido);
      });
      submitStatus.textContent = strings.check_fields;
      focusFirstError();
    } else {
      submitStatus.textContent = response?.status === 429 ? strings.rate_limit : strings.send_error;
      submitStatus.focus();
    }
  });

  get('download-appointment').addEventListener('click', () => {
    if (receipt) downloadCalendar(receipt, strings.event_title, translate('folio', { folio: receipt.folio }));
  });

  return { selectPlace, setPlaces, setPlacesStatus };
}
