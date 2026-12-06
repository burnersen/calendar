// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Sheets: a bottom sheet on phones (drag the handle down to close), a
// centred panel on larger screens. Built on <dialog>, so focus handling,
// Escape and the backdrop come from the browser.

import { h, icon, isPhone, reducedMotion } from '../core/dom.js';
import { t } from '../core/i18n.js';

/**
 * openSheet({ title, body, actions, size: 'normal'|'wide'|'full', onClose, className })
 * actions: [{ label, kind: 'primary'|'danger'|'ghost', run: async () => close? }]
 * Returns { el, body, close, busy(bool), setTitle(text) }.
 */
export function openSheet({ title = '', body = null, actions = [], size = 'normal', onClose = null, className = '', dismissable = true } = {}) {
  const titleEl = h('h2.sheet-title', { id: 'sheet-t-' + Math.random().toString(36).slice(2) }, title);
  const content = h('div.sheet-body', body);
  const foot = h('div.sheet-actions');
  const dlg = h('dialog.sheet', { class: ['sheet--' + size, className], 'aria-labelledby': titleEl.id },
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
    foot.replaceChildren();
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
  // Focus the first field, not the close button.
  const first = content.querySelector('input:not([type=hidden]):not([disabled]), select, textarea');
  if (first && !isPhone()) first.focus({ preventScroll: true });
  return api;
}

function enableDragToClose(dlg, close) {
  const handle = dlg.querySelector('.sheet-handle');
  const head = dlg.querySelector('.sheet-head');
  let startY = 0;
  let dy = 0;
  let dragging = false;
  const down = (e) => {
    if (!isPhone() || e.target.closest('button')) return;
    dragging = true;
    startY = e.clientY;
    dy = 0;
    dlg.classList.add('is-dragging');
    e.currentTarget.setPointerCapture(e.pointerId);
  };
  const move = (e) => {
    if (!dragging) return;
    dy = Math.max(0, e.clientY - startY);
    dlg.style.setProperty('transform', `translateY(${dy}px)`);
  };
  const up = () => {
    if (!dragging) return;
    dragging = false;
    dlg.classList.remove('is-dragging');
    dlg.style.removeProperty('transform');
    if (dy > 90) close();
  };
  for (const el of [handle, head]) {
    el.addEventListener('pointerdown', down);
    el.addEventListener('pointermove', move);
    el.addEventListener('pointerup', up);
    el.addEventListener('pointercancel', up);
  }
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
