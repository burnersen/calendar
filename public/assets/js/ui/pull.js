// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Pull to refresh: pull a view down at its top, a round arrow follows the
// finger, past the threshold it ticks and the release starts a sync.

import { h, icon } from '../core/dom.js';
import { haptic } from '../core/haptics.js';

export const THRESHOLD = 72;

/** The round indicator in host. Returns { pull(dy), release(dy, run) }. */
export function pullIndicator(host) {
  let el = null;
  let ready = false;
  const ensure = () => {
    if (!el || !el.isConnected) {
      el = h('div.ptr', { 'aria-hidden': 'true' }, icon('refresh'));
      host.append(el);
    }
    return el;
  };
  const place = (dy) => {
    const e = ensure();
    const d = Math.min(dy, THRESHOLD * 1.6);
    e.style.setProperty('opacity', String(Math.min(1, d / THRESHOLD)));
    e.style.setProperty('transform', `translateY(${d * 0.7 - 40}px) rotate(${d * 3}deg)`);
  };
  return {
    pull(dy) {
      place(dy);
      const now = dy >= THRESHOLD;
      if (now !== ready) {
        ready = now;
        el.classList.toggle('is-ready', now);
        if (now) haptic('select');
      }
    },
    /** Ends the pull; with dy past the threshold runs run() and spins until it is done. */
    async release(dy, run) {
      const e = ensure();
      ready = false;
      e.classList.remove('is-ready');
      if (dy < THRESHOLD) {
        e.animate([{ opacity: e.style.opacity, transform: e.style.transform }, { opacity: 0, transform: 'translateY(-40px)' }], { duration: 180, easing: 'ease-out' })
          .finished.catch(() => null).then(() => e.remove());
        return;
      }
      e.style.setProperty('transform', 'translateY(14px)');
      e.style.setProperty('opacity', '1');
      e.classList.add('is-loading');
      try {
        await run();
        haptic('success');
      } catch {
        haptic('warn');
      } finally {
        e.classList.remove('is-loading');
        e.animate([{ opacity: 1, transform: 'translateY(14px) scale(1)' }, { opacity: 0, transform: 'translateY(14px) scale(.4)' }], { duration: 200, easing: 'ease-in' })
          .finished.catch(() => null).then(() => e.remove());
      }
    },
  };
}

/**
 * Pull to refresh on a stage with scrolling views: starts when the touched
 * scroller ([data-scroll]) is at its top. Elements with [data-own-pull]
 * handle pulling themselves.
 */
export function pullToRefresh(stage, run) {
  const ind = pullIndicator(stage);
  let y0 = null;
  let x0 = 0;
  let dy = 0;
  let pulling = false;
  stage.addEventListener('touchstart', (e) => {
    y0 = null;
    if (e.touches.length !== 1 || document.documentElement.classList.contains('is-dragging')) return;
    if (e.target.closest('[data-own-pull], dialog')) return;
    const sc = e.target.closest('[data-scroll]');
    if (sc && sc.scrollTop > 0) return;
    y0 = e.touches[0].clientY;
    x0 = e.touches[0].clientX;
    dy = 0;
    pulling = false;
  }, { passive: true });
  stage.addEventListener('touchmove', (e) => {
    if (y0 === null) return;
    const t = e.touches[0];
    const d = t.clientY - y0;
    if (!pulling) {
      if (d < 10 || Math.abs(t.clientX - x0) > d) { if (d < -4 || Math.abs(t.clientX - x0) > 12) y0 = null; return; }
      if (document.documentElement.classList.contains('is-dragging')) { y0 = null; return; }
      pulling = true;
    }
    e.preventDefault();
    dy = (d - 10) * 0.8;
    ind.pull(dy);
  }, { passive: false });
  const end = () => {
    if (y0 === null) return;
    y0 = null;
    if (pulling) ind.release(dy, run);
    pulling = false;
  };
  stage.addEventListener('touchend', end);
  stage.addEventListener('touchcancel', end);
}
