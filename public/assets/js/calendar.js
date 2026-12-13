// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The calendar screen: picks the view, loads what it needs, renders with
// the page turn, keeps the header, sidebar and hash in step.

import { h, $, icon, isPhone, fill } from './core/dom.js';
import { t, fdate, monthName } from './core/i18n.js';
import { on, emit } from './core/bus.js';
import { state, setView, todayKey } from './core/state.js';
import * as D from './core/dates.js';
import * as events from './data/events.js';
import * as extras from './data/extras.js';
import { all as allCalendars } from './data/calendars.js';
import { turnPage } from './ui/flip.js';
import { swipe } from './ui/drag.js';
import { pullToRefresh } from './ui/pull.js';
import { syncNow } from './data/sync.js';
import { haptic } from './core/haptics.js';
import { dayView, weekView } from './views/timegrid.js';
import { monthView } from './views/month.js';
import { yearView } from './views/year.js';
import { agendaView } from './views/agenda.js';
import { openDetail } from './panels/detail.js';
import { openEditor } from './panels/editor.js';
import { openSheet } from './ui/sheet.js';
import * as actions from './actions.js';

export const VIEWS = { day: dayView, week: weekView, month: monthView, year: yearView, agenda: agendaView };

let stage;
let renderSeq = 0;
let current = null; // { view, date, from, to }
let tickTimer = 0;

export function init() {
  stage = $('#stage');
  swipe(stage, liveSwipe());
  pullToRefresh(stage, () => syncNow({ force: true }));
  // Phone and desktop lay some views out differently: redraw when crossing over.
  matchMedia('(max-width: 699px)').addEventListener('change', () => { if (current) render(0, true); });
  on('nav:go', ({ view, date }) => show(view || state.view, date || state.date));
  on('nav:select', (date) => { state.date = date; writeHash(); updateChrome(); });
  on('event:open', ({ ev }) => openDetail(ev));
  on('event:new', (opts) => openEditor(opts));
  on('event:move', ({ ev, start, end, allDay }) => actions.move(ev, start, end, allDay));
  on('events:changed', () => refresh());
  on('calendars:changed', () => refresh());
  on('extras:changed', () => refresh());
  on('state:prefs', (changes) => {
    if ('week_start' in changes || 'state' in changes || 'lang' in changes || 'show_school' in changes) extras.invalidate();
    else refresh();
  });
  on('day:list', ({ date, events: evs }) => showDayList(date, evs));

  for (const b of document.querySelectorAll('[data-nav]')) {
    b.addEventListener('click', () => {
      const n = b.dataset.nav;
      if (n === 'today') goToday(b);
      else go(n === 'next' ? 1 : -1);
    });
  }
  // The title: one tap back to today (and fresh data), two taps pick a month.
  const titleBlock = $('.title-block');
  if (titleBlock) {
    titleBlock.setAttribute('role', 'button');
    titleBlock.tabIndex = 0;
    titleBlock.title = t('nav.title_hint');
    let tapTimer = 0;
    const overlay = dateOverlay(titleBlock, () => { clearTimeout(tapTimer); tapTimer = 0; });
    let lastTap = 0;
    titleBlock.addEventListener('click', (e) => {
      const now = e.timeStamp || performance.now();
      const second = now - lastTap < 650;
      lastTap = now;
      if (second) { clearTimeout(tapTimer); tapTimer = 0; lastTap = 0; overlay.open(); return; }
      overlay.arm();
      tapTimer = setTimeout(() => { tapTimer = 0; goToday(titleBlock); }, 420);
    });
    titleBlock.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); goToday(titleBlock); }
    });
  }
  for (const b of document.querySelectorAll('[data-view]')) {
    b.addEventListener('click', () => show(b.dataset.view, state.date));
  }
  document.addEventListener('keydown', keys);
  // Keep "today" right after midnight and the now line moving.
  clearInterval(tickTimer);
  tickTimer = setInterval(() => {
    stage.firstElementChild?.tick?.();
    if (current && current.today !== todayKey()) refresh();
  }, 60000);
}

/** Back to today with fresh data; el gets a short pulse as feedback. */
function goToday(el) {
  pulse(el);
  haptic('light');
  show(state.view, todayKey(), 0);
  syncNow({ force: true }).catch(() => null);
}

