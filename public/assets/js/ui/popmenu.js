// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// A small menu that grows out of the button that opened it, on frosted
// glass, like the menus of the phone's own apps. Closes on a tap outside,
// Escape, or after a choice.

import { h, icon, reducedMotion } from '../core/dom.js';
import { haptic } from '../core/haptics.js';

let open = null;

/**
 * openMenu(anchor, items, { label })
 * items: { label, icon, checked, run } or 'sep' for a line.
 */
export function openMenu(anchor, items, { label = '' } = {}) {
  if (open) { open(); return; }
  const r = anchor.getBoundingClientRect();
  const menu = h('div.popmenu', { role: 'menu', 'aria-label': label });
  const scrim = h('div.popmenu-scrim');
  const close = () => {
    if (!menu.isConnected) return;
    open = null;
    document.removeEventListener('keydown', onKey);
    const done = () => { menu.remove(); scrim.remove(); anchor.focus({ preventScroll: true }); };
    if (reducedMotion()) { done(); return; }
    menu.animate([{ opacity: 1, transform: 'scale(1)' }, { opacity: 0, transform: 'scale(.9)' }], { duration: 140, easing: 'ease-in' })
      .finished.catch(() => null).then(done);
  };
  const onKey = (e) => { if (e.key === 'Escape') { e.preventDefault(); close(); } };
  for (const it of items) {
    if (it === 'sep') { menu.append(h('div.popmenu-sep', { role: 'separator' })); continue; }
    if (!it) continue;
    menu.append(h('button.popmenu-item', {
      type: 'button',
      role: it.checked === undefined ? 'menuitem' : 'menuitemradio',
      'aria-checked': it.checked === undefined ? null : String(!!it.checked),
      onclick: () => { haptic('light'); close(); it.run(); },
    },
    h('span.popmenu-check', it.checked ? icon('check') : null),
    it.icon ? icon(it.icon) : h('span.icon'),
    h('span.popmenu-label', it.label)));
  }
  scrim.addEventListener('pointerdown', (e) => { e.preventDefault(); close(); });
  document.addEventListener('keydown', onKey);
  document.body.append(scrim, menu);
  // Place it under the button, inside the screen.
  const w = menu.offsetWidth;
  const left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8));
  menu.style.setProperty('left', left + 'px');
  menu.style.setProperty('top', (r.bottom + 6) + 'px');
  menu.style.setProperty('transform-origin', (r.left + r.width / 2 - left) + 'px 0');
  if (!reducedMotion()) {
    menu.animate([{ opacity: 0, transform: 'scale(.6)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 260, easing: 'cubic-bezier(.2, 1.1, .3, 1)' });
  }
  haptic('light');
  menu.querySelector('[aria-checked=true]')?.focus({ preventScroll: true });
  open = close;
  return close;
}
