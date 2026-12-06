// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Vacation planner: entitlement per year, what is planned, requested and
// approved, days left, and the best bridge days. Entries are ordinary
// events (X-CALENDAR-APP-TYPE:VACATION) in the user's own calendar.

import { h, icon } from '../core/dom.js';
import { t, fdate, fnumber } from '../core/i18n.js';
import * as api from '../core/api.js';
import { state, todayKey } from '../core/state.js';
import * as D from '../core/dates.js';
import { section, field, input, button } from '../ui/form.js';
import { openSheet } from '../ui/sheet.js';
import { toast, toastError } from '../ui/toast.js';
import { vacationCalendar } from '../data/calendars.js';
import * as extras from '../data/extras.js';
import * as events from '../data/events.js';
import { openEditor } from '../panels/editor.js';
import { on } from '../core/bus.js';

export function openVacation(year = D.year(todayKey())) {
  const host = h('div.page.vacation');
  const sheet = openSheet({ title: t('vacation.title'), body: host, size: 'full', className: 'sheet--page', onClose: () => off() });
  const off = on('events:changed', () => render(host, year).catch(() => null));
  render(host, year).catch((e) => host.replaceChildren(h('p.notice.notice--error', e.message)));
  return sheet;
}

const dayRange = (e) => {
  const last = D.addDays(e.end, -1);
  const fmt = { weekday: 'short', day: 'numeric', month: 'short' };
  return last <= e.start ? fdate(e.start, fmt) : fdate(e.start, fmt) + ' – ' + fdate(last, fmt);
};

async function render(host, year) {
  host.replaceChildren(h('div.loading-line'));
  const [r] = await Promise.all([api.get('vacation', { year }), extras.year(year).catch(() => null)]);
  const s = r.summary;
  const total = s.total || 0;
  const pct = (v) => (total > 0 ? Math.max(0, Math.min(100, (v / total) * 100)) : 0);
  const bar = h('div.vac-bar', { role: 'img', 'aria-label': t('vacation.bar_label', fnumber(s.planned), fnumber(total)) },
    h('span.vac-seg.vac-seg--approved', { style: { width: pct(s.by_status.approved) + '%' } }),
    h('span.vac-seg.vac-seg--requested', { style: { width: pct(s.by_status.requested) + '%' } }),
    h('span.vac-seg.vac-seg--planned', { style: { width: pct(s.by_status.planned) + '%' } }));

  const stat = (label, value, cls = '') => h('div.vac-stat', { class: cls }, h('strong', fnumber(value)), h('span', label));

  const entries = r.entries.slice().sort((a, b) => a.start.localeCompare(b.start)).map((e) => h('button.vac-entry', {
    type: 'button',
    class: 'is-' + e.status,
    onclick: async () => {
      // Open the real event, so it can be edited like any other.
      const from = e.start;
      const evs = await events.range(from, D.addDays(from, 1));
      const ev = evs.find((x) => x.href === e.href && x.calendar === e.calendar);
      if (ev) openEditor({ ev });
    },
  },
  h('span.vac-entry-dot'),
  h('span.vac-entry-text', h('strong', e.title || t('vacation.default_title')), h('small', dayRange(e) + (e.half ? ' · ' + t('vacation.half_day') : ''))),
  h('span.vac-entry-days', t('vacation.days_n', fnumber(e.days))),
  h('span.badge', t('vacation.status.' + e.status))));

  const best = extras.bridgeSuggestions(year).filter((b) => b.to >= todayKey());
  const tips = best.map((b) => h('button.bridge-tip', {
    type: 'button',
    onclick: () => planBridge(b),
  },
  h('strong', t('vacation.bridge_gain', b.leave, b.off)),
  h('small', fdate(b.from, { day: 'numeric', month: 'short' }) + ' – ' + fdate(b.to, { day: 'numeric', month: 'short' }) + (b.holiday ? ' · ' + (extras.holidaysOf(year).find((x) => x.date === b.holiday)?.name || '') : '')),
  icon('plus')));

  const ent = r.entitlement || {};
  host.replaceChildren(
    h('div.vac-year',
      h('button.icon-btn', { type: 'button', 'aria-label': t('nav.prev_year'), onclick: () => render(host, year - 1) }, icon('chevron-left')),
      h('h3', String(year)),
      h('button.icon-btn', { type: 'button', 'aria-label': t('nav.next_year'), onclick: () => render(host, year + 1) }, icon('chevron-right'))),
    r.errors?.length ? h('p.notice.notice--warn', t('vacation.incomplete')) : null,
    h('div.vac-summary',
      h('div.vac-stats',
        stat(t('vacation.total'), total),
        stat(t('vacation.taken'), s.taken, 'is-taken'),
        stat(t('vacation.planned_all'), s.planned),
        stat(t('vacation.left'), s.left, s.left < 0 ? 'is-negative' : 'is-left')),
      bar,
      h('div.vac-legend',
        h('span.lg.lg--approved', t('vacation.status.approved')),
        h('span.lg.lg--requested', t('vacation.status.requested')),
        h('span.lg.lg--planned', t('vacation.status.planned'))),
      h('div.row-actions',
        button(t('vacation.add'), () => addVacation(), { kind: 'primary', iconName: 'plus', small: true }),
        button(t('vacation.entitlement'), () => editEntitlement(year, ent, host), { kind: 'ghost', iconName: 'edit', small: true }))),
    section(t('vacation.entries'), entries.length ? h('div.vac-list', entries) : h('p.muted', t('vacation.none'))),
    tips.length ? section(t('vacation.bridges'), h('p.muted.small', t('vacation.bridges_hint')), h('div.bridge-list', tips)) : null,
    h('p.muted.small', t('vacation.how')));
}

function addVacation(from = null, to = null) {
  const start = from || D.addDays(todayKey(), 14);
  const end = to ? D.addDays(to, 1) : D.addDays(start, 5);
  openEditor({
    preset: { title: t('vacation.default_title'), allDay: true, start, end, busy: true, alarms: [], vacation: { status: 'planned', half: false } },
    calendar: vacationCalendar()?.key,
  });
}

function planBridge(b) {
  // Book only the work days of the bridge; the free days around it are free anyway.
  const first = b.days[0];
  const last = b.days[b.days.length - 1];
  addVacation(first, last);
}

function editEntitlement(year, ent, host) {
  const base = input({ type: 'number', step: '0.5', min: 0, max: 366, value: ent.base ?? 30 });
  const carry = input({ type: 'number', step: '0.5', min: 0, max: 366, value: ent.carry ?? 0 });
  const special = input({ type: 'number', step: '0.5', min: 0, max: 366, value: ent.special ?? 0 });
  openSheet({
    title: t('vacation.entitlement_year', year), size: 'small',
    body: [field(t('vacation.base'), base), field(t('vacation.carry'), carry), field(t('vacation.special'), special, t('vacation.special_hint'))],
    actions: [{ label: t('common.cancel'), kind: 'ghost' }, {
      label: t('common.save'), kind: 'primary', run: async () => {
        try {
          await api.post('vacation/entitlement', { year, base: Number(base.value), carry: Number(carry.value), special: Number(special.value) });
          const v = { ...(state.prefs.vacation || {}) };
          v[String(year)] = { base: Number(base.value), carry: Number(carry.value), special: Number(special.value) };
          state.prefs.vacation = v;
          toast(t('settings.saved'), { kind: 'ok', timeout: 1500 });
          await render(host, year);
          return true;
        } catch (e) { toastError(e.message); return false; }
      },
    }],
  });
}