function pulse(el) {
  if (!el) return;
  el.classList.remove('is-pulse');
  void el.offsetWidth; // restart the animation
  el.classList.add('is-pulse');
  el.addEventListener('animationend', () => el.classList.remove('is-pulse'), { once: true });
}

/**
 * The system's own date picker (as in the editor). iPhones open it only
 * when the input itself is tapped, so after a first tap an invisible date
 * input lies over the title for a moment: the second tap lands on it.
 */
function dateOverlay(block, cancelTap) {
  const input = h('input.title-date', { type: 'date', tabindex: '-1', 'aria-label': t('nav.pick_month') });
  input.addEventListener('click', (e) => {
    e.stopPropagation();
    cancelTap();
    haptic('light');
    input.value = state.date;
    try { input.showPicker?.(); } catch { /* the tap opens it */ }
  });
  input.addEventListener('focus', () => { cancelTap(); input.value = state.date; });
  input.addEventListener('change', () => {
    const v = input.value;
    disarm();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return;
    haptic('select');
    show(state.view, v, stage.firstElementChild?.jumpTo ? 0 : undefined);
  });
  input.addEventListener('blur', () => disarm());
  block.append(input);
  let timer = 0;
  function disarm() { clearTimeout(timer); input.classList.remove('is-armed'); }
  return {
    arm() { input.value = state.date; input.classList.add('is-armed'); clearTimeout(timer); timer = setTimeout(() => { if (document.activeElement !== input) disarm(); }, 700); },
    /** The second tap missed the field: try to open it anyway, else the month sheet. */
    open() {
      input.value = state.date;
      try {
        if (typeof input.showPicker !== 'function') throw new Error('none');
        input.showPicker();
      } catch {
        disarm();
        openMonthPicker();
      }
    },
  };
}

/** A sheet with a year switch and the twelve months. */
function openMonthPicker() {
  haptic('light');
  const today = todayKey();
  const shownY = D.year(state.date);
  const shownM = D.month(state.date);
  let year = shownY;
  const label = h('strong.mp-year');
  const grid = h('div.mp-grid');
  const draw = () => {
    label.textContent = String(year);
    fill(grid, ...Array.from({ length: 12 }, (_, i) => {
      const m = i + 1;
      return h('button.mp-month', {
        type: 'button',
        class: [year === shownY && m === shownM ? 'is-current' : '', year === D.year(today) && m === D.month(today) ? 'is-today' : ''],
        onclick: () => {
          s.close();
          const key = year === D.year(today) && m === D.month(today) ? today : `${year}-${String(m).padStart(2, '0')}-01`;
          haptic('select');
          show(state.view, key, stage.firstElementChild?.jumpTo ? 0 : undefined);
        },
      }, monthName(m, 'short'));
    }));
  };
  const step = (d) => { year += d; haptic('select'); draw(); };
  const body = h('div.mp',
    h('div.mp-head',
      h('button.icon-btn', { type: 'button', 'aria-label': t('nav.prev_year'), onclick: () => step(-1) }, icon('chevron-left')),
      label,
      h('button.icon-btn', { type: 'button', 'aria-label': t('nav.next_year'), onclick: () => step(1) }, icon('chevron-right'))),
    grid);
  draw();
  const s = openSheet({ title: t('nav.pick_month'), body, size: 'small' });
}

function go(dir) {
  // Views that move by themselves (the phone month) do it without a page turn.
  if (stage.firstElementChild?.navigate?.(dir)) return;
  const view = VIEWS[state.view];
  show(state.view, view.step(state.date, dir), dir);
}

/** Shows a view at a date. dir: 1 / -1 turns the page that way, 0 none, undefined: guess from the dates. */
export function show(viewId, date, dir) {
  if (!VIEWS[viewId]) viewId = 'week';
  if (dir === undefined && current && current.view === viewId) dir = date > state.date ? 1 : date < state.date ? -1 : 0;
  if (current && current.view !== viewId) dir = 0;
  const el = stage.firstElementChild;
  if (current && current.view === viewId && el?.jumpTo && !dir) {
    setView(viewId, date);
    writeHash();
    updateChrome();
    if (el.jumpTo(date)) return;
  }
  setView(viewId, date);
  writeHash();
  render(dir || 0);
}

export async function refresh() {
  if (current) await render(0);
}

