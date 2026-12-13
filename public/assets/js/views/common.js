// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Pieces every view uses: event chips, day decorations, labels.

import { h, icon, contrastOn } from '../core/dom.js';
import { t, ftime, fdate } from '../core/i18n.js';
import { emit } from '../core/bus.js';
import { color } from '../data/calendars.js';
import { dayInfo } from '../data/extras.js';
import { addDays } from '../core/dates.js';

export function eventTitle(ev) {
  return ev.title || t('event.untitled');
}

/** Sets the calendar colour as CSS custom properties on an element. */
export function paint(el, ev) {
  const c = ev.vacation ? 'var(--vacation)' : color(ev.calendar);
  el.style.setProperty('--ev', c);
  if (!ev.vacation) el.style.setProperty('--ev-ink', contrastOn(c));
  return el;
}

export function eventClasses(ev) {
  return [
    ev.allDay ? 'is-allday' : '',
    ev.busy === false ? 'is-free' : '',
    ev.status === 'CANCELLED' ? 'is-cancelled' : '',
    ev.status === 'TENTATIVE' ? 'is-tentative' : '',
    ev.pending ? 'is-pending' : '',
    ev.readonly ? 'is-readonly' : '',
    ev.vacation ? 'is-vacation' : '',
  ].filter(Boolean);
}

/** Small marker icons after a title: series, alarm, offline pending. */
export function markers(ev) {
  return [
    ev.recurring ? icon('repeat', 'ev-mark') : null,
    ev.pending ? icon('cloud-off', 'ev-mark') : null,
  ];
}

/** A one line chip (month view, all day row, agenda bits). */
export function chip(ev, { showTime = true, dayKey = null } = {}) {
  const timed = !ev.allDay && showTime && (!dayKey || ev.start.slice(0, 10) === dayKey);
  const el = h('button.chip', {
    type: 'button',
    class: eventClasses(ev),
    dataset: { id: ev.id },
    title: eventTitle(ev),
    onclick: (e) => { e.stopPropagation(); emit('event:open', { ev, anchor: el }); },
  },
  timed ? h('span.chip-time', ftime(ev.start)) : null,
  h('span.chip-title', eventTitle(ev)),
  markers(ev));
  return paint(el, ev);
}

/** Text for the time span of an event, e.g. "Mo., 5. Jan., 09:00–10:30". */
export function spanText(ev, { withDate = true } = {}) {
  const sd = ev.start.slice(0, 10);
  const lastAllDay = ev.allDay ? addDays(ev.end.slice(0, 10), -1) : ev.end.slice(0, 10);
  const dateFmt = { weekday: 'short', day: 'numeric', month: 'short' };
  if (ev.allDay) {
    if (lastAllDay <= sd) return withDate ? fdate(sd, { weekday: 'long', day: 'numeric', month: 'long' }) + ' · ' + t('event.all_day') : t('event.all_day');
    return fdate(sd, dateFmt) + ' – ' + fdate(lastAllDay, dateFmt);
  }
  if (sd === ev.end.slice(0, 10)) {
    return (withDate ? fdate(sd, { weekday: 'long', day: 'numeric', month: 'long' }) + ' · ' : '') + ftime(ev.start) + '–' + ftime(ev.end);
  }
  return fdate(sd, dateFmt) + ' ' + ftime(ev.start) + ' – ' + fdate(ev.end, dateFmt) + ' ' + ftime(ev.end);
}

/** Classes and small labels for a day (holiday, weekend, school holidays, bridge day, birthdays). */
export function decorateDay(el, key, { todayKey, weekend } = {}) {
  const info = dayInfo(key);
  if (key === todayKey) el.classList.add('is-today');
  if (weekend) el.classList.add('is-weekend');
  if (info.holiday) el.classList.add(info.partial ? 'is-holiday-partial' : 'is-holiday');
  if (info.school.length) el.classList.add('is-school');
  if (info.bridge) el.classList.add('is-bridge');
  if (info.birthdays.length) el.classList.add('has-birthday');
  return info;
}

/** The little labels under a day number. */
export function dayBadges(info, { compact = false } = {}) {
  const out = [];
  if (info.holiday) out.push(h('span.day-badge.day-badge--holiday', { title: info.holiday }, info.holiday + (info.partial ? ' *' : '')));
  if (!compact && info.bridge) out.push(h('span.day-badge.day-badge--bridge', { title: t('day.bridge_hint') }, t('day.bridge')));
  for (const b of info.birthdays) {
    const label = b.age ? t('birthday.with_age', b.name, b.age) : t('birthday.plain', b.name);
    out.push(h('span.day-badge.day-badge--birthday', { title: label }, icon('cake'), compact ? b.name : label));
  }
  return out;
}

export function schoolHint(info) {
  return info.school.length ? info.school.join(', ') : '';
}

/** Names of school holidays that begin on key, or '' (a label for the list). */
export function schoolStart(key, info) {
  if (!info.school.length) return '';
  const before = dayInfo(addDays(key, -1)).school;
  return info.school.filter((n) => !before.includes(n)).join(', ');
}
