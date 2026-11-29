// Намоиши рӯйхат ҳангоми скролл. Мазмун бе JavaScript ё Observer ҳам намоён мемонад.
const revealItems = document.querySelectorAll('.rv');
if ('IntersectionObserver' in window) {
  let io;
  try {
    io = new window.IntersectionObserver(es => es.forEach(x => {
      if (x.isIntersecting) {
        x.target.classList.add('in');
        io.unobserve(x.target);
      }
    }), {threshold:.12});
    revealItems.forEach(el => {
      el.classList.add('rv-ready');
      io.observe(el);
    });
  } catch (error) {
    revealItems.forEach(el => el.classList.remove('rv-ready'));
  }
}
// Ҳисобкунаки рақамҳо
document.querySelectorAll('[data-count]').forEach(el => {
  const to = +el.dataset.count, t0 = performance.now();
  (function tick(t){ const p = Math.min((t - t0) / 1400, 1); el.textContent = Math.round(to * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(tick); })(t0);
});
// Менюи мобилӣ
(function () {
  const toggle = document.querySelector('.nav-toggle');
  const menu = document.getElementById('siteMenu');
  if (!toggle || !menu) return;
  const setOpen = open => {
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    menu.classList.toggle('is-open', open);
  };
  toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') { setOpen(false); toggle.focus(); }
  });
})();
// Интихоби рӯз дар саҳифаи майдонча. Бе JavaScript ҳамаи рӯзҳо намоён мемонанд.
(function () {
  const tabs = document.querySelector('.day-tabs');
  const grid = document.querySelector('.field-week-grid');
  if (!tabs || !grid) return;
  const buttons = Array.prototype.slice.call(tabs.querySelectorAll('.day-tab'));
  const panels = Array.prototype.slice.call(grid.querySelectorAll('.field-day'));
  const empty = document.getElementById('dayEmpty');
  tabs.hidden = false;
  grid.classList.add('is-tabbed');
  const select = (i, focus) => {
    buttons.forEach((b, k) => {
      const on = k === i;
      b.setAttribute('aria-selected', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
      panels[k].hidden = !on;
      if (on && focus) b.focus();
    });
    if (empty) empty.hidden = panels[i].getAttribute('data-free') !== '0';
  };
  buttons.forEach((b, k) => {
    b.addEventListener('click', () => select(k, false));
    b.addEventListener('keydown', e => {
      let n = null;
      if (e.key === 'ArrowRight') n = (k + 1) % buttons.length;
      else if (e.key === 'ArrowLeft') n = (k - 1 + buttons.length) % buttons.length;
      else if (e.key === 'Home') n = 0;
      else if (e.key === 'End') n = buttons.length - 1;
      if (n !== null) { e.preventDefault(); select(n, true); }
    });
  });
  const start = parseInt(tabs.getAttribute('data-active'), 10) || 0;
  select(start, false);
  const act = buttons[start];
  if (act && act.scrollIntoView && tabs.scrollWidth > tabs.clientWidth) {
    tabs.scrollLeft = act.offsetLeft - 16;
  }
})();
// Тирезаи банд кардан
const modal = document.getElementById('bookModal');
if (modal) {
  let modalTrigger = null;
  const bar = document.getElementById('slotBar');
  const focusableSelector = 'a[href],button:not([disabled]),input:not([type="hidden"]):not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
  const modalFocusables = () => Array.prototype.slice.call(modal.querySelectorAll(focusableSelector));
  const closeModal = () => {
    if (!modal.classList.contains('open')) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
    if (!bar || bar.hidden) document.querySelectorAll('.cell.is-selected').forEach(x => x.classList.remove('is-selected'));
    if (modalTrigger) modalTrigger.focus();
  };

  const phone = window.matchMedia('(max-width: 760px)');
  let picked = null;

  const clearSelection = () => {
    document.querySelectorAll('.cell.is-selected').forEach(x => x.classList.remove('is-selected'));
    picked = null;
    if (bar) bar.hidden = true;
    document.body.classList.remove('has-slot-bar');
    document.dispatchEvent(new CustomEvent('slotbar:change'));
  };

  const openModalFor = b => {
    modalTrigger = b;
    const dateInput = modal.querySelector('[name=date]');
    const hourInput = modal.querySelector('[name=hour]');
    if (dateInput) dateInput.value = b.dataset.date;
    if (hourInput) hourInput.value = b.dataset.hour;
    modal.querySelector('#mWhen').textContent = b.dataset.label;
    modal.querySelector('#mPrice').textContent = b.dataset.price;
    modal.setAttribute('aria-hidden', 'false');
    modal.classList.add('open');
    const focusables = modalFocusables();
    if (focusables.length) focusables[0].focus();
  };

  document.querySelectorAll('.cell.free').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('.cell.is-selected').forEach(x => x.classList.remove('is-selected'));
    b.classList.add('is-selected');
    picked = b;
    // На телефоне сначала выбираем время: закреплённая панель показывает время и цену.
    if (bar && phone.matches) {
      document.getElementById('sbWhen').textContent = b.dataset.label;
      document.getElementById('sbPrice').textContent = b.dataset.price;
      bar.hidden = false;
      document.body.classList.add('has-slot-bar');
      document.dispatchEvent(new CustomEvent('slotbar:change'));
      return;
    }
    openModalFor(b);
  }));

  if (bar) {
    document.getElementById('sbBook').addEventListener('click', () => { if (picked) openModalFor(picked); });
    document.getElementById('sbClose').addEventListener('click', () => {
      const prev = picked;
      clearSelection();
      if (prev) prev.focus();
    });
    phone.addEventListener && phone.addEventListener('change', () => { if (!phone.matches) clearSelection(); });
  }

  modal.addEventListener('click', e => {
    if (e.target === modal || (e.target.closest && e.target.closest('[data-close]'))) closeModal();
  });

  document.addEventListener('keydown', e => {
    if (!modal.classList.contains('open')) return;
    if (e.key === 'Escape') {
      closeModal();
      return;
    }
    if (e.key !== 'Tab') return;
    const focusables = modalFocusables();
    if (!focusables.length) {
      e.preventDefault();
      return;
    }
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });
}

