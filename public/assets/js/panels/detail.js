// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The details of one event, with edit, duplicate and delete.

import { h, icon, linkify, safeLink } from '../core/dom.js';
import { t } from '../core/i18n.js';
import { byKey } from '../data/calendars.js';
import { openSheet } from '../ui/sheet.js';
import { spanText, eventTitle, paint } from '../views/common.js';
import { ruleText, alarmText } from './rule.js';
import { openEditor } from './editor.js';
import * as actions from '../actions.js';

function line(iconName, ...content) {
  return h('div.detail-line', icon(iconName), h('div.detail-value', ...content));
}

export function openDetail(ev) {
  const cal = byKey(ev.calendar);
  const body = h('div.detail');
  const head = paint(h('div.detail-head', { class: ev.vacation ? 'is-vacation' : '' },
    h('span.detail-swatch'),
    h('div',
      h('p.detail-when', spanText(ev)),
      ev.status === 'CANCELLED' ? h('p.detail-flag', t('event.cancelled')) : null,
      ev.pending ? h('p.detail-flag', icon('cloud-off'), t('offline.pending')) : null)), ev);
  body.append(head);
  if (ev.recurring) body.append(line('repeat', ruleText(ev.rrule) || t('rule.series'), ev.isException ? h('small.muted', ' · ' + t('rule.changed_occurrence')) : null));
  if (ev.location) {
    // Let the person pick the map: Apple Maps opens the app on Apple devices.
    const q = encodeURIComponent(ev.location);
    const map = (label, href) => h('a.detail-map', { href, target: '_blank', rel: 'noopener noreferrer' }, label);
    body.append(line('pin', h('span', ev.location), h('span.detail-maps',
      map(t('map.apple'), 'https://maps.apple.com/?q=' + q),
      map(t('map.google'), 'https://www.google.com/maps/search/?api=1&query=' + q),
      map(t('map.osm'), 'https://www.openstreetmap.org/search?query=' + q))));
  }
  if (ev.url) body.append(line('link', safeLink(ev.url)));
  if (ev.vacation) {
    body.append(line('sun', t('vacation.status.' + ev.vacation.status) + (ev.vacation.half ? ' · ' + t('vacation.half_day') : '')));
  }
  if (ev.alarms?.length) body.append(line('bell', ev.alarms.map(alarmText).join(', ')));
  if (ev.organizer || ev.attendees?.length) {
    const people = h('ul.detail-people');
    if (ev.organizer) people.append(h('li', h('strong', ev.organizer.name || ev.organizer.email), ' · ', t('event.organizer')));
    for (const a of ev.attendees || []) people.append(h('li', a.name || a.email, a.status ? h('small.muted', ' · ' + t('partstat.' + a.status)) : null));
    body.append(line('people', people));
  }
  if (ev.notes) body.append(line('notes', h('div.detail-notes', linkify(ev.notes))));
  body.append(line('calendar', h('span.cal-dot', { style: { '--c': cal?.color || '#888' } }), (cal?.name || '?') + (cal?.accountLabel ? ' · ' + cal.accountLabel : '')));
  if (ev.busy === false) body.append(line('coffee', t('event.free')));

  const canEdit = !ev.readonly && !ev.pending;
  const actionsList = [];
  if (canEdit) actionsList.push({ label: t('common.delete'), kind: 'ghost-danger', icon: 'trash', run: async () => (await actions.remove(ev)) || false });
  actionsList.push({ label: t('event.duplicate'), kind: 'ghost', icon: 'copy', run: () => { openEditor({ preset: { ...actions.dataOf(ev), title: ev.title }, calendar: ev.calendar }); } });
  if (canEdit) actionsList.push({ label: t('common.edit'), kind: 'primary', icon: 'edit', run: () => { openEditor({ ev }); } });
  if (ev.readonly) body.append(h('p.muted.detail-ro', icon('lock'), t('event.readonly')));

  openSheet({ title: eventTitle(ev), body, actions: actionsList, className: 'sheet--detail' });
}
