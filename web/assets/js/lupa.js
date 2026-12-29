export function initLupa(sheet) {
  if (!sheet) return;

  const image = sheet.querySelector('img');
  const lens = sheet.querySelector('.lens');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const zoom = 2.1;
  // Escritorio: la copa con el pez. Celular: el rostro en forma de corazón.
  const resting = () => (sheet.offsetWidth > sheet.offsetHeight ? [0.425, 0.52] : [0.24, 0.13]);
  let target = { x: 0, y: 0 };
  let position = { x: 0, y: 0 };
  let size = { width: 0, height: 0, radius: 0 };
  let frame = 0;
  let drag = null;

  function limit(point) {
    const marginX = Math.min(size.radius, size.width / 2);
    const marginY = Math.min(size.radius, size.height / 2);
    return {
      x: Math.max(marginX, Math.min(point.x, size.width - marginX)),
      y: Math.max(marginY, Math.min(point.y, size.height - marginY)),
    };
  }

  function paint() {
    lens.style.setProperty('--lens-x', `${position.x}px`);
    lens.style.setProperty('--lens-y', `${position.y}px`);
    lens.style.setProperty('--lens-background-x', `${size.radius - position.x * zoom}px`);
    lens.style.setProperty('--lens-background-y', `${size.radius - position.y * zoom}px`);
  }

  function animate() {
    frame = 0;
    const dx = target.x - position.x;
    const dy = target.y - position.y;
    if (Math.hypot(dx, dy) < 0.5) {
      position = target;
    } else {
      position = { x: position.x + dx * 0.27, y: position.y + dy * 0.27 };
      frame = requestAnimationFrame(animate);
    }
    paint();
  }

  function move(point, immediate = false) {
    target = limit(point);
    if (immediate || reducedMotion.matches) {
      cancelAnimationFrame(frame);
      frame = 0;
      position = target;
      paint();
    } else if (!frame && (target.x !== position.x || target.y !== position.y)) {
      frame = requestAnimationFrame(animate);
    }
  }

  function measure() {
    const { width, height } = sheet.getBoundingClientRect();
    if (!width || !height) return;
    lens.hidden = false;
    const proportion = size.width ? [position.x / size.width, position.y / size.height] : resting();
    size = { width, height, radius: lens.offsetWidth / 2 };
    lens.style.setProperty('--lens-image', `url(${JSON.stringify(image.currentSrc || image.src)})`);
    lens.style.setProperty('--lens-background-width', `${width * zoom}px`);
    lens.style.setProperty('--lens-background-height', `${height * zoom}px`);
    move({ x: width * proportion[0], y: height * proportion[1] }, true);
  }

  function pointerPosition(event) {
    const bounds = sheet.getBoundingClientRect();
    return { x: event.clientX - bounds.left, y: event.clientY - bounds.top };
  }

  sheet.addEventListener('pointermove', (event) => {
    const point = pointerPosition(event);
    if (drag?.id === event.pointerId) {
      move({ x: point.x - drag.x, y: point.y - drag.y }, true);
    } else if (event.pointerType !== 'touch' && !drag) {
      move(point);
    }
  });
  lens.addEventListener('pointerdown', (event) => {
    if (event.pointerType !== 'touch' && event.pointerType !== 'pen') return;
    if (drag) return;
    const point = pointerPosition(event);
    drag = { id: event.pointerId, x: point.x - position.x, y: point.y - position.y };
    move(position, true);
    lens.setPointerCapture(event.pointerId);
  });
  lens.addEventListener('lostpointercapture', (event) => {
    if (drag?.id === event.pointerId) drag = null;
  });
  lens.addEventListener('keydown', (event) => {
    const delta = {
      ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1],
    }[event.key];
    if (!delta) return;
    event.preventDefault();
    const step = event.shiftKey ? 35 : 14;
    move({ x: target.x + delta[0] * step, y: target.y + delta[1] * step });
  });
  new ResizeObserver(measure).observe(sheet);
  image.addEventListener('load', measure);
  measure();
}
