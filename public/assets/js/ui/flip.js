// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Turning the page: the old view is copied onto a leaf that turns away
// over the new one. Uses the Web Animations API (no inline styles needed,
// fine with the strict CSP). Off with reduced motion or in the settings.

import { h, reducedMotion } from '../core/dom.js';
import { state } from '../core/state.js';

let running = null;

/** Renders the new page with render() and turns the old one away in direction dir (1 = forward, -1 = back, 0 = none). */
export function turnPage(stage, render, dir) {
  running?.finish();
  const old = stage.firstElementChild;
  const animate = dir !== 0 && old && state.prefs.page_flip !== false && !reducedMotion();
  if (!animate) {
    render();
    return;
  }
  const rect = stage.getBoundingClientRect();
  const leaf = h('div.flip-leaf', { 'aria-hidden': 'true' });
  const copy = old.cloneNode(true);
  copy.inert = true;
  leaf.append(copy, h('div.flip-shade'));
  // Keep the scroll positions of the old page on the copy.
  const scrollers = old.querySelectorAll('[data-scroll]');
  render();
  stage.append(leaf);
  leaf.style.setProperty('width', rect.width + 'px');
  leaf.style.setProperty('height', rect.height + 'px');
  copy.querySelectorAll('[data-scroll]').forEach((el, i) => { el.scrollTop = scrollers[i]?.scrollTop || 0; });

  const forward = dir > 0;
  leaf.style.setProperty('transform-origin', forward ? 'left center' : 'right center');
  const turn = leaf.animate([
    { transform: 'perspective(2200px) rotateY(0deg)', opacity: 1 },
    { transform: `perspective(2200px) rotateY(${forward ? -22 : 22}deg)`, opacity: 1, offset: 0.35 },
    { transform: `perspective(2200px) rotateY(${forward ? -92 : 92}deg)`, opacity: 0.4 },
  ], { duration: 520, easing: 'cubic-bezier(.45,.05,.35,1)', fill: 'forwards' });
  leaf.querySelector('.flip-shade').animate([
    { opacity: 0 }, { opacity: 0.55 },
  ], { duration: 520, easing: 'ease-in', fill: 'forwards' });
  const under = stage.firstElementChild;
  under?.animate([
    { filter: 'brightness(.86)' }, { filter: 'brightness(1)' },
  ], { duration: 520, easing: 'ease-out' });
  running = turn;
  turn.finished.catch(() => null).then(() => { leaf.remove(); if (running === turn) running = null; });
}