async function render(dir, rebuild = false) {
  const seq = ++renderSeq;
  const view = VIEWS[state.view];
  const { from, to } = view.range(state.date, state.prefs);
  state.range = { from, to };
  updateChrome();
  stage.classList.add('is-loading');
  let evs = [];
  try {
    await extras.ensure(from, to);
    evs = await events.range(from, to);
  } catch (e) {
    console.error(e);
  }
  if (seq !== renderSeq) return; // a newer render started meanwhile
  stage.classList.remove('is-loading');
  const today = todayKey();
  const same = current && current.view === state.view;
  const sameRange = same && current.from === from && current.to === to;
  current = { view: state.view, date: state.date, from, to, today };
  const ctx = { date: state.date, from, to, events: evs, todayKey: today, prefs: state.prefs };
  const old = stage.firstElementChild;
  // New data for the same view: views that can, redraw in place (no jump).
  if (!rebuild && dir === 0 && same && old?.update && (old.dataset.layout === 'phone') === isPhone()) {
    old.update(ctx);
    return;
  }
  const el = view.render(ctx);
  el.classList.add('view');
  // Same view and range again (a sync): keep the scroll positions.
  const keep = !rebuild && dir === 0 && sameRange && old ? [...old.querySelectorAll('[data-scroll]')].map((x) => x.scrollTop) : null;
  turnPage(stage, () => {
    fill(stage, el);
    el.afterMount?.();
    if (keep) el.querySelectorAll('[data-scroll]').forEach((x, i) => { if (keep[i] !== undefined) x.scrollTop = keep[i]; });
  }, dir);
}

/** Builds the page of the current view at date, ready to be shown. */
async function buildPage(date) {
  const view = VIEWS[state.view];
  const { from, to } = view.range(date, state.prefs);
  await extras.ensure(from, to);
  const evs = await events.range(from, to);
  const today = todayKey();
  const el = view.render({ date, from, to, events: evs, todayKey: today, prefs: state.prefs });
  el.classList.add('view', 'is-neighbour');
  return { el, date, from, to, today, view: state.view };
}

/**
 * Swiping through pages like a native app: the page follows the finger
 * with its neighbours on both sides (built when the swipe starts), and
 * glides on to the next one or back when the finger lets go.
 */
function liveSwipe() {
  let pages = null; // { prev, next } promises -> built pages
  let shown = { prev: null, next: null };
  let width = 0;
  let cur = null;
  let lastDx = 0;
  const place = (dx) => {
    lastDx = dx;
    cur?.style.setProperty('transform', `translate3d(${dx}px, 0, 0)`);
    shown.prev?.el.style.setProperty('transform', `translate3d(${dx - width}px, 0, 0)`);
    shown.next?.el.style.setProperty('transform', `translate3d(${dx + width}px, 0, 0)`);
  };
  const attach = (side, page) => {
    if (!pages || !page) return;
    shown[side] = page;
    stage.append(page.el);
    page.el.afterMount?.();
    // Same scroll position as the page on screen (hours of the day stay put).
    const sc = cur ? [...cur.querySelectorAll('[data-scroll]')].map((x) => x.scrollTop) : [];
    page.el.querySelectorAll('[data-scroll]').forEach((x, i) => { if (sc[i] !== undefined) x.scrollTop = sc[i]; });
    place(lastDx);
  };
  const cleanup = () => {
    for (const p of [shown.prev, shown.next]) p?.el.remove();
    shown = { prev: null, next: null };
    pages = null;
  };
  return {
    start() {
      cur = stage.firstElementChild;
      if (!cur) return;
      width = stage.clientWidth;
      lastDx = 0;
      const view = VIEWS[state.view];
      const mine = { prev: buildPage(view.step(state.date, -1)), next: buildPage(view.step(state.date, 1)) };
      pages = mine;
      mine.prev.then((p) => { if (pages === mine) attach('prev', p); }).catch(() => null);
      mine.next.then((p) => { if (pages === mine) attach('next', p); }).catch(() => null);
    },
    move(dx) {
      place(dx);
    },
    end(dir, dx) {
      const side = dir > 0 ? 'next' : 'prev';
      const target = dir ? shown[side] : null;
      const timing = dir ? { duration: Math.max(300, 460 * (1 - Math.abs(dx) / width)), easing: 'cubic-bezier(.22, .9, .3, 1)' } : { duration: 340, easing: 'cubic-bezier(.3, 1.25, .5, 1)' };
      if (dir && !target) {
        // Not built yet (slow connection): turn the page the usual way.
        cleanup();
        cur?.style.removeProperty('transform');
        haptic('select');
        go(dir);
        return;
      }
      const to = dir ? -dir * width : 0;
      const els = [[cur, 0], [shown.prev?.el, -width], [shown.next?.el, width]];
      const anims = [];
      for (const [el, off] of els) {
        if (!el) continue;
        anims.push(el.animate([{ transform: `translate3d(${dx + off}px, 0, 0)` }, { transform: `translate3d(${to + off}px, 0, 0)` }], timing));
        el.style.setProperty('transform', `translate3d(${to + off}px, 0, 0)`);
      }
      if (dir) haptic('select');
      Promise.all(anims.map((a) => a.finished.catch(() => null))).then(() => {
        if (!dir) {
          cur?.style.removeProperty('transform');
          cleanup();
          return;
        }
        // The neighbour becomes the page.
        const other = shown[dir > 0 ? 'prev' : 'next'];
        other?.el.remove();
        cur?.remove();
        target.el.classList.remove('is-neighbour');
        target.el.style.removeProperty('transform');
        shown = { prev: null, next: null };
        pages = null;
        ++renderSeq;
        setView(state.view, target.date);
        state.range = { from: target.from, to: target.to };
        current = { view: target.view, date: target.date, from: target.from, to: target.to, today: target.today };
        writeHash();
        updateChrome();
      });
    },
  };
}

