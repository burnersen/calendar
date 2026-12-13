// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Agenda: a list grouped by day, with holidays and birthdays in between,
// that scrolls without end into the future and the past, month after
// month, loading as it goes. The month at the top is the one in the title.
// A swipe to the left on an event deletes it (after asking).

import { h, icon, fill, isPhone, reducedMotion, afterScrollSettles } from '../core/dom.js';
import { t, fdate, ftime, monthName } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import * as events from '../data/events.js';
import * as extras from '../data/extras.js';
import { dayInfo } from '../data/extras.js';
import { swipeRow } from '../ui/swipedelete.js';
import { eventTitle, paint, eventClasses, markers, schoolStart } from './common.js';

const EDGE = 1800; // px before the end of the list where the next month loads

export const agendaView = {
  id: 'agenda',
  range(date) {
    const m = D.startOfMonth(date);
    return { from: m, to: D.addMonths(m, 1) };
  },
  step(date, dir) {
    return D.addMonths(D.startOfMonth(date), dir);
  },
  title(date) {
    return { main: monthName(D.month(date)), sub: String(D.year(date)) + ' · ' + t('view.agenda') };
  },
  render(ctx) {
    return renderAgenda(ctx);
  },
};

function renderAgenda(ctx) {
  let todayKey = ctx.todayKey;
  let selected = ctx.date;
  // The list scrolls by itself; no [data-scroll], so a swipe's neighbour
  // pages keep their own place instead of copying this one.
  const root = h('div.ag.ag--endless', { dataset: { ownScroll: '1', ownSwipe: '1', ownPull: '1', layout: isPhone() ? 'phone' : 'wide' } });

  // A year back from the start, so scrolling up rarely has to add above.
  let listFrom = D.addMonths(D.startOfMonth(selected), -12);
  let listTo = D.addMonths(D.startOfMonth(selected), 2);
  const blocks = new Map(); // month start -> element
  const drawn = new Map(); // month start -> events it was drawn with
  let drawnToday = ctx.todayKey;
  let sections = [];
  let loadingUp = false;
  let loadingDown = false;
  let syncing = false;
  let syncSeq = 0;

  async function monthData(m) {
    const to = D.addMonths(m, 1);
    await extras.ensure(m, to);
    return events.range(m, to);
  }

  function monthBlock(m, evs) {
    drawn.set(m, JSON.stringify(evs));
    const to = D.addMonths(m, 1);
    const block = h('div.ag-month', { dataset: { month: m } },
      h('div.ag-month-head', h('span', monthName(D.month(m))), ' ', h('span.ag-month-year', String(D.year(m)))));
    const byDay = new Map();
    for (const ev of evs) {
      const s = D.eventDays(ev);
      for (let k = s.first < m ? m : s.first; k <= s.last && k < to; k = D.addDays(k, 1)) {
        if (!byDay.has(k)) byDay.set(k, []);
        byDay.get(k).push(ev);
      }
    }
    let count = 0;
    for (const key of D.range(m, to)) {
      const dayEvs = byDay.get(key) || [];
      const info = dayInfo(key);
      const school = schoolStart(key, info);
      const special = info.holiday || info.birthdays.length || school;
      if (!dayEvs.length && !special && key !== todayKey && key !== selected) continue;
      block.append(daySection(key, dayEvs, info, school, todayKey));
      count++;
    }
    if (!count) block.append(h('p.ag-month-empty', t('view.month_free')));
    return block;
  }

  const indexSections = () => { sections = [...root.querySelectorAll('.ag-day')]; };
  const headH = () => root.querySelector('.ag-month-head')?.offsetHeight || 0;

  function sectionAtTop() {
    const y = root.scrollTop + headH() + 6;
    let lo = 0;
    let hi = sections.length - 1;
    let found = null;
    while (lo <= hi) {
      const mid = (lo + hi) >> 1;
      const s = sections[mid];
      if (s.offsetTop + s.offsetHeight > y) { found = s; hi = mid - 1; } else { lo = mid + 1; }
    }
    return found;
  }

  /** Runs change() and keeps what is at the top of the list where it was. */
  function keepPosition(change) {
    const st = root.scrollTop;
    const sec = sectionAtTop();
    const day = sec?.dataset.day;
    const block = [...root.children].find((b) => b.offsetTop + b.offsetHeight > st);
    const month = block?.dataset.month;
    const secOff = sec ? sec.offsetTop - st : 0;
    const blockOff = block ? block.offsetTop - st : 0;
    change();
    indexSections();
    const again = day ? root.querySelector(`.ag-day[data-day="${day}"]`) : null;
    if (again) { root.scrollTop = again.offsetTop - secOff; return; }
    const b2 = month ? root.querySelector(`.ag-month[data-month="${month}"]`) : null;
    if (b2) root.scrollTop = b2.offsetTop - blockOff;
  }

  async function renderInitial() {
    const ms = [];
    for (let m = listFrom; m < listTo; m = D.addMonths(m, 1)) ms.push(m);
    const data = await Promise.all(ms.map(monthData));
    fill(root);
    blocks.clear();
    ms.forEach((m, i) => { const b = monthBlock(m, data[i]); blocks.set(m, b); root.append(b); });
    indexSections();
  }

  /** Adds n months above, in one go (one position fix instead of n). */
  async function prependMonth(n = 1) {
    if (loadingUp) return;
    loadingUp = true;
    try {
      const ms = [];
      for (let i = n; i >= 1; i--) ms.push(D.addMonths(listFrom, -i));
      const data = await Promise.all(ms.map(monthData));
      const bs = ms.map((m, i) => monthBlock(m, data[i]));
      keepPosition(() => { root.prepend(...bs); ms.forEach((m, i) => blocks.set(m, bs[i])); });
      listFrom = ms[0];
    } finally {
      loadingUp = false;
    }
  }

  async function appendMonth() {
    if (loadingDown) return;
    loadingDown = true;
    try {
      const m = listTo;
      const b = monthBlock(m, await monthData(m));
      root.append(b);
      blocks.set(m, b);
      listTo = D.addMonths(m, 1);
      indexSections();
    } finally {
      loadingDown = false;
    }
  }

  async function refreshAll() {
    const ms = [...blocks.keys()].sort();
    const data = await Promise.all(ms.map(monthData));
    // Only months whose events changed are drawn again (no jumps while scrolling).
    const sigs = data.map((d) => JSON.stringify(d));
    const todo = ms.filter((m, i) => drawn.get(m) !== sigs[i] || todayKey !== drawnToday);
    drawnToday = todayKey;
    if (!todo.length) return;
    keepPosition(() => {
      ms.forEach((m, i) => {
        if (!todo.includes(m)) return;
        const b = monthBlock(m, data[i]);
        blocks.get(m)?.replaceWith(b);
        blocks.set(m, b);
      });
    });
  }

  /** Scrolls to key (a shown day, or the nearest one after it in its month). */
  async function scrollTo(key, smooth) {
    while (key < listFrom) await prependMonth();
    while (key >= listTo) await appendMonth();
    let sec = root.querySelector(`.ag-day[data-day="${key}"]`);
    if (!sec) {
      // Redraw that month with the day in it (shown even when empty).
      const m = D.startOfMonth(key);
      const b = monthBlock(m, await monthData(m));
      blocks.get(m)?.replaceWith(b);
      blocks.set(m, b);
      indexSections();
      sec = root.querySelector(`.ag-day[data-day="${key}"]`) || b;
    }
    const target = Math.max(0, sec.offsetTop - (sec.classList.contains('ag-month') ? 0 : headH()) - 2);
    syncing = true;
    const far = Math.abs(target - root.scrollTop) > root.clientHeight * 3;
    root.scrollTo({ top: target, behavior: smooth && !far && !reducedMotion() ? 'smooth' : 'auto' });
    const mine = ++syncSeq;
    afterScrollSettles(root, () => { if (mine !== syncSeq) return; syncing = false; root.dispatchEvent(new Event('scroll')); });
  }

  let frame = 0;
  let upTimer = 0;
  root.addEventListener('scroll', () => {
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      // Not while a jump scrolls: loading moves the content under it.
      if (syncing) return;
      // Above only once the list stands still: iPhones ignore position
      // fixes while the list still glides, and it would race off by years.
      clearTimeout(upTimer);
      if (root.scrollTop < EDGE) upTimer = setTimeout(() => { if (root.scrollTop < EDGE) afterScrollSettles(root, () => prependMonth(6)); }, 120);
      if (root.scrollHeight - root.scrollTop - root.clientHeight < EDGE) appendMonth();
      const key = sectionAtTop()?.dataset.day;
      if (key && key !== selected && root.classList.contains('view') && !root.classList.contains('is-neighbour')) {
        selected = key;
        emit('nav:select', key);
      }
    });
  }, { passive: true });

  const ready = renderInitial();
  root.afterMount = () => {
    ready.then(() => {
      const sec = root.querySelector(`.ag-day[data-day="${selected}"]`);
      if (!sec) return;
      syncing = true;
      root.scrollTop = Math.max(0, sec.offsetTop - headH() - 2);
      requestAnimationFrame(() => { syncing = false; });
    });
  };
  /** New data (sync, a change): redraw in place, keep the place. */
  root.update = (next) => {
    todayKey = next.todayKey;
    if (next.date !== selected) { selected = next.date; ready.then(() => scrollTo(next.date, true)); }
    return ready.then(refreshAll);
  };
  /** "Today" and jumps from elsewhere: scroll there instead of a new page. */
  root.jumpTo = (date) => {
    selected = date;
    ready.then(() => scrollTo(date, true));
    return true;
  };
  return root;
}

