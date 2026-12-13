// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Swipe an event in a list to the left to delete it, as in native apps:
// the row follows the finger over a red "delete" layer; far enough and
// released, it asks once ("really delete?") and deletes, else it springs back.

import { h, icon, reducedMotion } from '../core/dom.js';
import { t } from '../core/i18n.js';
import { haptic } from '../core/haptics.js';
import * as actions from '../actions.js';

/** Wraps item (an event button) in a row that deletes ev on a left swipe. */
export function swipeRow(item, ev) {
  if (ev.readonly || ev.pending) return item;
  const bg = h('span.swipe-del', { 'aria-hidden': 'true' }, icon('trash'), h('span', t('event.swipe_delete')));
  const row = h('div.swipe-row', bg, item);
  let g = null;
  // Drawn once per frame; the red layer stays solid and is only uncovered.
  let pendingX = null;
  const paintX = () => {
    const x = pendingX;
    pendingX = null;
    item.style.setProperty('transform', x ? `translate3d(${x}px, 0, 0)` : '');
    row.classList.toggle('is-swiping', x !== 0);
  };
  const set = (x) => {
    if (pendingX === null) requestAnimationFrame(paintX);
    pendingX = x;
  };
  const limit = () => Math.min(140, row.clientWidth * 0.4);
  const back = (from) => {
    pendingX = null;
    for (const a of item.getAnimations()) a.cancel();
    item.style.setProperty('transform', 'translate3d(0, 0, 0)');
    if (!reducedMotion() && from) {
      item.animate([{ transform: `translate3d(${from}px, 0, 0)` }, { transform: 'translate3d(0, 0, 0)' }], { duration: 420, easing: 'cubic-bezier(.25, 1.5, .45, 1)' })
        .finished.catch(() => null).then(() => row.classList.remove('is-swiping'));
    } else {
      row.classList.remove('is-swiping');
    }
    row.classList.remove('is-armed');
  };
  row.addEventListener('touchstart', (e) => {
    g = e.touches.length === 1 ? { x: e.touches[0].clientX, y: e.touches[0].clientY, axis: null, dx: 0, armed: false } : null;
  }, { passive: true });
  row.addEventListener('touchmove', (e) => {
    if (!g) return;
    const dx = e.touches[0].clientX - g.x;
    const dy = e.touches[0].clientY - g.y;
    if (!g.axis) {
      if (Math.hypot(dx, dy) < 10) return;
      g.axis = Math.abs(dx) > Math.abs(dy) * 1.2 && dx < 0 ? 'x' : 'y';
      if (g.axis === 'y') { g = null; return; }
    }
    e.preventDefault();
    e.stopPropagation();
    // Past the limit it moves slower (rubber band).
    const lim = limit();
    g.dx = Math.min(0, dx < -lim ? -lim + (dx + lim) * 0.35 : dx);
    set(g.dx);
    const armed = -g.dx >= lim * 0.85;
    if (armed !== g.armed) { g.armed = armed; row.classList.toggle('is-armed', armed); if (armed) haptic('select'); }
  }, { passive: false });
  const end = async () => {
    if (!g || g.axis !== 'x') { g = null; return; }
    const { dx, armed } = g;
    g = null;
    // The tap that ends a swipe must not open the event.
    const stop = (c) => { c.stopPropagation(); c.preventDefault(); };
    window.addEventListener('click', stop, { capture: true, once: true });
    setTimeout(() => window.removeEventListener('click', stop, { capture: true }), 60);
    if (!armed) { back(dx); return; }
    haptic('medium');
    // Out to the side, then ask; gone: the row folds away smoothly.
    const w = row.clientWidth;
    pendingX = null;
    item.style.setProperty('transform', `translate3d(${-w}px, 0, 0)`);
    if (!reducedMotion()) await item.animate([{ transform: `translate3d(${dx}px, 0, 0)` }, { transform: `translate3d(${-w}px, 0, 0)` }], { duration: 220, easing: 'cubic-bezier(.3, .7, .4, 1)' }).finished.catch(() => null);
    const ok = await actions.remove(ev).catch(() => false);
    if (!ok) { back(-w); return; }
    if (!reducedMotion() && row.isConnected) {
      const hgt = row.offsetHeight;
      await row.animate([{ height: hgt + 'px', opacity: 1 }, { height: '0px', opacity: 0 }], { duration: 240, easing: 'cubic-bezier(.4, 0, .2, 1)' }).finished.catch(() => null);
    }
    row.style.setProperty('display', 'none');
  };
  // Listened on the window too: iPhones sometimes lose the end of a touch on the row.
  const cancel = () => { if (g?.axis === 'x') back(g.dx); g = null; };
  row.addEventListener('touchstart', () => {
    window.addEventListener('touchend', end, { once: true });
    window.addEventListener('touchcancel', cancel, { once: true });
  }, { passive: true });
  return row;
}
