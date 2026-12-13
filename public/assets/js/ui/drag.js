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

/** Horizontal swipe on touch screens, for turning pages. */
export function swipe(el, onSwipe) {
  let x0 = 0; let y0 = 0; let t0 = 0; let active = false;
  el.addEventListener('touchstart', (e) => {
    if (e.touches.length !== 1 || document.documentElement.classList.contains('is-dragging') || e.target.closest('[data-own-swipe]')) { active = false; return; }
    active = true;
    x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; t0 = Date.now();
  }, { passive: true });
  el.addEventListener('touchend', (e) => {
    if (!active || document.documentElement.classList.contains('is-dragging')) return;
    active = false;
    const t = e.changedTouches[0];
    const dx = t.clientX - x0;
    const dy = t.clientY - y0;
    if (Math.abs(dx) > 70 && Math.abs(dx) > Math.abs(dy) * 1.8 && Date.now() - t0 < 700) onSwipe(dx < 0 ? 1 : -1);
  }, { passive: true });
}
