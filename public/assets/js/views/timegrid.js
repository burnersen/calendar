// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Day and week view: a time grid with an all day row. Events can be moved
// and resized with the pointer; dragging on free space creates an event.

import { h } from '../core/dom.js';
import { t, fdate, ftime, weekdayNames, monthName } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import { draggable } from '../ui/drag.js';
import { layoutColumns, layoutLanes } from './layout.js';
import { chip, paint, eventClasses, eventTitle, markers, decorateDay, dayBadges, schoolHint } from './common.js';

const SNAP = 15;
let scrollMemo = null;

function hourPx(root) {
  return parseFloat(getComputedStyle(root).getPropertyValue('--hour')) || 48;
}

export function makeTimeGrid(days) {
  const id = days === 1 ? 'day' : 'week';
  return {
    id,
    range(date, prefs) {
      const from = days === 1 ? date : D.startOfWeek(date, D.weekStartOf(prefs));
      return { from, to: D.addDays(from, days) };
    },
    step(date, dir) {
      return D.addDays(date, dir * days);
    },
    title(date, prefs) {
      if (days === 1) {
        return { main: fdate(date, { weekday: 'long', day: 'numeric', month: 'long' }), sub: String(D.year(date)) + ' · ' + t('view.week_no', D.isoWeek(date)) };
      }
      const { from, to } = this.range(date, prefs);
      const last = D.addDays(to, -1);
      const m1 = D.month(from); const m2 = D.month(last);
      const main = m1 === m2 ? monthName(m1) : monthName(m1, 'short') + ' – ' + monthName(m2, 'short');
      return { main, sub: String(D.year(last)) + ' · ' + t('view.week_no', D.isoWeek(from)) };
    },
    render(ctx) {
      return renderGrid(ctx, days);
    },
  };
}

function renderGrid({ from, to, events, todayKey, prefs }, days) {
  const keys = D.range(from, to);
  const names = weekdayNames(days === 1 ? 'long' : 'short');
  const root = h('div.tg', { class: days === 1 ? 'tg--day' : 'tg--week', style: { '--days': days } });

  // Header with the days.
  const head = h('div.tg-head', h('div.tg-corner', days === 7 ? h('span.week-no', t('view.week_short', D.isoWeek(from))) : null));
  for (const key of keys) {
    const wd = D.weekday(key);
    const cell = h('button.tg-dayhead', {
      type: 'button',
      onclick: () => emit('nav:go', { view: 'day', date: key }),
      'aria-label': fdate(key, { weekday: 'long', day: 'numeric', month: 'long' }),
    });
    const info = decorateDay(cell, key, { todayKey, weekend: wd >= 6 });
    cell.append(
      h('span.tg-wd', names[wd - 1]),
      h('span.tg-dn', String(D.day(key))),
      h('span.tg-badges', dayBadges(info, { compact: days === 7 })));
    const school = schoolHint(info);
    if (school) cell.title = school;
    head.append(cell);
  }

  // Split events: all day row (all day and 24 h or longer) and timed segments.
  const bars = [];
  const segs = new Map(keys.map((k) => [k, []]));
  for (const ev of events) {
    const span = D.eventDays(ev);
    const long = !ev.allDay && D.diffMinutes(ev.start, ev.end) >= 1440;
    if (ev.allDay || long) {
      const s = Math.max(0, D.diffDays(from, span.first));
      const e = Math.min(days - 1, D.diffDays(from, span.last));
      if (e >= 0 && s < days) bars.push({ ev, startCol: s, endCol: e, cutL: span.first < from, cutR: span.last >= to });
      continue;
    }
    for (let k = span.first; k <= span.last; k = D.addDays(k, 1)) {
      if (!segs.has(k)) continue;
      const top = k === ev.start.slice(0, 10) ? D.minutesOf(ev.start) : 0;
      const bottom = k === ev.end.slice(0, 10) ? D.minutesOf(ev.end) : 1440;
      if (bottom <= top && !(bottom === top && k === ev.start.slice(0, 10))) continue;
      segs.get(k).push({ ev, top, bottom: Math.max(bottom, top), first: k === ev.start.slice(0, 10), last: k === ev.end.slice(0, 10) });
    }
  }

  // All day row.
  const lanes = layoutLanes(bars);
  const allday = h('div.tg-allday', { style: { '--lanes': Math.max(1, lanes) } },
    h('div.tg-allday-label', t('event.all_day_short')));
  const lane = h('div.tg-allday-lane');
  for (const b of bars) {
    const el = chip(b.ev, { showTime: false });
    el.classList.add('bar');
    if (b.cutL) el.classList.add('cut-l');
    if (b.cutR) el.classList.add('cut-r');
    el.style.setProperty('grid-column', `${b.startCol + 1} / ${b.endCol + 2}`);
    el.style.setProperty('grid-row', String(b.lane + 1));
    if (!b.ev.readonly && !b.ev.pending) enableBarDrag(el, b, lane, days, from);
    lane.append(el);
  }
  lane.addEventListener('click', (e) => {
    if (e.target !== lane) return;
    const col = colAt(lane, e.clientX, days);
    const key = D.addDays(from, col);
    emit('event:new', { start: key, end: D.addDays(key, 1), allDay: true });
  });
  allday.append(lane);

  // Time grid body.
  const scroller = h('div.tg-scroll', { dataset: { scroll: '1' } });
  const body = h('div.tg-body');
  const hours = h('div.tg-hours', { 'aria-hidden': 'true' });
  for (let i = 1; i < 24; i++) hours.append(h('span.tg-hour', { style: { '--h': i } }, ftime(`2000-01-01T${String(i).padStart(2, '0')}:00`)));
  const cols = h('div.tg-cols');
  for (const key of keys) {
    const col = h('div.tg-col', { dataset: { day: key } });
    decorateDay(col, key, { todayKey, weekend: D.weekday(key) >= 6 });
    for (const s of layoutColumns(segs.get(key))) col.append(eventBlock(s, root));
    if (key === todayKey) col.append(h('div.tg-now', { 'aria-hidden': 'true' }));
    cols.append(col);
  }
  enableCreate(cols, root, prefs);
  body.append(hours, cols);
  scroller.append(body);
  root.append(head, allday, scroller);

  const placeNow = () => {
    const now = root.querySelector('.tg-now');
    if (now) now.style.setProperty('--top', D.minutesOf(D.nowWall(prefs.timezone)));
  };
  placeNow();
  root.tick = placeNow;
  root.afterMount = () => {
    const px = hourPx(root);
    if (scrollMemo !== null) {
      scroller.scrollTop = scrollMemo;
    } else {
      const showNow = keys.includes(todayKey);
      const minutes = showNow ? Math.max(0, D.minutesOf(D.nowWall(prefs.timezone)) - 90) : (Number(prefs.day_start) || 7) * 60;
      scroller.scrollTop = Math.max(0, (minutes / 60) * px - 12); // keep the hour label readable
    }
    scroller.addEventListener('scroll', () => { scrollMemo = scroller.scrollTop; }, { passive: true });
  };
  return root;
}

