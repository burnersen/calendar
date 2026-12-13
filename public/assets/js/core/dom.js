// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// DOM helpers. Text always goes in through textContent, never as markup,
// so nothing that comes from a calendar server can turn into HTML.

/**
 * h('button.btn.btn--primary', {type: 'button', onclick: fn}, 'Save')
 * Attributes: on* become listeners, "dataset" an object, "class" a string
 * or list, "style" an object (CSSOM, allowed by the CSP). Children: nodes,
 * strings (as text), arrays, null/false (skipped).
 */
export function h(tag, attrs, ...children) {
  const [name, ...classes] = tag.split('.');
  const el = name === 'svg' || name === 'use' || name === 'path' || name === 'circle' || name === 'rect'
    ? document.createElementNS('http://www.w3.org/2000/svg', name)
    : document.createElement(name || 'div');
  if (classes.length) el.classList.add(...classes);
  if (attrs && (typeof attrs !== 'object' || attrs instanceof Node || Array.isArray(attrs))) {
    children.unshift(attrs);
    attrs = null;
  }
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === undefined || v === null || v === false) continue;
    if (k.startsWith('on') && typeof v === 'function') {
      el.addEventListener(k.slice(2).toLowerCase(), v);
    } else if (k === 'class') {
      for (const c of (Array.isArray(v) ? v : String(v).split(' '))) if (c) el.classList.add(c);
    } else if (k === 'dataset') {
      Object.assign(el.dataset, v);
    } else if (k === 'style') {
      for (const [p, val] of Object.entries(v)) {
        if (val !== null && val !== undefined) el.style.setProperty(p, String(val));
      }
    } else if (k === 'text') {
      el.textContent = String(v);
    } else if (k in el && typeof v !== 'string' && !(el instanceof SVGElement)) {
      el[k] = v;
    } else {
      el.setAttribute(k, v === true ? '' : String(v));
    }
  }
  append(el, children);
  return el;
}

export function append(el, children) {
  for (const c of children.flat(Infinity)) {
    if (c === null || c === undefined || c === false) continue;
    el.append(c instanceof Node ? c : document.createTextNode(String(c)));
  }
  return el;
}

/** Replaces the children of el; null, undefined and false are skipped (like h()). */
export function fill(el, ...children) {
  el.replaceChildren();
  return append(el, children);
}

export function clear(el) {
  while (el.firstChild) el.firstChild.remove();
  return el;
}

/** An icon from the SVG sprite in the page (icons are drawn in /src/Views/app.php). */
export function icon(name, cls = '') {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', ('icon ' + cls).trim());
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
  use.setAttribute('href', '#i-' + name);
  svg.append(use);
  return svg;
}

export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

/** Runs fn at most once per animation frame. */
export function rafThrottle(fn) {
  let queued = false;
  let lastArgs = null;
  return (...args) => {
    lastArgs = args;
    if (queued) return;
    queued = true;
    requestAnimationFrame(() => { queued = false; fn(...lastArgs); });
  };
}

export function debounce(fn, ms) {
  let t = 0;
  return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
}

/** True when the user asked the system for less motion. */
export const reducedMotion = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Mobile layout breakpoint, the same as in the CSS. */
export const isPhone = () => matchMedia('(max-width: 699px)').matches;

/** Readable text colour (dark or light) on a background colour. */
export function contrastOn(hex) {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
  if (!m) return '#fff';
  const n = parseInt(m[1], 16);
  const lin = (c) => { c /= 255; return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };
  const l = 0.2126 * lin(n >> 16) + 0.7152 * lin((n >> 8) & 255) + 0.0722 * lin(n & 255);
  return l > 0.45 ? '#1d1a17' : '#ffffff';
}

/** Builds a link only for http(s) addresses; anything else stays plain text. */
export function safeLink(url, text) {
  try {
    const u = new URL(url);
    if (u.protocol === 'https:' || u.protocol === 'http:') {
      return h('a', { href: u.href, target: '_blank', rel: 'noopener noreferrer' }, text || u.href);
    }
  } catch { /* not a URL */ }
  return document.createTextNode(text || url);
}

/** Plain text with web links made clickable, built from text nodes and <a> only. */
export function linkify(text) {
  const frag = document.createDocumentFragment();
  const re = /\bhttps?:\/\/[^\s<>"']+[^\s<>"'.,;:!?)\]]/gi;
  let last = 0;
  for (const m of text.matchAll(re)) {
    frag.append(text.slice(last, m.index));
    frag.append(safeLink(m[0]));
    last = m.index + m[0].length;
  }
  frag.append(text.slice(last));
  return frag;
}

/** Calls done once el has stopped scrolling (smooth scrolls included; Safari has no scrollend). */
export function afterScrollSettles(el, done) {
  let last = -1;
  let still = 0;
  const t0 = performance.now();
  const step = () => {
    const st = el.scrollTop;
    if (st === last) still++; else { still = 0; last = st; }
    if (still >= 8 || performance.now() - t0 > 2500) done(); else requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}
