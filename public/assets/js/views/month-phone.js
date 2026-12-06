// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Month view for phones: a compact grid on top (week numbers, dots for
// events) that stays put, and a scrolling agenda below. Tapping a day jumps
// the agenda there; scrolling the agenda moves the mark in the grid. The
// handle folds the grid down to the selected week.

import { h, icon, fill } from '../core/dom.js';
import { t, fdate, ftime, weekdayNames } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import { dayInfo } from '../data/extras.js';
import { decorateDay, eventTitle, paint, eventClasses, markers, schoolHint } from './common.js';

const FOLD_KEY = 'cal.pm.folded';
const MAX_DOTS = 4;

let folded = localStorage.getItem(FOLD_KEY) === '1';

export function renderPhoneMonth({ date, from, to, events, todayKey, prefs }) {
  const ws = D.weekStartOf(prefs);
  const names = weekdayNames('short');
  const month = D.month(date);
  const byDay = groupByDay(events, from, to);
  let selected = date >= from && date < to ? date : D.startOfMonth(date);

  const root = h('div.pm', { class: folded ? 'is-folded' : '' });
  const head = h('div.pm-head', h('span.pm-kw', t('view.week_short_label')));
  for (let i = 0; i < 7; i++) {
    const wd = ((ws - 1 + i) % 7) + 1;
    head.append(h('span.pm-wd', { class: wd >= 6 ? 'is-weekend' : '' }, names[wd - 1]));
  }

  const grid = h('div.pm-grid');
  for (let w = from; w < to; w = D.addDays(w, 7)) {
    const row = h('div.pm-week', { dataset: { week: w } });
    row.append(h('button.pm-wn', { type: 'button', onclick: () => emit('nav:go', { view: 'week', date: w }), 'aria-label': t('view.week_no', D.isoWeek(w)) }, String(D.isoWeek(w))));
    for (const key of D.range(w, D.addDays(w, 7))) {
      const cell = h('button.pm-day', {
        type: 'button',
        dataset: { day: key },
        class: D.month(key) !== month ? 'is-other' : '',
        'aria-label': fdate(key, { weekday: 'long', day: 'numeric', month: 'long' }),
        onclick: () => pick(key, true),
      });
      const info = decorateDay(cell, key, { todayKey, weekend: D.weekday(key) >= 6 });
      const school = schoolHint(info);
      if (school) cell.title = school;
      cell.append(h('span.pm-dn', String(D.day(key))), dots(byDay.get(key) || [], info));
      row.append(cell);
    }
    grid.append(row);
  }

  const handle = h('button.pm-handle', { type: 'button', 'aria-label': t(folded ? 'view.unfold' : 'view.fold'), onclick: () => setFolded(!folded) }, h('span'));
  foldBySwipe(handle);
  const list = h('div.pm-list', { dataset: { scroll: '1' } });
  root.append(h('div.pm-top', head, grid, handle), list);

  function setFolded(v) {
    folded = v;
    localStorage.setItem(FOLD_KEY, v ? '1' : '0');
    root.classList.toggle('is-folded', v);
    handle.setAttribute('aria-label', t(v ? 'view.unfold' : 'view.fold'));
  }

  function foldBySwipe(el) {
    let y0 = null;
    el.addEventListener('pointerdown', (e) => { y0 = e.clientY; });
    el.addEventListener('pointerup', (e) => {
      if (y0 === null) return;
      const dy = e.clientY - y0;
      y0 = null;
      if (Math.abs(dy) > 24) { setFolded(dy < 0); e.preventDefault(); }
    });
  }

  function mark(key) {
    for (const c of grid.querySelectorAll('.pm-day.is-selected')) c.classList.remove('is-selected');
    for (const r of grid.querySelectorAll('.pm-week.is-current')) r.classList.remove('is-current');
    const cell = grid.querySelector(`.pm-day[data-day="${key}"]`);
    cell?.classList.add('is-selected');
    cell?.parentElement.classList.add('is-current');
  }

  let syncing = false;
  function pick(key, jump) {
    selected = key;
    mark(key);
    emit('nav:select', key);
    if (!jump) return;
    if (!list.querySelector(`[data-day="${key}"]`)) renderList();
    const sec = list.querySelector(`[data-day="${key}"]`);
    if (sec) {
      syncing = true;
      list.scrollTo({ top: sec.offsetTop - list.offsetTop - 2, behavior: 'smooth' });
      setTimeout(() => { syncing = false; }, 600);
    }
  }

  function renderList() {
    fill(list);
    for (const key of D.range(from, to)) {
      const evs = byDay.get(key) || [];
      const info = dayInfo(key);
      const special = info.holiday || info.birthdays.length || info.bridge;
      if (!evs.length && !special && key !== todayKey && key !== selected) continue;
      list.append(daySection(key, evs, info, todayKey));
    }
    list.append(h('button.btn.btn--ghost.pm-next', { type: 'button', onclick: () => emit('nav:go', { view: 'month', date: D.addMonths(D.startOfMonth(date), 1) }) },
      t('view.next_month'), icon('chevron-right')));
  }

  // While scrolling, the first day at the top of the list is the selected one.
  list.addEventListener('scroll', () => {
    if (syncing) return;
    const top = list.getBoundingClientRect().top + 4;
    let current = null;
    for (const sec of list.querySelectorAll('.pm-sec')) {
      if (sec.getBoundingClientRect().bottom > top) { current = sec.dataset.day; break; }
    }
    if (current && current !== selected) { selected = current; mark(current); emit('nav:select', current); }
  }, { passive: true });

  renderList();
  mark(selected);
  root.afterMount = () => {
    const sec = list.querySelector(`[data-day="${selected}"]`);
    if (sec && selected !== D.startOfMonth(date)) list.scrollTop = sec.offsetTop - list.offsetTop - 2;
  };
  return root;
}