// «Имрӯз» и подсказка про вечерние часы в длинном списке (телефон)
(function () {
  const tabs = document.querySelector('.day-tabs');
  const today = document.getElementById('todayBtn');
  if (tabs && today) {
    const home = parseInt(tabs.getAttribute('data-active'), 10) || 0;
    const tabEls = tabs.querySelectorAll('.day-tab');
    const sync = () => { today.hidden = !tabEls[home] || tabEls[home].getAttribute('aria-selected') === 'true'; };
    today.addEventListener('click', () => { tabEls[home].click(); tabEls[home].scrollIntoView({ block: 'nearest', inline: 'center' }); });
    tabs.addEventListener('click', sync);
    tabs.addEventListener('keydown', () => setTimeout(sync, 50));
    sync();
  }

  const jump = document.getElementById('eveJump');
  const grid = document.querySelector('.field-week-grid');
  if (!jump || !grid) return;
  const phone = window.matchMedia('(max-width: 760px)');
  let raf = 0;
  const firstEvening = () => {
    const panel = grid.querySelector('.field-day:not([hidden])');
    return panel ? panel.querySelector('.cell.free.eve') : null;
  };
  const update = () => {
    raf = 0;
    const t = firstEvening();
    if (!phone.matches || !t) { jump.hidden = true; return; }
    const r = t.getBoundingClientRect();
    const g = grid.getBoundingClientRect();
    // подсказка нужна, пока список на экране, а вечерние часы ещё ниже видимой области
    jump.hidden = !(r.top > window.innerHeight - 80 && g.top < window.innerHeight * 0.6);
  };
  const schedule = () => { if (!raf) raf = requestAnimationFrame(update); };
  window.addEventListener('scroll', schedule, { passive: true });
  window.addEventListener('resize', schedule);
  document.addEventListener('slotbar:change', () => { jump.classList.toggle('is-raised', document.body.classList.contains('has-slot-bar')); schedule(); });
  if (document.querySelector('.day-tabs')) document.querySelector('.day-tabs').addEventListener('click', () => setTimeout(schedule, 0));
  jump.addEventListener('click', () => {
    const t = firstEvening();
    if (!t) return;
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    t.scrollIntoView({ block: 'center', behavior: reduce ? 'auto' : 'smooth' });
  });
  schedule();
})();

// Переключатель светлой / тёмной темы
(function () {
  const btn = document.getElementById('themeToggle');
  if (!btn) return;
  const root = document.documentElement;
  const sync = () => btn.setAttribute('aria-pressed', root.getAttribute('data-theme') === 'dark' ? 'true' : 'false');
  sync();
  btn.addEventListener('click', () => {
    const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('theme', next); } catch (e) {}
    sync();
  });
})();
