// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Small builders for form controls, so every sheet looks and behaves the same.

import { h, icon } from '../core/dom.js';

let seq = 0;
const nextId = () => 'f' + (++seq);

export function field(label, control, hint = '') {
  if (!control.id) control.id = nextId();
  return h('div.field',
    h('label.field-label', { for: control.id }, label),
    control,
    hint ? h('span.field-hint', hint) : null);
}

export function input(attrs = {}) {
  return h('input.input', { type: 'text', ...attrs });
}

export function textarea(attrs = {}) {
  return h('textarea.input.input--area', { rows: 3, ...attrs });
}

/** options: [{value, label}] or [[value, label]] */
export function select(options, value, attrs = {}) {
  const el = h('select.input', attrs);
  for (const o of options) {
    const [v, l, extra] = Array.isArray(o) ? o : [o.value, o.label, o];
    el.append(h('option', { value: String(v), selected: String(v) === String(value), disabled: !!extra?.disabled }, l));
  }
  return el;
}

/** A switch (checkbox styled as toggle) with its label. */
export function toggle(label, checked, onChange, hint = '') {
  const box = h('input.switch-input', { type: 'checkbox', role: 'switch', checked: !!checked });
  if (onChange) box.addEventListener('change', () => onChange(box.checked));
  const el = h('label.switch',
    h('span.switch-text', h('span', label), hint ? h('small', hint) : null),
    box,
    h('span.switch-track', { 'aria-hidden': 'true' }, h('span.switch-thumb')));
  el.input = box;
  return el;
}

/** Segmented control. Returns an element with .value and a "change" event. */
export function segmented(options, value, onChange, label = '') {
  const el = h('div.segmented', { role: 'radiogroup', 'aria-label': label });
  el.value = value;
  const render = () => {
    for (const b of el.children) {
      const on = b.dataset.value === String(el.value);
      b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
    }
  };
  for (const [v, l, ic] of options) {
    el.append(h('button.segment', {
      type: 'button', role: 'radio', dataset: { value: String(v) },
      onclick: () => { el.value = v; render(); onChange?.(v); el.dispatchEvent(new Event('change')); },
    }, ic ? icon(ic) : null, l));
  }
  el.addEventListener('keydown', (e) => {
    if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
    const btns = [...el.children];
    const i = btns.findIndex((b) => b.dataset.value === String(el.value));
    const n = btns[(i + (e.key === 'ArrowRight' ? 1 : btns.length - 1)) % btns.length];
    n.click();
    n.focus();
  });
  render();
  el.set = (v) => { el.value = v; render(); };
  return el;
}

export function section(title, ...children) {
  return h('section.form-group', title ? h('h3.form-group-title', title) : null, ...children);
}

/** A row in a settings list: label left, control right. */
export function row(label, control, hint = '') {
  return h('div.setting-row', h('div.setting-label', h('span', label), hint ? h('small', hint) : null), h('div.setting-control', control));
}

export function button(label, run, { kind = '', iconName = '', small = false } = {}) {
  return h('button.btn', { type: 'button', class: [kind ? 'btn--' + kind : '', small ? 'btn--small' : ''], onclick: run }, iconName ? icon(iconName) : null, label);
}

/** Runs an async action with the button disabled meanwhile. */
export async function busy(btn, fn) {
  // btn may be null: event.currentTarget is gone after an await (a confirm sheet).
  btn?.setAttribute('disabled', '');
  btn?.classList.add('is-busy');
  try { return await fn(); } finally { btn?.removeAttribute('disabled'); btn?.classList.remove('is-busy'); }
}
