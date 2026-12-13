// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Short messages at the bottom of the screen, optionally with one action (Undo).

import { h, icon } from '../core/dom.js';

let region = null;

function host() {
  if (!region) {
    region = h('div.toasts', { role: 'status', 'aria-live': 'polite' });
    document.body.append(region);
  }
  return region;
}

export function toast(text, { kind = 'info', action = null, timeout = 4500 } = {}) {
  // The same message again replaces the old one instead of piling up.
  for (const old of host().querySelectorAll('.toast')) {
    if (!action && old.dataset.text === text) old.remove();
  }
  const el = h('div.toast', { class: 'toast--' + kind },
    kind === 'error' ? icon('alert') : kind === 'ok' ? icon('check') : null,
    h('span.toast-text', text));
  el.dataset.text = text;
  let timer = 0;
  const close = () => {
    clearTimeout(timer);
    el.classList.add('toast--out');
    setTimeout(() => el.remove(), 250);
  };
  if (action) {
    el.append(h('button.toast-action', { type: 'button', onclick: () => { close(); action.run(); } }, action.label));
  }
  el.append(h('button.toast-close', { type: 'button', 'aria-label': '×', onclick: close }, icon('x')));
  host().append(el);
  if (timeout) timer = setTimeout(close, timeout);
  return close;
}

export const toastError = (text) => toast(text, { kind: 'error', timeout: 7000 });
