// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Month view: weeks as rows, events as bars across days. On phones a tap
// selects a day and lists its events below the grid.

import { h, fill, isPhone } from '../core/dom.js';
import { t, fdate, ftime, weekdayNames, monthName } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import { draggable } from '../ui/drag.js';
import { layoutLanes } from './layout.js';
import { renderPhoneMonth } from './month-phone.js';
import { chip, decorateDay, dayBadges, schoolHint, eventTitle, paint, eventClasses, markers } from './common.js';

let selected = null;

export const monthView = {
  id: 'month',
  range(date, prefs) {
    const first = D.startOfMonth(date);
    const from = D.startOfWeek(first, D.weekStartOf(prefs));
    const last = D.endOfMonth(date);
    let to = D.addDays(D.startOfWeek(last, D.weekStartOf(prefs)), 7);
    return { from, to };
  },
  step(date, dir) {
    return D.addMonths(D.startOfMonth(date), dir);
  },
  title(date) {
    return { main: monthName(D.month(date)), sub: String(D.year(date)) };
  },
  render(ctx) {
    return isPhone() ? renderPhoneMonth(ctx) : renderMonth(ctx);
  },
};

function maxLanes() {
  return matchMedia('(max-width: 699px)').matches ? 2 : matchMedia('(min-height: 900px)').matches ? 5 : 4;
}

function renderMonth({ date, from, to, events, todayKey, prefs }) {
  const ws = D.weekStartOf(prefs);
  const names = weekdayNames('short');
  const month = D.month(date);
  if (!selected || selected.slice(0, 7) !== date.slice(0, 7)) selected = date;

  const root = h('div.mv');
  const head = h('div.mv-head', h('span.mv-wn-head', t('view.week_short_label')));
  for (let i = 0; i < 7; i++) head.append(h('span.mv-wd', names[((ws - 1 + i) % 7)]));
  const grid = h('div.mv-grid');
  const lanesMax = maxLanes();

  for (let w = from; w < to; w = D.addDays(w, 7)) {
    const weekEnd = D.addDays(w, 7);
    const row = h('div.mv-week');
    row.append(h('button.mv-wn', { type: 'button', onclick: () => emit('nav:go', { view: 'week', date: w }), 'aria-label': t('view.week_no', D.isoWeek(w)) }, String(D.isoWeek(w))));
    const cells = h('div.mv-days');
    const keys = D.range(w, weekEnd);
    for (const key of keys) {
      const cell = h('div.mv-day', {
        dataset: { day: key },
        class: D.month(key) !== month ? 'is-other' : '',
        onclick: (e) => { if (e.target.closest('.chip, .mv-more, .mv-dn')) return; select(root, key, events); },
        ondblclick: (e) => { if (e.target.closest('.chip')) return; emit('event:new', { start: key, end: D.addDays(key, 1), allDay: true, askTime: true }); },
      });
      const info = decorateDay(cell, key, { todayKey, weekend: D.weekday(key) >= 6 });
      if (key === selected) cell.classList.add('is-selected');
      const school = schoolHint(info);
      if (school) cell.title = school;
      cell.append(h('div.mv-day-top',
        h('button.mv-dn', { type: 'button', onclick: () => emit('nav:go', { view: 'day', date: key }), 'aria-label': fdate(key, { weekday: 'long', day: 'numeric', month: 'long' }) }, String(D.day(key))),
        h('span.mv-badges', dayBadges(info, { compact: true }))));
      cells.append(cell);
    }
    // Bars for the week.
    const bars = [];
    for (const ev of events) {
      const span = D.eventDays(ev);
      if (span.last < w || span.first >= weekEnd) continue;
      bars.push({ ev, startCol: Math.max(0, D.diffDays(w, span.first)), endCol: Math.min(6, D.diffDays(w, span.last)), cutL: span.first < w, cutR: span.last >= weekEnd, multi: span.first !== span.last || ev.allDay });
    }
    layoutLanes(bars);
    const layer = h('div.mv-bars', { style: { '--lanes': lanesMax } });
    const hidden = new Array(7).fill(0);
    for (const b of bars) {
      if (b.lane >= lanesMax) {
        for (let c = b.startCol; c <= b.endCol; c++) hidden[c]++;
        continue;
      }
      const el = chip(b.ev, { showTime: !b.multi });
      el.classList.add(b.multi ? 'bar' : 'dot-chip');
      if (b.cutL) el.classList.add('cut-l');
      if (b.cutR) el.classList.add('cut-r');
      el.style.setProperty('grid-column', `${b.startCol + 1} / ${b.endCol + 2}`);
      el.style.setProperty('grid-row', String(b.lane + 1));
      if (!b.ev.readonly && !b.ev.pending) enableDayDrag(el, b.ev, root);
      layer.append(el);
    }
    hidden.forEach((n, c) => {
      if (!n) return;
      const key = keys[c];
      const more = h('button.mv-more', {
        type: 'button',
        style: { 'grid-column': String(c + 1), 'grid-row': String(lanesMax + 1) },
        onclick: (e) => { e.stopPropagation(); select(root, key, events); emit('day:list', { date: key, events: eventsOn(events, key) }); },
      }, matchMedia('(max-width: 699px)').matches ? '+' + n : t('view.more', n));
      layer.append(more);
    });
    row.append(cells, layer);
    grid.append(row);
  }
  const list = h('div.mv-list', { 'aria-live': 'polite' });
  root.append(head, grid, list);
  renderList(list, selected, events);
  return root;
}