function groupByDay(events, from, to) {
  const byDay = new Map();
  for (const ev of events) {
    const s = D.eventDays(ev);
    for (let k = s.first < from ? from : s.first; k <= s.last && k < to; k = D.addDays(k, 1)) {
      if (!byDay.has(k)) byDay.set(k, []);
      byDay.get(k).push(ev);
    }
  }
  return byDay;
}

/** Up to four coloured dots, plus a cake for birthdays. */
function dots(evs, info) {
  const row = h('span.pm-dots');
  for (const ev of evs.slice(0, MAX_DOTS)) row.append(paint(h('i.pm-dot', { class: ev.allDay ? 'is-allday' : '' }), ev));
  if (info.birthdays.length) row.append(icon('cake', 'pm-cake'));
  return row;
}

function dayLabel(key, todayKey) {
  if (key === todayKey) return t('nav.today');
  if (key === D.addDays(todayKey, 1)) return t('view.tomorrow');
  if (key === D.addDays(todayKey, -1)) return t('view.yesterday');
  return fdate(key, { weekday: 'long' });
}

function daySection(key, evs, info, todayKey) {
  const sec = h('section.pm-sec', { dataset: { day: key }, class: [key === todayKey ? 'is-today' : '', key < todayKey ? 'is-past' : ''] });
  sec.append(h('button.pm-sec-head', { type: 'button', onclick: () => emit('nav:go', { view: 'day', date: key }) },
    h('strong', dayLabel(key, todayKey)), ' ', h('span', fdate(key, { day: '2-digit', month: '2-digit', year: '2-digit' }))));

  const pills = h('div.pm-pills');
  if (info.holiday) pills.append(h('span.pm-pill.pm-pill--holiday', info.holiday));
  for (const b of info.birthdays) pills.append(h('span.pm-pill.pm-pill--birthday', icon('cake'), b.age ? t('birthday.with_age', b.name, b.age) : t('birthday.plain', b.name)));
  if (info.bridge) pills.append(h('span.pm-pill.pm-pill--bridge', { title: t('day.bridge_hint') }, t('day.bridge')));
  const timed = [];
  for (const ev of evs) {
    const spansDays = !ev.allDay && (ev.start.slice(0, 10) !== key || ev.end.slice(0, 10) !== key) && !(ev.start.slice(0, 10) === key || ev.end.slice(0, 10) === key);
    if (ev.allDay || spansDays) {
      const p = h('button.pm-pill.pm-pill--event', { type: 'button', class: eventClasses(ev), onclick: () => emit('event:open', { ev, anchor: p }) }, eventTitle(ev), markers(ev));
      pills.append(paint(p, ev));
    } else {
      timed.push(ev);
    }
  }
  if (pills.childElementCount) sec.append(pills);

  for (const ev of timed) {
    const sameDay = ev.start.slice(0, 10) === key && ev.end.slice(0, 10) === key;
    const time = sameDay ? ftime(ev.start) + ' – ' + ftime(ev.end)
      : ev.start.slice(0, 10) === key ? ftime(ev.start) + ' →' : '→ ' + ftime(ev.end);
    const item = h('button.pm-item', { type: 'button', class: eventClasses(ev), onclick: () => emit('event:open', { ev, anchor: item }) },
      h('i.pm-item-dot'),
      h('span.pm-item-text',
        h('span.pm-item-time', time),
        h('span.pm-item-title', eventTitle(ev), markers(ev)),
        ev.location ? h('span.pm-item-loc', ev.location) : null));
    sec.append(paint(item, ev));
  }
  if (!evs.length && !pills.childElementCount) {
    sec.append(h('button.pm-empty', { type: 'button', onclick: () => emit('event:new', { start: key, end: D.addDays(key, 1), allDay: true, askTime: true }) },
      t(key === todayKey ? 'view.no_events_today' : 'view.day_free'), h('span', icon('plus'))));
  }
  return sec;
}
