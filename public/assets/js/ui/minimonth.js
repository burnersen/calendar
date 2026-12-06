// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The small month in the sidebar for quick jumps.

import { h, icon } from '../core/dom.js';
import { t, fdate, weekdayNames, monthName } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import { decorateDay } from '../views/common.js';

export function miniMonth(host, { shown, selected, todayKey, weekStart, rangeFrom, rangeTo }) {
  const names = weekdayNames('narrow');
  const first = D.startOfMonth(shown);
  const grid = h('div.mm-grid');
  for (let i = 0; i < 7; i++) grid.append(h('span.mm-wd', names[(weekStart - 1 + i) % 7]));
  let k = D.startOfWeek(first, weekStart);
  for (let i = 0; i < 42; i++, k = D.addDays(k, 1)) {
    const key = k;
    const b = h('button.mm-day', {
      type: 'button',
      class: [key.slice(0, 7) !== first.slice(0, 7) ? 'is-other' : '', key === selected ? 'is-selected' : '', rangeFrom <= key && key < rangeTo ? 'in-range' : ''],
      'aria-label': fdate(key, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
      onclick: () => emit('nav:go', { date: key }),
    }, String(D.day(key)));
    decorateDay(b, key, { todayKey, weekend: D.weekday(key) >= 6 });
    grid.append(b);
  }
  host.replaceChildren(
    h('div.mm-head',
      h('button.icon-btn', { type: 'button', 'aria-label': t('nav.prev_month'), onclick: () => miniMonth(host, { shown: D.addMonths(first, -1), selected, todayKey, weekStart, rangeFrom, rangeTo }) }, icon('chevron-left')),
      h('span.mm-title', monthName(D.month(first)) + ' ' + D.year(first)),
      h('button.icon-btn', { type: 'button', 'aria-label': t('nav.next_month'), onclick: () => miniMonth(host, { shown: D.addMonths(first, 1), selected, todayKey, weekStart, rangeFrom, rangeTo }) }, icon('chevron-right'))),
    grid);
}