function eventsOn(events, key) {
  return events.filter((ev) => { const s = D.eventDays(ev); return s.first <= key && key <= s.last; });
}

function select(root, key, events) {
  selected = key;
  emit('nav:select', key);
  for (const c of root.querySelectorAll('.mv-day.is-selected')) c.classList.remove('is-selected');
  root.querySelector(`.mv-day[data-day="${key}"]`)?.classList.add('is-selected');
  renderList(root.querySelector('.mv-list'), key, events);
}

/** The list under the grid (phones): the selected day's events. */
function renderList(list, key, events) {
  const evs = eventsOn(events, key);
  fill(list,
    h('div.mv-list-head',
      h('strong', fdate(key, { weekday: 'long', day: 'numeric', month: 'long' })),
      h('button.btn.btn--small.btn--ghost', { type: 'button', onclick: () => emit('event:new', { start: key, end: D.addDays(key, 1), allDay: true, askTime: true }) }, t('event.new_short'))),
    ...(evs.length ? [] : [h('p.muted.mv-list-empty', t('view.no_events'))]),
    ...evs.map((ev) => {
      const el = h('button.agenda-item', { type: 'button', class: eventClasses(ev), onclick: () => emit('event:open', { ev, anchor: el }) },
        h('span.agenda-time', ev.allDay ? t('event.all_day_short') : (ev.start.slice(0, 10) === key ? ftime(ev.start) : '…')),
        h('span.agenda-dot'),
        h('span.agenda-text', h('span.agenda-title', eventTitle(ev), markers(ev)), ev.location ? h('span.agenda-loc', ev.location) : null));
      return paint(el, ev);
    }));
}

/** Drag a chip to another day: same time of day, new date. */
function enableDayDrag(el, ev, root) {
  draggable(el, {
    start(down) {
      const startCell = document.elementFromPoint(down.clientX, down.clientY)?.closest('.mv-day');
      if (!startCell) return false;
      el.classList.add('is-moving');
      const ghost = el.cloneNode(true);
      ghost.classList.add('drag-ghost');
      document.body.append(ghost);
      const r = el.getBoundingClientRect();
      ghost.style.setProperty('width', r.width + 'px');
      return { from: startCell.dataset.day, to: startCell.dataset.day, ghost, ox: down.clientX - r.left, oy: down.clientY - r.top };
    },
    move(ctx, e) {
      ctx.ghost.style.setProperty('transform', `translate(${e.clientX - ctx.ox}px, ${e.clientY - ctx.oy}px)`);
      ctx.ghost.hidden = true;
      const cell = document.elementFromPoint(e.clientX, e.clientY)?.closest('.mv-day');
      ctx.ghost.hidden = false;
      for (const c of root.querySelectorAll('.mv-day.is-drop')) c.classList.remove('is-drop');
      if (cell) { cell.classList.add('is-drop'); ctx.to = cell.dataset.day; }
    },
    end(ctx, e, moved, cancelled) {
      ctx.ghost.remove();
      el.classList.remove('is-moving');
      for (const c of root.querySelectorAll('.mv-day.is-drop')) c.classList.remove('is-drop');
      const shift = D.diffDays(ctx.from, ctx.to);
      if (cancelled || !shift) return;
      if (ev.allDay) emit('event:move', { ev, start: D.addDays(ev.start, shift), end: D.addDays(ev.end, shift), allDay: true });
      else emit('event:move', { ev, start: D.addMinutes(ev.start, shift * 1440), end: D.addMinutes(ev.end, shift * 1440), allDay: false });
    },
  });
}