function eventBlock(s, root) {
  const { ev } = s;
  const el = h('button.tg-ev', {
    type: 'button',
    class: [...eventClasses(ev), s.bottom - s.top <= 35 ? 'is-short' : '', s.first ? '' : 'cut-top', s.last ? '' : 'cut-bottom'],
    dataset: { id: ev.id },
    style: { '--top': s.top, '--len': Math.max(s.bottom - s.top, 20), '--col': s.col, '--cols': s.cols, '--span': s.span },
    onclick: (e) => { e.stopPropagation(); emit('event:open', { ev, anchor: el }); },
  },
  h('span.tg-ev-title', eventTitle(ev), markers(ev)),
  h('span.tg-ev-time', ftime(ev.start) + '–' + ftime(ev.end)),
  ev.location ? h('span.tg-ev-loc', ev.location) : null);
  paint(el, ev);
  if (!ev.readonly && !ev.pending && s.first && s.last) {
    const handle = h('span.tg-resize', { 'aria-hidden': 'true' });
    el.append(handle);
    enableMove(el, s, root);
    enableResize(handle, el, s, root);
  }
  return el;
}

function colAt(container, clientX, n) {
  const r = container.getBoundingClientRect();
  return Math.max(0, Math.min(n - 1, Math.floor(((clientX - r.left) / r.width) * n)));
}

function minutesAt(root, clientY) {
  const body = root.querySelector('.tg-body');
  const r = body.getBoundingClientRect();
  return Math.max(0, Math.min(1440, ((clientY - r.top) / hourPx(root)) * 60));
}

function autoScroll(root, clientY) {
  const sc = root.querySelector('.tg-scroll');
  const r = sc.getBoundingClientRect();
  if (clientY < r.top + 40) sc.scrollTop -= 12;
  else if (clientY > r.bottom - 40) sc.scrollTop += 12;
}

function enableMove(el, s, root) {
  draggable(el, {
    start(down) {
      const cols = root.querySelector('.tg-cols');
      el.classList.add('is-moving');
      return { cols, n: cols.children.length, grab: minutesAt(root, down.clientY) - s.top, len: D.diffMinutes(s.ev.start, s.ev.end), day: s.ev.start.slice(0, 10), top: s.top };
    },
    move(ctx, e) {
      autoScroll(root, e.clientY);
      const top = Math.max(0, Math.min(1440 - SNAP, D.snap(minutesAt(root, e.clientY) - ctx.grab, SNAP)));
      const col = ctx.cols.children[colAt(ctx.cols, e.clientX, ctx.n)];
      if (el.parentElement !== col) col.append(el);
      el.style.setProperty('--top', top);
      el.style.setProperty('--col', 0);
      el.style.setProperty('--span', el.style.getPropertyValue('--cols'));
      ctx.top = top;
      ctx.day = col.dataset.day;
      el.querySelector('.tg-ev-time').textContent = ftime(D.wallAt(ctx.day, top)) + '–' + ftime(D.wallAt(ctx.day, top + ctx.len));
    },
    end(ctx, e, moved, cancelled) {
      el.classList.remove('is-moving');
      const start = D.wallAt(ctx.day, ctx.top);
      if (cancelled || start === s.ev.start) { emit('events:changed'); return; }
      emit('event:move', { ev: s.ev, start, end: D.addMinutes(start, ctx.len), allDay: false });
    },
  });
}

