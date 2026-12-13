// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Sheets: a bottom sheet on phones (drag the handle down to close), a
// centred panel on larger screens. Built on <dialog>, so focus handling,
// Escape and the backdrop come from the browser.

import { h, icon, isPhone, reducedMotion, fill } from '../core/dom.js';
import { t } from '../core/i18n.js';
import { haptic } from '../core/haptics.js';

/**
 * openSheet({ title, body, actions, size: 'normal'|'wide'|'full', onClose, className })
 * actions: [{ label, kind: 'primary'|'danger'|'ghost', run: async () => close? }]
 * Returns { el, body, close, busy(bool), setTitle(text) }.
 */
export function openSheet({ title = '', body = null, actions = [], size = 'normal', onClose = null, className = '', dismissable = true } = {}) {
  const titleEl = h('h2.sheet-title', { id: 'sheet-t-' + Math.random().toString(36).slice(2) }, title);
  const content = h('div.sheet-body', body);
  const foot = h('div.sheet-actions');
  const dlg = h('dialog.sheet', { class: ['sheet--' + size, className], 'aria-labelledby': titleEl.id, tabindex: '-1' },
    h('div.sheet-handle', { 'aria-hidden': 'true' }, h('span')),
    h('header.sheet-head', titleEl,
      dismissable ? h('button.icon-btn.sheet-close', { type: 'button', 'aria-label': t('common.close'), onclick: () => close() }, icon('x')) : null),
    content,
    foot);

  let closed = false;
  const close = (result) => {
    if (closed) return;
    closed = true;
    const done = () => { dlg.close(); dlg.remove(); onClose?.(result); };
    if (reducedMotion()) { done(); return; }
    dlg.classList.add('sheet--closing');
    setTimeout(done, 200);
  };

  const api = {
    el: dlg,
    body: content,
    close,
    busy(on) { dlg.classList.toggle('is-busy', on); for (const b of foot.querySelectorAll('button')) b.disabled = on; },
    setTitle(text) { titleEl.textContent = text; },
    setActions(list) { renderActions(list); },
  };

  function renderActions(list) {
    fill(foot);
    foot.hidden = list.length === 0;
    for (const a of list) {
      const btn = h('button.btn', { type: 'button', class: a.kind ? 'btn--' + a.kind : '' }, a.icon ? icon(a.icon) : null, a.label);
      btn.addEventListener('click', async () => {
        if (!a.run) { close(); return; }
        api.busy(true);
        try {
          const r = await a.run(api);
          if (r !== false) close(r);
        } finally {
          if (!closed) api.busy(false);
        }
      });
      foot.append(btn);
    }
  }
  renderActions(actions);

  dlg.addEventListener('cancel', (e) => { e.preventDefault(); if (dismissable) close(); });
  dlg.addEventListener('click', (e) => { if (e.target === dlg && dismissable) close(); });
  enableDragToClose(dlg, () => dismissable && close());
  document.body.append(dlg);
  dlg.showModal();
  // Focus the first field (on phones the sheet itself, so no keyboard pops
  // up and no focus ring sits on the close button).
  const first = content.querySelector('input:not([type=hidden]):not([disabled]), select, textarea');
  if (first && !isPhone()) first.focus({ preventScroll: true });
  else dlg.focus({ preventScroll: true });
  return api;
}

/**
 * Phones: pull the sheet down to close it, at the handle, the title, or
 * anywhere in the content while that is scrolled to the top.
 */
