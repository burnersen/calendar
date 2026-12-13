// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Month view for phones, made to feel like a native calendar app:
// - on top a compact grid (week numbers, dots for events). Swipe it left
//   and right to go through the months; it follows the finger.
// - below an agenda that scrolls without end into the future and the
//   past, month after month, loading as it goes.
// Both stay in step: scrolling the list moves the mark and the month of
// the grid, tapping a day scrolls the list there. Pull the grid up to fold
// it to one week (then swiping goes week by week), down to unfold it, and
// down once more to refresh.

import { h, icon, fill, reducedMotion } from '../core/dom.js';
import { t, fdate, ftime, weekdayNames, monthName } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import * as events from '../data/events.js';
import * as extras from '../data/extras.js';
import { dayInfo } from '../data/extras.js';
import { syncNow } from '../data/sync.js';
import { haptic } from '../core/haptics.js';
import { pullIndicator, THRESHOLD } from '../ui/pull.js';
import { decorateDay, eventTitle, paint, eventClasses, markers, schoolHint, schoolStart } from './common.js';

const FOLD_KEY = 'cal.pm.folded';
const MAX_DOTS = 4;
const ROW = 40;
const EDGE = 1800; // px before the end of the list where the next month loads

// The glide after letting go: starts at the finger's speed and eases out
// long and soft, like a native pager (not a fixed quick snap).
const GLIDE = 'cubic-bezier(.22, .9, .3, 1)';
const SPRING_BACK = 'cubic-bezier(.3, 1.25, .5, 1)';
function glideTime(rest, v) {
  const speed = Math.abs(v); // px per ms when the finger let go
  const t1 = speed > 0.2 ? (rest / speed) * 2.2 : 420;
  return Math.round(Math.min(480, Math.max(300, t1)));
}

let folded = localStorage.getItem(FOLD_KEY) === '1';