function enableResize(handle, el, s, root) {
  draggable(handle, {
    start(down) {
      down.stopPropagation();
      el.classList.add('is-moving');
      return { bottom: s.bottom };
    },
    move(ctx, e) {
      autoScroll(root, e.clientY);
      ctx.bottom = Math.max(s.top + SNAP, Math.min(1440, D.snap(minutesAt(root, e.clientY), SNAP)));
      el.style.setProperty('--len', ctx.bottom - s.top);
      el.querySelector('.tg-ev-time').textContent = ftime(s.ev.start) + '–' + ftime(D.wallAt(s.ev.start.slice(0, 10), ctx.bottom));
    },
    end(ctx, e, moved, cancelled) {
      el.classList.remove('is-moving');
      const end = D.wallAt(s.ev.start.slice(0, 10), ctx.bottom);
      if (cancelled || end === s.ev.end) { emit('events:changed'); return; }
      emit('event:move', { ev: s.ev, start: s.ev.start, end, allDay: false });
    },
  });
  // The handle starts its own drag; keep it from also starting a move.
  handle.addEventListener('pointerdown', (e) => e.stopPropagation());
}

function enableBarDrag(el, b, lane, days, from) {
  draggable(el, {
    start(down) {
      el.classList.add('is-moving');
      return { grabCol: colAt(lane, down.clientX, days), shift: 0 };
    },
    move(ctx, e) {
      ctx.shift = colAt(lane, e.clientX, days) - ctx.grabCol;
      el.style.setProperty('grid-column', `${b.startCol + ctx.shift + 1} / ${b.endCol + ctx.shift + 2}`);
    },
    end(ctx, e, moved, cancelled) {
      el.classList.remove('is-moving');
      if (cancelled || ctx.shift === 0) { emit('events:changed'); return; }
      const ev = b.ev;
      if (ev.allDay) {
        emit('event:move', { ev, start: D.addDays(ev.start, ctx.shift), end: D.addDays(ev.end, ctx.shift), allDay: true });
      } else {
        emit('event:move', { ev, start: D.addMinutes(ev.start, ctx.shift * 1440), end: D.addMinutes(ev.end, ctx.shift * 1440), allDay: false });
      }
    },
  });
}

/** Click on free space: new event there. Drag on free space: new event over the dragged range. */
function enableCreate(cols, root, prefs) {
  const dur = Number(prefs.default_duration) || 60;
  cols.addEventListener('click', (e) => {
    const col = e.target.closest('.tg-col');
    if (!col || e.target !== col) return;
    const top = Math.floor(minutesAt(root, e.clientY) / 30) * 30;
    const start = D.wallAt(col.dataset.day, top);
    emit('event:new', { start, end: D.addMinutes(start, dur), allDay: false });
  });
  draggable(cols, {
    start(down) {
      const col = down.target.closest('.tg-col');
      if (!col || down.target !== col) return false;
      const a = D.snap(minutesAt(root, down.clientY), SNAP);
      const ghost = h('div.tg-ev.tg-ghost', { style: { '--top': a, '--len': SNAP, '--col': 0, '--cols': 1, '--span': 1 } }, h('span.tg-ev-time'));
      col.append(ghost);
      return { col, a, b: a + SNAP, ghost };
    },
    move(ctx, e) {
      autoScroll(root, e.clientY);
      const m = D.snap(minutesAt(root, e.clientY), SNAP);
      const top = Math.min(ctx.a, m);
      const bottom = Math.max(ctx.a + SNAP, m, top + SNAP);
      ctx.top = top; ctx.b = bottom;
      ctx.ghost.style.setProperty('--top', top);
      ctx.ghost.style.setProperty('--len', bottom - top);
      ctx.ghost.firstChild.textContent = ftime(D.wallAt(ctx.col.dataset.day, top)) + '–' + ftime(D.wallAt(ctx.col.dataset.day, bottom));
    },
    end(ctx, e, moved, cancelled) {
      ctx.ghost.remove();
      if (cancelled) return;
      const day = ctx.col.dataset.day;
      emit('event:new', { start: D.wallAt(day, ctx.top ?? ctx.a), end: D.wallAt(day, ctx.b), allDay: false });
    },
  });
}

export const dayView = makeTimeGrid(1);
export const weekView = makeTimeGrid(7);
