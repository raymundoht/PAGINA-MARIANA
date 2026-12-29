// Apartados de trabajos, diseños que se entintan y visor de fotos.
const calm = matchMedia('(prefers-reduced-motion: reduce)');
// Anima el paso entre dos estados. Sin soporte del navegador, el cambio es inmediato.
function morph(update) {
  if (!document.startViewTransition || calm.matches || document.hidden) {
    update();
    return Promise.resolve();
  }
  const transition = document.startViewTransition(update);
  transition.ready.catch(() => {}); // Otra transición la reemplazó.
  return transition.finished.catch(() => {});
}

export function initTrabajos({ wantDesign, wantSimilar }) {
  const limited = (list, button, items = () => [...list.children]) => {
    const limit = Number(list.dataset.visible);
    let open = false;
    const update = () => {
      items().forEach((item, index) => { item.hidden = !open && index >= limit; });
      button.hidden = open || items().length <= limit;
    };
    button.addEventListener('click', () => {
      const next = items()[limit];
      open = true;
      update();
      next?.querySelector('a').focus({ preventScroll: true });
    });
    return update;
  };

  const work = document.querySelector('#work-grid');
  const filters = document.querySelector('.filters');
  const note = document.querySelector('#work-note');
  const moreWork = document.querySelector('#more-work');
  const showWork = limited(work, moreWork);
  let filterTurn = 0;
  filters.hidden = false;
  filters.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;
    const category = button.dataset.filter;
    const items = [...work.children];
    items.forEach((item, index) => { item.style.viewTransitionName = `trabajo-${index}`; });
    document.documentElement.classList.add('is-filtering');
    const turn = ++filterTurn;
    morph(() => {
      filters.querySelectorAll('button').forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
      note.textContent = note.dataset[category] || '';
      if (category) {
        items.forEach((item) => { item.hidden = item.dataset.category !== category; });
        moreWork.hidden = true;
      } else {
        showWork();
      }
    }).then(() => {
      if (turn !== filterTurn) return;
      items.forEach((item) => { item.style.viewTransitionName = ''; });
      document.documentElement.classList.remove('is-filtering');
    });
  });
  showWork();

  const designs = document.querySelector('#designs');
  limited(designs, document.querySelector('#more-designs'))();
  // Sin ratón no hay hover: al llegar a la mitad de la pantalla, el dibujo se entinta y la foto toma color.
  if (matchMedia('(hover: none)').matches) {
    const inker = new IntersectionObserver((entries) => entries.forEach((entry) => {
      if (!entry.isIntersecting) return;
      entry.target.classList.add('is-inked');
      inker.unobserve(entry.target);
    }), { rootMargin: '-35% 0px -35% 0px' });
    document.querySelectorAll('.design-art, .work-grid a').forEach((art) => inker.observe(art));
  }

  const dialog = document.querySelector('#work-dialog');
  const copy = JSON.parse(document.querySelector('#piece-copy').textContent);
  const image = dialog.querySelector('.piece-image img');
  const title = dialog.querySelector('#piece-title');
  const wantOption = dialog.querySelector('[data-option=want]');
  const similarOption = dialog.querySelector('[data-option=similar]');
  let pieces = [];
  let selected = 0;
  const show = (index) => {
    selected = (index + pieces.length) % pieces.length;
    const piece = pieces[selected];
    const isDesign = Boolean(piece.dataset.design);
    image.src = piece.href;
    image.alt = piece.querySelector('img').alt;
    dialog.classList.toggle('piece--design', isDesign);
    title.textContent = isDesign ? copy.design : copy.work;
    dialog.querySelector('#piece-note').textContent = isDesign ? copy.designNote : copy.workNote;
    wantOption.hidden = !isDesign;
    similarOption.classList.toggle('option--main', !isDesign);
  };
  document.querySelectorAll('[data-gallery]').forEach((gallery) => gallery.addEventListener('click', (event) => {
    const piece = event.target.closest('a');
    if (!piece || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    pieces = [...gallery.querySelectorAll('li:not([hidden]) a')];
    const thumbnail = piece.querySelector('.ink, img');
    thumbnail.style.viewTransitionName = 'pieza';
    morph(() => {
      thumbnail.style.viewTransitionName = '';
      image.style.viewTransitionName = 'pieza';
      show(pieces.indexOf(piece));
      dialog.showModal();
      title.focus({ preventScroll: true });
    }).then(() => { image.style.viewTransitionName = ''; });
  }));
  // Al cerrar, la foto vuelve a su lugar en la galería, si está a la vista.
  const close = () => {
    const piece = pieces[selected];
    const box = piece.getBoundingClientRect();
    const thumbnail = piece.querySelector('.ink, img');
    const visible = box.bottom > 0 && box.top < innerHeight;
    if (visible) image.style.viewTransitionName = 'pieza';
    morph(() => {
      image.style.viewTransitionName = '';
      if (visible) thumbnail.style.viewTransitionName = 'pieza';
      dialog.close();
      piece.focus({ preventScroll: true });
    }).then(() => { thumbnail.style.viewTransitionName = ''; });
  };
  dialog.addEventListener('cancel', (event) => { event.preventDefault(); close(); });
  dialog.querySelector('form').addEventListener('submit', (event) => { event.preventDefault(); close(); });
  dialog.querySelectorAll('[data-step]').forEach((button) => button.addEventListener('click', () => morph(() => show(selected + Number(button.dataset.step)))));
  dialog.addEventListener('keydown', (event) => {
    const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
    if (step) { event.preventDefault(); morph(() => show(selected + step)); }
  });
  dialog.addEventListener('click', (event) => { if (event.target === dialog) close(); });
  const choose = (action) => {
    dialog.close();
    action();
  };
  wantOption.addEventListener('click', () => { const { design } = pieces[selected].dataset; choose(() => wantDesign(design)); });
  similarOption.addEventListener('click', () => { const { href } = pieces[selected]; choose(() => wantSimilar(href)); });
}
