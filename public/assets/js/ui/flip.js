// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Turning the page: the new page glides in from the side while the old
// one glides out, like swiping in a native app. The old page is a copy
// that keeps its scroll positions. Web Animations API (fine with the
// strict CSP). Off with reduced motion or in the settings.

import { h, reducedMotion } from '../core/dom.js';
import { state } from '../core/state.js';

let running = null;

/**
 * Renders the new page with render() and slides it in from direction dir
 * (1 = forward, -1 = back, 0 = none). from: where a swiping finger left
 * the old page (px), so the movement goes on from there.
 */
export function turnPage(stage, render, dir, from = 0) {
  running?.finish();
  const old = stage.firstElementChild;
  old?.style.removeProperty('transform');
  const animate = dir !== 0 && old && state.prefs.page_flip !== false && !reducedMotion();
  if (!animate) {
    render();
    return;
  }
  const rect = stage.getBoundingClientRect();
  const leaf = h('div.flip-leaf', { 'aria-hidden': 'true' });
  const copy = old.cloneNode(true);
  copy.inert = true;
  leaf.append(copy);
  const scrollers = [...old.querySelectorAll('[data-scroll]')].map((el) => el.scrollTop);
  render();
  stage.append(leaf);
  leaf.style.setProperty('width', rect.width + 'px');
  leaf.style.setProperty('height', rect.height + 'px');
  copy.querySelectorAll('[data-scroll]').forEach((el, i) => { el.scrollTop = scrollers[i] || 0; });

  const w = rect.width;
  const timing = { duration: 340, easing: 'cubic-bezier(.22, .8, .24, 1)', fill: 'forwards' };
  const out = leaf.animate([
    { transform: `translate3d(${from}px, 0, 0)`, opacity: 1 },
    { transform: `translate3d(${-dir * w * 0.35}px, 0, 0)`, opacity: 0 },
  ], timing);
  const fresh = stage.firstElementChild;
  fresh?.animate([
    { transform: `translate3d(${dir * w + from}px, 0, 0)` },
    { transform: 'translate3d(0, 0, 0)' },
  ], { duration: 340, easing: 'cubic-bezier(.22, .8, .24, 1)' });
  running = out;
  out.finished.catch(() => null).then(() => { leaf.remove(); if (running === out) running = null; });
}
