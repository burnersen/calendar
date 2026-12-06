// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Agenda: the coming weeks as a list, grouped by day, with holidays and
// birthdays in between.

import { h, icon } from '../core/dom.js';
import { t, fdate, ftime } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import * as D from '../core/dates.js';
import { dayInfo } from '../data/extras.js';
import { eventTitle, paint, eventClasses, markers } from './common.js';

const DAYS = 42;

export const agendaView = {
  id: 'agenda',
  range(date) {
    return { from: date, to: D.addDays(date, DAYS) };
  },
  step(date, dir) {
    return D.addDays(date, dir * DAYS);
  },
  title(date) {
    const end = D.addDays(date, DAYS - 1);
    return { main: t('view.agenda'), sub: fdate(date, { day: 'numeric', month: 'short' }) + ' – ' + fdate(end, { day: 'numeric', month: 'short', year: 'numeric' }) };
  },
  render(ctx) {
    return renderAgenda(ctx);
  },
};

function renderAgenda({ from, to, events, todayKey }) {
  const root = h('div.ag', { dataset: { scroll: '1' } });
  const byDay = new Map();
  for (const ev of events) {
    const s = D.eventDays(ev);
    const first = s.first < from ? from : s.first;
    for (let k = first; k <= s.last && k < to; k = D.addDays(k, 1)) {
      if (!byDay.has(k)) byDay.set(k, []);
      byDay.get(k).push(ev);
    }
  }
  let shown = 0;
  for (const key of D.range(from, to)) {
    const evs = byDay.get(key) || [];
    const info = dayInfo(key);
    const special = info.holiday || info.birthdays.length;
    if (!evs.length && !special && key !== todayKey) continue;
    shown++;
    const day = h('section.ag-day', { class: [key === todayKey ? 'is-today' : '', D.weekday(key) >= 6 ? 'is-weekend' : ''] });
    day.append(h('button.ag-date', { type: 'button', onclick: () => emit('nav:go', { view: 'day', date: key }) },
      h('span.ag-dn', String(D.day(key))),
      h('span.ag-dl', h('strong', fdate(key, { weekday: 'long' })), h('small', fdate(key, { month: 'long', year: 'numeric' })))));
    const list = h('div.ag-list');
    if (info.holiday) list.append(h('div.ag-special.ag-special--holiday', icon('flag'), info.holiday));
    for (const b of info.birthdays) list.append(h('div.ag-special.ag-special--birthday', icon('cake'), b.age ? t('birthday.with_age', b.name, b.age) : t('birthday.plain', b.name)));
    if (!evs.length && !special) list.append(h('p.muted.ag-empty', t('view.no_events_today')));
    for (const ev of evs) {
      const time = ev.allDay ? t('event.all_day_short')
        : ev.start.slice(0, 10) === key ? ftime(ev.start) + (ev.end.slice(0, 10) === key ? '–' + ftime(ev.end) : ' →')
          : ev.end.slice(0, 10) === key ? '→ ' + ftime(ev.end) : t('event.all_day_short');
      const el = h('button.agenda-item', { type: 'button', class: eventClasses(ev), onclick: () => emit('event:open', { ev, anchor: el }) },
        h('span.agenda-time', time),
        h('span.agenda-dot'),
        h('span.agenda-text', h('span.agenda-title', eventTitle(ev), markers(ev)), ev.location ? h('span.agenda-loc', ev.location) : null));
      list.append(paint(el, ev));
    }
    day.append(list);
    root.append(day);
  }
  if (!shown) root.append(h('p.empty-state', t('view.no_events')));
  root.append(h('button.btn.btn--ghost.ag-more', { type: 'button', onclick: () => emit('nav:go', { view: 'agenda', date: to }) }, t('view.later'), icon('chevron-right')));
  return root;
}