export function renderPhoneMonth(ctx) {
  const { prefs } = ctx;
  const ws = D.weekStartOf(prefs);
  let todayKey = ctx.todayKey;
  let selected = ctx.date >= ctx.from && ctx.date < ctx.to ? ctx.date : D.startOfMonth(ctx.date);

  // ---- structure
  const root = h('div.pm', { dataset: { ownSwipe: '1', ownPull: '1', layout: 'phone' } });
  const names = weekdayNames('short');
  const head = h('div.pm-head', h('span.pm-kw', t('view.week_short_label')));
  for (let i = 0; i < 7; i++) {
    const wd = ((ws - 1 + i) % 7) + 1;
    head.append(h('span.pm-wd', { class: wd >= 6 ? 'is-weekend' : '' }, names[wd - 1]));
  }
  const track = h('div.pm-track');
  const cal = h('div.pm-cal', track);
  const handle = h('button.pm-handle', { type: 'button', onclick: () => setFolded(!folded) }, h('span'));
  const top = h('div.pm-top', head, cal, handle);
  const list = h('div.pm-list', { dataset: { scroll: '1' } });
  root.classList.toggle('is-folded', folded);
  root.append(top, list);
  const ptr = pullIndicator(root);

  // ---- grid: three panes (before, shown, after), the shown one in the middle
  const unitStart = (key) => (folded ? D.startOfWeek(key, ws) : D.startOfMonth(key));
  const neighbour = (a, dir) => (folded ? D.addDays(a, 7 * dir) : D.addMonths(a, dir));
  let anchor = unitStart(selected);
  let panes = [];

  function paneRange(a) {
    if (folded) return { from: a, to: D.addDays(a, 7) };
    // Always six weeks, so the grid keeps its height while swiping.
    const from = D.startOfWeek(a, ws);
    return { from, to: D.addDays(from, 42) };
  }

  function buildPane(a, evs = null) {
    const { from, to } = paneRange(a);
    const pane = h('div.pm-grid', { dataset: { anchor: a } });
    const month = D.month(a);
    for (let w = from; w < to; w = D.addDays(w, 7)) {
      const row = h('div.pm-week', { dataset: { week: w } });
      row.append(h('button.pm-wn', { type: 'button', onclick: () => emit('nav:go', { view: 'week', date: w }), 'aria-label': t('view.week_no', D.isoWeek(w)) }, String(D.isoWeek(w))));
      for (const key of D.range(w, D.addDays(w, 7))) {
        const cell = h('button.pm-day', {
          type: 'button',
          dataset: { day: key },
          class: !folded && D.month(key) !== month ? 'is-other' : '',
          'aria-label': fdate(key, { weekday: 'long', day: 'numeric', month: 'long' }),
          onclick: () => pick(key, { scroll: true, tap: true }),
        });
        cell.append(h('span.pm-dn', String(D.day(key))), h('span.pm-dots'));
        row.append(cell);
      }
      pane.append(row);
    }
    decoratePane(pane, evs);
    return pane;
  }

  /** Day colours and event dots; loads what is missing and paints again. */
  function decoratePane(pane, evs) {
    const { from, to } = paneRange(pane.dataset.anchor);
    const paint1 = (list1) => {
      const byDay = groupByDay(list1 || [], from, to);
      for (const cell of pane.querySelectorAll('.pm-day')) {
        const key = cell.dataset.day;
        const keep = ['pm-day', cell.classList.contains('is-other') ? 'is-other' : ''].filter(Boolean);
        cell.className = keep.join(' ');
        const info = decorateDay(cell, key, { todayKey, weekend: D.weekday(key) >= 6 });
        const school = schoolHint(info);
        cell.title = school || '';
        cell.lastChild.replaceWith(dots(byDay.get(key) || [], info));
      }
      if (pane === panes[1]) mark(selected);
    };
    if (evs) paint1(evs);
    Promise.all([extras.ensure(from, to), events.range(from, to)])
      .then(([, list1]) => { if (pane.isConnected) paint1(list1); })
      .catch(() => null);
  }

  function setPanes(cur, evs = null) {
    anchor = cur;
    panes = [buildPane(neighbour(cur, -1)), buildPane(cur, evs), buildPane(neighbour(cur, 1))];
    fill(track, ...panes);
    rest();
    sizeCal(false);
  }

  const width = () => cal.clientWidth || root.clientWidth || window.innerWidth;
  const rest = () => track.style.setProperty('transform', `translate3d(${-width()}px, 0, 0)`);
  function sizeCal(animate) {
    const hgt = panes[1] ? panes[1].childElementCount * ROW + 2 : ROW;
    cal.classList.toggle('is-sizing', animate && !reducedMotion());
    cal.style.setProperty('height', hgt + 'px');
  }

  let sliding = null;
  let pending = null;
  /** Ends a running slide at once (its end state applied). */
  function settle() {
    if (!pending) return;
    const done = pending;
    pending = null;
    sliding?.cancel();
    sliding = null;
    done();
  }

  /** Moves the grid one unit (month or week) in dir; from: where the finger left the track (px offset). */
  function slide(dir, from = 0, v = 0) {
    settle();
    const w = width();
    const next = neighbour(anchor, dir);
    const done = () => {
      if (dir > 0) { panes.shift().remove(); panes.push(buildPane(neighbour(next, 1))); track.append(panes[2]); }
      else { panes.pop().remove(); panes.unshift(buildPane(neighbour(next, -1))); track.prepend(panes[0]); }
      anchor = next;
      rest();
      sizeCal(true);
      mark(selected);
    };
    if (reducedMotion()) { done(); return; }
    pending = done;
    track.style.setProperty('transform', `translate3d(${-w - dir * w}px, 0, 0)`);
    const anim = track.animate([
      { transform: `translate3d(${-w + from}px, 0, 0)` },
      { transform: `translate3d(${-w - dir * w}px, 0, 0)` },
    ], { duration: glideTime(w - Math.abs(from), v), easing: GLIDE });
    sliding = anim;
    anim.finished.then(() => { if (pending === done) { pending = null; sliding = null; done(); } }, () => null);
  }

  /** Brings the grid to the unit of key: a slide for a neighbour, else at once. */
  function showUnit(key, animate = true) {
    settle();
    const a = unitStart(key);
    if (a === anchor) return;
    if (animate && a === neighbour(anchor, 1)) slide(1);
    else if (animate && a === neighbour(anchor, -1)) slide(-1);
    else setPanes(a);
  }

  function mark(key) {
    for (const c of track.querySelectorAll('.pm-day.is-selected')) c.classList.remove('is-selected');
    for (const r of track.querySelectorAll('.pm-week.is-current')) r.classList.remove('is-current');
    const cell = panes[1]?.querySelector(`.pm-day[data-day="${key}"]`);
    cell?.classList.add('is-selected');
    cell?.parentElement.classList.add('is-current');
  }

  function setFolded(v) {
    if (v === folded) return;
    folded = v;
    localStorage.setItem(FOLD_KEY, v ? '1' : '0');
    root.classList.toggle('is-folded', v);
    handle.setAttribute('aria-label', t(v ? 'view.unfold' : 'view.fold'));
    haptic('light');
    setPanes(unitStart(selected));
    sizeCal(true);
  }
  handle.setAttribute('aria-label', t(folded ? 'view.unfold' : 'view.fold'));

  // ---- gestures on the grid: horizontal = months, vertical = fold / refresh
  let g = null;
  top.addEventListener('pointerdown', (e) => {
    if (e.button !== 0) return;
    g = { id: e.pointerId, x0: e.clientX, y0: e.clientY, axis: null, dx: 0, dy: 0, lx: e.clientX, lt: e.timeStamp, v: 0 };
  });
  top.addEventListener('pointermove', (e) => {
    if (!g || e.pointerId !== g.id) return;
    g.dx = e.clientX - g.x0;
    g.dy = e.clientY - g.y0;
    if (!g.axis) {
      if (Math.hypot(g.dx, g.dy) < 8) return;
      g.axis = Math.abs(g.dx) > Math.abs(g.dy) ? 'x' : 'y';
      top.setPointerCapture(e.pointerId);
      if (g.axis === 'x') settle();
    }
    const dt = Math.max(1, e.timeStamp - g.lt);
    g.v = (e.clientX - g.lx) / dt;
    g.lx = e.clientX;
    g.lt = e.timeStamp;
    if (g.axis === 'x') {
      dragX(g.dx);
    } else if (g.dy > 0 && !folded) {
      ptr.pull(g.dy * 0.8);
    }
  });
  const endGesture = (e, cancelled = false) => {
    if (!g || e.pointerId !== g.id) return;
    const { axis, dx, dy, v } = g;
    g = null;
    if (!axis) return;
    swallowClick();
    if (axis === 'x') { releaseX(dx, v, cancelled); return; }
    if (dy < -24) setFolded(true);
    else if (folded && dy > 24) setFolded(false);
    else if (!folded && dy > 0) ptr.release(dy * 0.8, () => syncNow({ force: true }));
  };
  top.addEventListener('pointerup', (e) => endGesture(e));
  top.addEventListener('pointercancel', (e) => endGesture(e, true));

  /** The grid follows a finger moving sideways (on the grid or in the list). */
  function dragX(dx) {
    track.style.setProperty('transform', `translate3d(${-width() + dx}px, 0, 0)`);
  }
  /** Finger lifted: on to the next month (far or fast enough) or back. */
  function releaseX(dx, v, cancelled = false) {
    const w = width();
    const go = !cancelled && (Math.abs(dx) > w * 0.22 || (Math.abs(v) > 0.35 && Math.abs(dx) > 24 && Math.sign(v) === Math.sign(dx)));
    if (go) {
      const dir = dx < 0 ? 1 : -1;
      haptic('select');
      slide(dir, dx, v);
      afterGridMove(dir);
    } else {
      track.animate([{ transform: `translate3d(${-w + dx}px, 0, 0)` }, { transform: `translate3d(${-w}px, 0, 0)` }], { duration: 340, easing: SPRING_BACK });
      rest();
    }
  }

  function swallowClick() {
    const stop = (c) => { c.stopPropagation(); c.preventDefault(); };
    window.addEventListener('click', stop, { capture: true, once: true });
    setTimeout(() => window.removeEventListener('click', stop, { capture: true }), 60);
  }

  /** After the grid moved by a swipe: pick a day there and bring the list along. */
  function afterGridMove(dir) {
    const a = neighbour(anchor, dir);
    let key;
    if (folded) key = D.addDays(selected, 7 * dir);
    else key = D.month(todayKey) === D.month(a) && D.year(todayKey) === D.year(a) ? todayKey : a;
    pick(key, { scroll: true, fromGrid: true });
  }

  // ---- the endless list
  let listFrom = D.addMonths(D.startOfMonth(selected), -1);
  let listTo = D.addMonths(D.startOfMonth(selected), 2);
  const blocks = new Map(); // month start -> element
  let sections = []; // day sections in order, for fast lookups while scrolling
  let loadingUp = false;
  let loadingDown = false;
  let syncing = false;
  const extraDays = new Set(); // days shown although empty (picked ones)

  async function monthData(m) {
    const to = D.addMonths(m, 1);
    await extras.ensure(m, to);
    return events.range(m, to);
  }

  function monthBlock(m, evs) {
    const to = D.addMonths(m, 1);
    const block = h('div.pm-month', { dataset: { month: m } },
      h('div.pm-month-head', h('span', monthName(D.month(m))), ' ', h('span.pm-month-year', String(D.year(m)))));
    const byDay = groupByDay(evs, m, to);
    let count = 0;
    for (const key of D.range(m, to)) {
      const dayEvs = byDay.get(key) || [];
      const info = dayInfo(key);
      const school = schoolStart(key, info);
      const special = info.holiday || info.birthdays.length || info.bridge || school;
      if (!dayEvs.length && !special && key !== todayKey && !extraDays.has(key)) continue;
      block.append(daySection(key, dayEvs, info, todayKey, school));
      count++;
    }
    if (!count) block.append(h('p.pm-month-empty', t('view.month_free')));
    return block;
  }

  function indexSections() {
    sections = [...list.querySelectorAll('.pm-sec')];
  }

  /** Runs change() and keeps what is at the top of the list where it was. */
  function keepPosition(change) {
    const st = list.scrollTop;
    const sec = sectionAtTop();
    const day = sec?.dataset.day;
    const block = [...list.children].find((b) => b.offsetTop + b.offsetHeight > st);
    const month = block?.dataset.month;
    const secOff = sec ? sec.offsetTop - st : 0;
    const blockOff = block ? block.offsetTop - st : 0;
    change();
    indexSections();
    const again = day ? list.querySelector(`.pm-sec[data-day="${day}"]`) : null;
    if (again) { list.scrollTop = again.offsetTop - secOff; return; }
    const b2 = month ? list.querySelector(`.pm-month[data-month="${month}"]`) : null;
    if (b2) list.scrollTop = b2.offsetTop - blockOff;
  }

  async function renderListInitial() {
    const ms = [];
    for (let m = listFrom; m < listTo; m = D.addMonths(m, 1)) ms.push(m);
    const data = await Promise.all(ms.map(monthData));
    fill(list);
    blocks.clear();
    ms.forEach((m, i) => { const b = monthBlock(m, data[i]); blocks.set(m, b); list.append(b); });
    indexSections();
  }

  async function prependMonth() {
    if (loadingUp) return;
    loadingUp = true;
    try {
      const m = D.addMonths(listFrom, -1);
      const b = monthBlock(m, await monthData(m));
      keepPosition(() => { list.prepend(b); blocks.set(m, b); });
      listFrom = m;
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
      list.append(b);
      blocks.set(m, b);
      listTo = D.addMonths(m, 1);
      indexSections();
    } finally {
      loadingDown = false;
    }
  }

  async function cover(key) {
    while (key < listFrom) await prependMonth();
    while (key >= listTo) await appendMonth();
  }

  /** Redraws the loaded months with fresh data, keeping the place. */
  async function refreshList() {
    const ms = [...blocks.keys()].sort();
    const data = await Promise.all(ms.map(monthData));
    keepPosition(() => {
      ms.forEach((m, i) => {
        const b = monthBlock(m, data[i]);
        blocks.get(m)?.replaceWith(b);
        blocks.set(m, b);
      });
    });
  }

  /** Height of the sticky month title over the list. */
  const headH = () => list.querySelector('.pm-month-head')?.offsetHeight || 0;

  function sectionAtTop() {
    const y = list.scrollTop + headH() + 6;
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

  function ensureSection(key) {
    if (list.querySelector(`.pm-sec[data-day="${key}"]`)) return;
    extraDays.add(key);
    const m = D.startOfMonth(key);
    const block = blocks.get(m);
    if (!block) return;
    const sec = daySection(key, [], dayInfo(key), todayKey);
    const after = [...block.querySelectorAll('.pm-sec')].find((s) => s.dataset.day > key);
    block.querySelector('.pm-month-empty')?.remove();
    if (after) block.insertBefore(sec, after); else block.append(sec);
    indexSections();
  }

  function scrollToDay(key, smooth) {
    const sec = list.querySelector(`.pm-sec[data-day="${key}"]`);
    if (!sec) return;
    const target = Math.max(0, sec.offsetTop - headH() - 2);
    syncing = true;
    const far = Math.abs(target - list.scrollTop) > list.clientHeight * 3;
    list.scrollTo({ top: target, behavior: smooth && !far && !reducedMotion() ? 'smooth' : 'auto' });
    const release = () => { if (!syncing) return; syncing = false; list.dispatchEvent(new Event('scroll')); };
    if ('onscrollend' in list) {
      list.addEventListener('scrollend', release, { once: true });
      setTimeout(release, 900);
    } else {
      setTimeout(release, smooth ? 650 : 50);
    }
  }

  let pickSeq = 0;
  /** Selects a day: marks it, moves the grid there, scrolls the list to it. */
  async function pick(key, { scroll = false, tap = false, fromGrid = false } = {}) {
    const seq = ++pickSeq;
    selected = key;
    if (tap) haptic('light');
    if (!fromGrid) showUnit(key);
    mark(key);
    emit('nav:select', key);
    if (!scroll) return;
    await cover(key);
    if (seq !== pickSeq) return;
    ensureSection(key);
    scrollToDay(key, true);
  }

  // While scrolling, the day at the top is the selected one.
  let frame = 0;
  list.addEventListener('scroll', () => {
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      // Not while a jump scrolls: loading moves the content under it.
      if (syncing) return;
      if (list.scrollTop < EDGE) prependMonth();
      if (list.scrollHeight - list.scrollTop - list.clientHeight < EDGE) appendMonth();
      const sec = sectionAtTop();
      const key = sec?.dataset.day;
      if (key && key !== selected) {
        selected = key;
        showUnit(key);
        mark(key);
        emit('nav:select', key);
      }
    });
  }, { passive: true });

  // A sideways swipe in the list moves the grid along with the finger too.
  let lx = null;
  list.addEventListener('touchstart', (e) => {
    lx = e.touches.length === 1 && !document.documentElement.classList.contains('is-dragging')
      ? { x: e.touches[0].clientX, y: e.touches[0].clientY, axis: null, dx: 0, v: 0, lastX: e.touches[0].clientX, lastT: e.timeStamp } : null;
  }, { passive: true });
  list.addEventListener('touchmove', (e) => {
    if (!lx) return;
    const t1 = e.touches[0];
    const mx = t1.clientX - lx.x;
    const my = t1.clientY - lx.y;
    if (!lx.axis) {
      if (Math.hypot(mx, my) < 10) return;
      lx.axis = Math.abs(mx) > Math.abs(my) * 1.2 ? 'x' : 'y';
      if (lx.axis === 'y') { lx = null; return; }
      settle();
    }
    e.preventDefault();
    lx.v = (t1.clientX - lx.lastX) / Math.max(1, e.timeStamp - lx.lastT);
    lx.lastX = t1.clientX;
    lx.lastT = e.timeStamp;
    lx.dx = mx;
    dragX(mx);
  }, { passive: false });
  const listEnd = (cancelled) => {
    if (lx?.axis === 'x') { swallowClick(); releaseX(lx.dx, lx.v, cancelled); }
    lx = null;
  };
  list.addEventListener('touchend', () => listEnd(false));
  list.addEventListener('touchcancel', () => listEnd(true));

  // ---- start
  setPanes(anchor, ctx.events);
  const ready = renderListInitial();

  root.afterMount = () => {
    rest();
    sizeCal(false);
    ready.then(() => {
      ensureSection(selected);
      const sec = list.querySelector(`.pm-sec[data-day="${selected}"]`);
      if (sec) { syncing = true; list.scrollTop = Math.max(0, sec.offsetTop - headH() - 2); requestAnimationFrame(() => { syncing = false; }); }
    });
  };
  /** New data (sync, a change): redraw in place, keep the place. */
  root.update = (next) => {
    todayKey = next.todayKey;
    for (const p of panes) decoratePane(p, null);
    if (next.date !== selected && !(next.date >= D.startOfMonth(selected) && next.date < D.addMonths(D.startOfMonth(selected), 1))) {
      pick(next.date, { scroll: true });
    }
    return ready.then(refreshList);
  };
  /** "Today" and jumps from elsewhere: move without turning the page. */
  root.jumpTo = (date) => {
    pick(date, { scroll: true });
    return true;
  };
  /** Previous / next (keys, buttons): a month (or week when folded). */
  root.navigate = (dir) => {
    haptic('select');
    slide(dir);
    afterGridMove(dir);
    return true;
  };
  const onResize = () => { if (!root.isConnected) { window.removeEventListener('resize', onResize); return; } rest(); };
  window.addEventListener('resize', onResize);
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

function daySection(key, evs, info, todayKey, school = '') {
  const sec = h('section.pm-sec', { dataset: { day: key }, class: [key === todayKey ? 'is-today' : '', key < todayKey ? 'is-past' : ''] });
  sec.append(h('button.pm-sec-head', { type: 'button', onclick: () => emit('nav:go', { view: 'day', date: key }) },
    h('strong', dayLabel(key, todayKey)), ' ', h('span', fdate(key, { day: '2-digit', month: '2-digit', year: '2-digit' }))));

  const pills = h('div.pm-pills');
  if (info.holiday) pills.append(h('span.pm-pill.pm-pill--holiday', info.holiday));
  if (school) pills.append(h('span.pm-pill.pm-pill--school', icon('sun'), t('day.school_starts', school)));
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
