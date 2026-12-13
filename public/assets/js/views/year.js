// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Year view: twelve small months. Days with events get a dot, holidays,
// school holidays, bridge days and vacation are tinted.

import { h } from '../core/dom.js';
import { t, fdate, weekdayNames, monthName } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import { decorateDay } from './common.js';
import { color } from '../data/calendars.js';

export const yearView = {
  id: 'year',
  range(date) {
    const y = D.year(date);
    return { from: D.ymd(y, 1, 1), to: D.ymd(y + 1, 1, 1) };
  },
  step(date, dir) {
    return D.ymd(D.year(date) + dir, 1, 1);
  },
  title(date) {
    return { main: String(D.year(date)), sub: '' };
  },
  render(ctx) {
    return renderYear(ctx);
  },
};

function renderYear({ date, events, todayKey, prefs }) {
  const y = D.year(date);
  const ws = D.weekStartOf(prefs);
  const names = weekdayNames('narrow');
  // Per day: number of events, colours of the first three, vacation.
  const perDay = new Map();
  for (const ev of events) {
    const s = D.eventDays(ev);
    for (let k = s.first; k <= s.last; k = D.addDays(k, 1)) {
      if (!perDay.has(k)) perDay.set(k, { n: 0, colors: [], vacation: false });
      const d = perDay.get(k);
      d.n++;
      if (ev.vacation) d.vacation = true;
      if (d.colors.length < 3) d.colors.push(color(ev.calendar));
      if (k > D.ymd(y, 12, 31)) break;
    }
  }
  const root = h('div.yv');
  for (let m = 1; m <= 12; m++) {
    const first = D.ymd(y, m, 1);
    const box = h('section.yv-month', { class: todayKey.slice(0, 7) === first.slice(0, 7) ? 'is-current' : '' });
    box.append(h('button.yv-title', { type: 'button', onclick: () => emit('nav:go', { view: 'month', date: first }) }, monthName(m)));
    const grid = h('div.yv-grid');
    for (let i = 0; i < 7; i++) grid.append(h('span.yv-wd', names[(ws - 1 + i) % 7]));
    const start = D.startOfWeek(first, ws);
    const last = D.endOfMonth(first);
    for (let k = start; k <= last || D.weekday(k) !== ws; k = D.addDays(k, 1)) {
      if (k.slice(0, 7) !== first.slice(0, 7)) { grid.append(h('span.yv-pad')); continue; }
      const d = perDay.get(k);
      const cell = h('button.yv-day', {
        type: 'button',
        onclick: () => emit('nav:go', { view: 'day', date: k }),
        'aria-label': fdate(k, { weekday: 'long', day: 'numeric', month: 'long' }) + (d ? ' · ' + t('view.events_count', d.n) : ''),
      }, String(D.day(k)));
      const info = decorateDay(cell, k, { todayKey, weekend: D.weekday(k) >= 6 });
      const tips = [info.holiday, ...info.school, ...info.birthdays.map((b) => b.name)].filter(Boolean);
      if (tips.length) cell.title = tips.join(' · ');
      if (d) {
        cell.classList.add('has-events');
        if (d.vacation) cell.classList.add('is-vacation');
        cell.style.setProperty('--dot', d.colors[0]);
      }
      grid.append(cell);
    }
    box.append(grid);
    root.append(box);
  }
  return root;
}
