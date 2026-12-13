// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The calendar screen: picks the view, loads what it needs, renders with
// the page turn, keeps the header, sidebar and hash in step.

import { h, $, icon, isPhone, fill } from './core/dom.js';
import { t, fdate } from './core/i18n.js';
import { on, emit } from './core/bus.js';
import { state, setView, todayKey, savePrefs } from './core/state.js';
import * as D from './core/dates.js';
import * as events from './data/events.js';
import * as extras from './data/extras.js';
import { all as allCalendars, grouped, isVisible } from './data/calendars.js';
import { turnPage } from './ui/flip.js';
import { swipe } from './ui/drag.js';
import { pullToRefresh } from './ui/pull.js';
import { syncNow } from './data/sync.js';
import { haptic } from './core/haptics.js';
import { miniMonth } from './ui/minimonth.js';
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
  swipe(stage, (dir) => { haptic('select'); go(dir); });
  pullToRefresh(stage, () => syncNow({ force: true }));
  // Phone and desktop lay some views out differently: redraw when crossing over.
  matchMedia('(max-width: 699px)').addEventListener('change', () => { if (current) render(0, true); });
  on('nav:go', ({ view, date }) => show(view || state.view, date || state.date));
  on('nav:select', (date) => { state.date = date; writeHash(); updateChrome(); });
  on('event:open', ({ ev }) => openDetail(ev));
  on('event:new', (opts) => openEditor(opts));
  on('event:move', ({ ev, start, end, allDay }) => actions.move(ev, start, end, allDay));
  on('events:changed', () => refresh());
  on('calendars:changed', () => { renderCalendarList(); refresh(); });
  on('extras:changed', () => refresh());
  on('state:prefs', (changes) => {
    if ('week_start' in changes || 'state' in changes || 'lang' in changes || 'show_school' in changes) extras.invalidate();
    else refresh();
  });
  on('day:list', ({ date, events: evs }) => showDayList(date, evs));

  for (const b of document.querySelectorAll('[data-nav]')) {
    b.addEventListener('click', () => {
      const n = b.dataset.nav;
      if (n === 'today') { show(state.view, todayKey(), 0); syncNow({ force: true }).catch(() => null); }
      else go(n === 'next' ? 1 : -1);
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
    renderMini();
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
  renderMini();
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

function renderMini() {
  const host = $('#minimonth');
  if (!host || !state.range) return;
  miniMonth(host, { shown: state.date, selected: state.date, todayKey: todayKey(), weekStart: D.weekStartOf(state.prefs), rangeFrom: state.range.from, rangeTo: state.range.to });
}

export function renderCalendarList() {
  const host = $('#calendar-list');
  if (!host) return;
  const groups = grouped();
  if (!groups.length) {
    fill(host, h('p.muted.side-empty', t('accounts.none_yet')), h('button.btn.btn--small', { type: 'button', onclick: () => emit('page:open', 'accounts') }, t('accounts.add')));
    return;
  }
  fill(host, ...groups.map((g) => h('div.cal-group',
    h('p.cal-group-title', g.label || g.provider),
    ...g.calendars.map((c) => {
      const box = h('input', { type: 'checkbox', checked: isVisible(c.key) });
      box.addEventListener('change', () => {
        const hidden = new Set(state.prefs.hidden_calendars || []);
        if (box.checked) hidden.delete(c.key); else hidden.add(c.key);
        savePrefs({ hidden_calendars: [...hidden] }).catch(() => null);
      });
      return h('label.cal-item', { style: { '--c': c.color } }, box, h('span.cal-check', { 'aria-hidden': 'true' }), h('span.cal-name', c.name), c.writable ? null : h('span.cal-ro', { title: t('event.readonly') }, icon('lock')));
    }))));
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

