// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Pointer dragging for mouse, pen and touch. With touch a drag starts only
// after a short press, so normal scrolling keeps working.

import { haptic } from '../core/haptics.js';

const LONG_PRESS_MS = 380;
const THRESHOLD = 5;

/**
 * draggable(el, { start(e) -> ctx|false, move(ctx, e, dx, dy), end(ctx, e, moved), click(e) })
 * start runs when the drag really begins (after threshold or long press).
 */
export function draggable(el, handlers) {
  el.addEventListener('pointerdown', (down) => {
    if (down.button !== 0) return;
    const touch = down.pointerType === 'touch';
    const x0 = down.clientX;
    const y0 = down.clientY;
    let ctx = null;
    let armed = !touch;
    let timer = 0;
    let lastMove = down;
    const target = down.currentTarget;

    const begin = (e) => {
      ctx = handlers.start(down, e);
      if (ctx === false) { cleanup(); return; }
      target.setPointerCapture?.(down.pointerId);
      document.documentElement.classList.add('is-dragging');
      if (touch) haptic('medium');
    };
    const move = (e) => {
      if (e.pointerId !== down.pointerId) return;
      lastMove = e;
      const dx = e.clientX - x0;
      const dy = e.clientY - y0;
      if (!ctx) {
        if (!armed) {
          if (Math.hypot(dx, dy) > 10) cleanup(); // the finger scrolls: no drag
          return;
        }
        if (Math.hypot(dx, dy) < THRESHOLD) return;
        begin(e);
        if (!ctx) return;
      }
      e.preventDefault();
      handlers.move(ctx, e, dx, dy);
    };
    const up = (e) => {
      if (e.pointerId !== down.pointerId) return;
      const wasCtx = ctx;
      cleanup();
      if (wasCtx) {
        handlers.end(wasCtx, e, true);
        // Swallow the click that follows a drag.
        const stop = (c) => { c.stopPropagation(); c.preventDefault(); };
        window.addEventListener('click', stop, { capture: true, once: true });
        setTimeout(() => window.removeEventListener('click', stop, { capture: true }), 50);
      }
    };
    const cancel = (e) => {
      if (e.pointerId !== down.pointerId) return;
      const wasCtx = ctx;
      cleanup();
      if (wasCtx) handlers.end(wasCtx, lastMove, false, true);
    };
    const preventScroll = (e) => { if (ctx) e.preventDefault(); };
    function cleanup() {
      clearTimeout(timer);
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', up);
      window.removeEventListener('pointercancel', cancel);
      window.removeEventListener('touchmove', preventScroll);
      document.documentElement.classList.remove('is-dragging');
      ctx = ctx && null;
    }
    if (touch) {
      timer = setTimeout(() => { armed = true; begin(lastMove); }, LONG_PRESS_MS);
    }
    window.addEventListener('pointermove', move, { passive: false });
    window.addEventListener('pointerup', up);
    window.addEventListener('pointercancel', cancel);
    window.addEventListener('touchmove', preventScroll, { passive: false });
  });
}

/**
 * Horizontal swipe on touch screens: { start(), move(dx), end(dir, dx) }.
 * dir is 1 / -1 when the swipe went far enough (a third of the width or a
 * quick flick), 0 when the page should glide back. Elements with
 * [data-own-swipe] handle their own swiping.
 */
export function swipe(el, { start, move, end }) {
  let x0 = 0; let y0 = 0; let axis = null; let active = false; let dx = 0; let lastX = 0; let lastT = 0; let v = 0;
  const dragging = () => document.documentElement.classList.contains('is-dragging');
  el.addEventListener('touchstart', (e) => {
    active = e.touches.length === 1 && !dragging() && !e.target.closest('[data-own-swipe], dialog');
    if (!active) return;
    x0 = lastX = e.touches[0].clientX; y0 = e.touches[0].clientY; lastT = e.timeStamp; axis = null; dx = 0; v = 0;
  }, { passive: true });
  el.addEventListener('touchmove', (e) => {
    if (!active) return;
    if (dragging()) { if (axis === 'x') end(0, dx); active = false; return; }
    const t = e.touches[0];
    const mx = t.clientX - x0;
    const my = t.clientY - y0;
    if (!axis) {
      if (Math.hypot(mx, my) < 10) return;
      axis = Math.abs(mx) > Math.abs(my) * 1.2 ? 'x' : 'y';
      if (axis === 'y') { active = false; return; }
      start();
    }
    e.preventDefault();
    v = (t.clientX - lastX) / Math.max(1, e.timeStamp - lastT);
    lastX = t.clientX; lastT = e.timeStamp;
    dx = mx;
    move(dx);
  }, { passive: false });
  const finish = () => {
    if (!active || axis !== 'x') { active = false; return; }
    active = false;
    const w = el.clientWidth;
    const go = Math.abs(dx) > w / 3 || (Math.abs(v) > 0.35 && Math.abs(dx) > 30 && Math.sign(v) === Math.sign(dx));
    end(go ? (dx < 0 ? 1 : -1) : 0, dx);
  };
  el.addEventListener('touchend', finish);
  el.addEventListener('touchcancel', () => { if (active && axis === 'x') end(0, dx); active = false; });
}