function daySection(key, evs, info, school, todayKey) {
  const day = h('section.ag-day', { dataset: { day: key }, class: [key === todayKey ? 'is-today' : '', key < todayKey ? 'is-past' : '', D.weekday(key) >= 6 ? 'is-weekend' : ''] });
  day.append(h('button.ag-date', { type: 'button', onclick: () => emit('nav:go', { view: 'day', date: key }) },
    h('span.ag-dn', String(D.day(key))),
    h('span.ag-dl', h('strong', key === todayKey ? t('nav.today') : fdate(key, { weekday: 'long' })), h('small', fdate(key, { weekday: key === todayKey ? 'long' : undefined, day: 'numeric', month: 'long', year: 'numeric' })))));
  const list = h('div.ag-list');
  if (info.holiday) list.append(h('div.ag-special.ag-special--holiday', icon('flag'), info.holiday));
  if (school) list.append(h('div.ag-special.ag-special--school', icon('sun'), t('day.school_starts', school)));
  for (const b of info.birthdays) list.append(h('div.ag-special.ag-special--birthday', icon('cake'), b.age ? t('birthday.with_age', b.name, b.age) : t('birthday.plain', b.name)));
  if (!evs.length && !info.holiday && !info.birthdays.length) {
    list.append(h('button.ag-empty', { type: 'button', onclick: () => emit('event:new', { start: key, end: D.addDays(key, 1), allDay: true, askTime: true }) },
      t(key === todayKey ? 'view.no_events_today' : 'view.day_free'), h('span', icon('plus'))));
  }
  for (const ev of evs) {
    const time = ev.allDay ? t('event.all_day_short')
      : ev.start.slice(0, 10) === key ? ftime(ev.start) + (ev.end.slice(0, 10) === key ? '–' + ftime(ev.end) : ' →')
        : ev.end.slice(0, 10) === key ? '→ ' + ftime(ev.end) : t('event.all_day_short');
    const el = h('button.agenda-item', { type: 'button', class: eventClasses(ev), onclick: () => emit('event:open', { ev, anchor: el }) },
      h('span.agenda-time', time),
      h('span.agenda-dot'),
      h('span.agenda-text', h('span.agenda-title', eventTitle(ev), markers(ev)), ev.location ? h('span.agenda-loc', ev.location) : null));
    list.append(swipeRow(paint(el, ev), ev));
  }
  day.append(list);
  return day;
}