function updateChrome() {
  const view = VIEWS[state.view];
  const title = view.title(state.date, state.prefs);
  $('#title-main').textContent = title.main;
  $('#title-sub').textContent = title.sub;
  document.title = title.main + (title.sub ? ' ' + title.sub.split(' · ')[0] : '') + ' · ' + t('app.name');
  for (const b of document.querySelectorAll('[data-view]')) b.setAttribute('aria-pressed', b.dataset.view === state.view ? 'true' : 'false');
  const td = $('[data-nav="today"]');
  if (td) td.title = fdate(todayKey(), { weekday: 'long', day: 'numeric', month: 'long' });
}



function writeHash() {
  const h1 = '#' + state.view + '/' + state.date;
  if (location.hash !== h1 && !location.hash.startsWith('#page')) history.replaceState(null, '', h1);
}

/** Reads "#week/2026-03-05" (or nothing). */
export function readHash() {
  const m = /^#(day|week|month|year|agenda)(?:\/(\d{4}-\d{2}-\d{2}))?/.exec(location.hash);
  return m ? { view: m[1], date: m[2] || null } : null;
}

function showDayList(date, evs) {
  if (isPhone()) return; // phones show the list under the grid
  const list = h('div.day-sheet');
  for (const ev of evs) {
    const b = h('button.agenda-item', { type: 'button', onclick: () => { s.close(); openDetail(ev); } },
      h('span.agenda-time', ev.allDay ? t('event.all_day_short') : ev.start.slice(11, 16)),
      h('span.agenda-dot'),
      h('span.agenda-text', h('span.agenda-title', ev.title || t('event.untitled'))));
    b.style.setProperty('--ev', allCalendars().find((c) => c.key === ev.calendar)?.color || '#888');
    list.append(b);
  }
  const s = openSheet({ title: fdate(date, { weekday: 'long', day: 'numeric', month: 'long' }), body: list, size: 'small' });
}

function keys(e) {
  if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.altKey) return;
  if (e.target.closest('input, textarea, select, [contenteditable], dialog')) return;
  const map = { d: 'day', w: 'week', m: 'month', y: 'year', j: 'year', a: 'agenda' };
  if (map[e.key]) { show(map[e.key], state.date); e.preventDefault(); return; }
  if (e.key === 't' || e.key === 'h') { show(state.view, todayKey(), 0); e.preventDefault(); return; }
  if (e.key === 'ArrowRight' || e.key === 'PageDown') { go(1); e.preventDefault(); return; }
  if (e.key === 'ArrowLeft' || e.key === 'PageUp') { go(-1); e.preventDefault(); return; }
  if (e.key === 'n' || e.key === 'c') { openEditor({}); e.preventDefault(); return; }
  if (e.key === '/') { emit('search:open'); e.preventDefault(); }
}