function enableDragToClose(dlg, close) {
  const handle = dlg.querySelector('.sheet-handle');
  const head = dlg.querySelector('.sheet-head');
  const body = dlg.querySelector('.sheet-body');
  let startY = 0;
  let lastY = 0;
  let lastT = 0;
  let speed = 0;
  let dy = 0;
  let dragging = false;
  const begin = (y) => {
    dragging = true;
    startY = y;
    lastY = y;
    lastT = performance.now();
    speed = 0;
    dy = 0;
    dlg.classList.add('is-dragging');
  };
  const follow = (y) => {
    const now = performance.now();
    speed = (y - lastY) / Math.max(1, now - lastT);
    lastY = y;
    lastT = now;
    dy = Math.max(0, y - startY);
    dlg.style.setProperty('transform', `translateY(${dy}px)`);
  };
  const end = () => {
    if (!dragging) return;
    dragging = false;
    dlg.classList.remove('is-dragging');
    if (dy > 110 || (dy > 30 && speed > 0.6)) {
      haptic('light');
      close(); // the closing animation starts where the finger left it
      return;
    }
    dlg.style.removeProperty('transform');
  };
  const down = (e) => {
    if (!isPhone() || e.target.closest('button, input, select, textarea, a')) return;
    begin(e.clientY);
    e.currentTarget.setPointerCapture(e.pointerId);
  };
  const move = (e) => { if (dragging) follow(e.clientY); };
  for (const el of [handle, head]) {
    el.addEventListener('pointerdown', down);
    el.addEventListener('pointermove', move);
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
  }
  // In the content: only when it is at the top and the finger moves down.
  let y0 = null;
  body.addEventListener('touchstart', (e) => {
    y0 = isPhone() && e.touches.length === 1 && body.scrollTop <= 0 ? e.touches[0].clientY : null;
  }, { passive: true });
  body.addEventListener('touchmove', (e) => {
    if (y0 === null) return;
    const y = e.touches[0].clientY;
    if (!dragging) {
      if (y - y0 < 8 || body.scrollTop > 0 || e.target.closest('.tabs, input[type=range]')) { if (y < y0) y0 = null; return; }
      begin(y);
    }
    e.preventDefault();
    follow(y);
  }, { passive: false });
  body.addEventListener('touchend', () => { y0 = null; end(); });
  body.addEventListener('touchcancel', () => { y0 = null; end(); });
}

/** Yes / no question. Resolves true or false. */
export function confirmSheet(text, { title = t('common.confirm'), ok = t('common.ok'), danger = false } = {}) {
  return new Promise((resolve) => {
    let answer = false;
    openSheet({
      title,
      size: 'small',
      body: h('p.sheet-text', text),
      actions: [
        { label: t('common.cancel'), kind: 'ghost' },
        { label: ok, kind: danger ? 'danger' : 'primary', run: () => { answer = true; } },
      ],
      onClose: () => resolve(answer),
    });
  });
}

/** A list of choices (for example "only this / this and following / all"). Resolves the value or null. */
export function chooseSheet(title, options, { text = '' } = {}) {
  return new Promise((resolve) => {
    let answer = null;
    const list = h('div.choice-list');
    const s = openSheet({ title, size: 'small', body: [text ? h('p.sheet-text', text) : null, list], onClose: () => resolve(answer) });
    for (const o of options) {
      list.append(h('button.choice', { type: 'button', class: o.danger ? 'choice--danger' : '', onclick: () => { answer = o.value; s.close(); } },
        o.icon ? icon(o.icon) : null,
        h('span.choice-text', h('strong', o.label), o.hint ? h('small', o.hint) : null)));
    }
  });
}

/** Asks for the password again before something sensitive. Resolves the password or null. */
export function passwordSheet(title, text) {
  return new Promise((resolve) => {
    let answer = null;
    const input = h('input.input', { type: 'password', autocomplete: 'current-password', required: true });
    openSheet({
      title,
      size: 'small',
      body: [text ? h('p.sheet-text', text) : null, h('label.field', h('span.field-label', t('login.password')), input)],
      actions: [
        { label: t('common.cancel'), kind: 'ghost' },
        { label: t('common.continue'), kind: 'primary', run: () => { if (!input.value) { input.focus(); return false; } answer = input.value; return true; } },
      ],
      onClose: () => resolve(answer),
    });
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.target.closest('dialog').querySelector('.btn--primary')?.click(); });
  });
}
