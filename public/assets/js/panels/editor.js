// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Create and edit events: times, calendar, repeat rule, reminders,
// location, notes, and the vacation marker.

import { h, icon } from '../core/dom.js';
import { t, weekdayNames } from '../core/i18n.js';
import { state, todayKey } from '../core/state.js';
import * as D from '../core/dates.js';
import { grouped, byKey, defaultCalendar } from '../data/calendars.js';
import { openSheet } from '../ui/sheet.js';
import { field, input, textarea, toggle, segmented, select } from '../ui/form.js';
import { toastError } from '../ui/toast.js';
import { ALARM_CHOICES, alarmText } from './rule.js';
import * as actions from '../actions.js';

const DAYS = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

/**
 * openEditor({ ev })                 edit an existing event
 * openEditor({ start, end, allDay }) new event at a time
 * openEditor({ preset, calendar })   new event from given data (duplicate, vacation)
 */
export function openEditor(opts = {}) {
  const ev = opts.ev || null;
  const p = state.prefs;
  const dur = Number(p.default_duration) || 60;
  let start;
  let end;
  let allDay;
  if (ev) {
    ({ start, end, allDay } = ev);
  } else if (opts.preset?.start) {
    ({ start, end, allDay } = opts.preset);
  } else if (opts.start) {
    start = opts.start; end = opts.end; allDay = !!opts.allDay;
    if (opts.askTime) {
      allDay = false;
      start = D.wallAt(opts.start.slice(0, 10), Math.max(8, Number(p.day_start) || 8) * 60 + 60);
      end = D.addMinutes(start, dur);
    }
  } else {
    const now = D.nowWall(p.timezone);
    const next = D.wallAt(now.slice(0, 10), Math.ceil((D.minutesOf(now) + 1) / 30) * 30);
    const base = state.date && state.date !== todayKey() ? D.wallAt(state.date, (Number(p.day_start) || 8) * 60 + 60) : next;
    start = base; end = D.addMinutes(base, dur); allDay = false;
  }
  const preset = opts.preset || {};
  const src = ev || preset;
  // All day ends are exclusive in the data, inclusive on screen.
  const endShown = allDay ? D.addDays(end.slice(0, 10), -1) : end;

  // --- fields
  const title = input({ value: src.title || '', placeholder: t('event.title_placeholder'), class: 'input--title', autocomplete: 'off', maxlength: 500 });
  const allDayT = toggle(t('event.all_day'), allDay);
  const sDate = input({ type: 'date', value: start.slice(0, 10), required: true });
  const sTime = input({ type: 'time', value: allDay ? '09:00' : start.slice(11, 16), step: 300 });
  const eDate = input({ type: 'date', value: endShown.slice(0, 10), required: true });
  const eTime = input({ type: 'time', value: allDay ? '10:00' : endShown.slice(11, 16), step: 300 });

  const calSel = h('select.input');
  const currentCal = ev ? ev.calendar : (opts.calendar && byKey(opts.calendar)?.writable ? opts.calendar : defaultCalendar()?.key);
  for (const g of grouped()) {
    const og = h('optgroup', { label: g.label || g.provider });
    for (const c of g.calendars) og.append(h('option', { value: c.key, disabled: !c.writable, selected: c.key === currentCal }, c.name));
    calSel.append(og);
  }
  const calDot = h('span.cal-dot');
  const paintCal = () => calDot.style.setProperty('--c', byKey(calSel.value)?.color || '#888');
  calSel.addEventListener('change', paintCal);
  paintCal();

  // Repeat rule
  const rule = src.rrule ? { ...src.rrule } : null;
  let ruleTouched = false;
  const freq = select([
    ['', t('rule.none')], ['DAILY', t('rule.daily')], ['WEEKLY', t('rule.weekly')], ['MONTHLY', t('rule.monthly')], ['YEARLY', t('rule.yearly')],
  ], rule && !rule.complex ? rule.freq : '');
  const interval = input({ type: 'number', min: 1, max: 99, value: rule?.interval || 1, class: 'input--narrow' });
  const unitLabel = h('span.rule-unit');
  const wdNames = weekdayNames('short');
  const byday = new Set(rule?.byday || []);
  const dayChips = h('div.day-chips', DAYS.map((d, i) => {
    const b = h('button.day-chip', { type: 'button', 'aria-pressed': byday.has(d) ? 'true' : 'false', onclick: () => {
      if (byday.has(d)) byday.delete(d); else byday.add(d);
      b.setAttribute('aria-pressed', byday.has(d) ? 'true' : 'false');
      ruleTouched = true;
    } }, wdNames[i]);
    return b;
  }));
  const endKind = segmented([['never', t('rule.end_never')], ['count', t('rule.end_count')], ['until', t('rule.end_until')]],
    rule?.count ? 'count' : rule?.until ? 'until' : 'never', () => { ruleTouched = true; syncRule(); }, t('rule.ends'));
  const count = input({ type: 'number', min: 1, max: 999, value: rule?.count || 10, class: 'input--narrow' });
  const until = input({ type: 'date', value: rule?.until || D.addMonths(start.slice(0, 10), 3) });
  const ruleBox = h('div.rule-box',
    h('div.rule-line', h('span', t('rule.every')), interval, unitLabel),
    h('div.rule-days', dayChips),
    h('div.rule-line', endKind),
    h('div.rule-line.rule-count', count, h('span', t('rule.times_label'))),
    h('div.rule-line.rule-until', until));
  const complexNote = rule?.complex ? h('p.field-hint', icon('info'), t('rule.complex_kept'), ' ', rule.text || '') : null;
  function syncRule() {
    const f = freq.value;
    ruleBox.hidden = !f;
    unitLabel.textContent = f ? t('rule.unit_' + f.toLowerCase()) : '';
    ruleBox.querySelector('.rule-days').hidden = f !== 'WEEKLY';
    ruleBox.querySelector('.rule-count').hidden = endKind.value !== 'count';
    ruleBox.querySelector('.rule-until').hidden = endKind.value !== 'until';
    if (complexNote) complexNote.hidden = ruleTouched;
  }
  for (const el of [freq, interval, count, until]) el.addEventListener('change', () => { ruleTouched = true; syncRule(); });
  if (freq.value === 'WEEKLY' && !byday.size) byday.add(DAYS[D.weekday(start.slice(0, 10)) - 1]);

  // Reminders
  const alarms = new Set(src.alarms || (ev ? [] : (Number(p.default_alarm) >= 0 && p.default_alarm !== null && p.default_alarm !== '' ? [Number(p.default_alarm)] : [])));
  const alarmList = h('div.alarm-list');
  const alarmAdd = select([['', t('alarm.add')], ...ALARM_CHOICES.map((m) => [m, alarmText(m)])], '');
  const renderAlarms = () => {
    alarmList.replaceChildren(...[...alarms].sort((a, b) => a - b).map((m) => h('span.alarm-chip', icon('bell'), alarmText(m),
      h('button.icon-btn.icon-btn--tiny', { type: 'button', 'aria-label': t('common.remove'), onclick: () => { alarms.delete(m); renderAlarms(); } }, icon('x')))));
  };
  alarmAdd.addEventListener('change', () => { if (alarmAdd.value !== '') alarms.add(Number(alarmAdd.value)); alarmAdd.value = ''; renderAlarms(); });
  renderAlarms();

  const location = input({ value: src.location || '', placeholder: t('event.location'), autocomplete: 'off', maxlength: 500 });
  const url = input({ type: 'url', value: src.url || '', placeholder: 'https://', autocomplete: 'off' });
  const notes = textarea({ placeholder: t('event.notes'), rows: 4 });
  notes.value = src.notes || '';
  const busyT = toggle(t('event.busy'), src.busy !== false, null, t('event.busy_hint'));

  // Vacation
  const vac = src.vacation || null;
  const vacT = toggle(t('vacation.entry'), !!vac, null, t('vacation.entry_hint'));
  const vacStatus = segmented([['planned', t('vacation.status.planned')], ['requested', t('vacation.status.requested')], ['approved', t('vacation.status.approved')]], vac?.status || 'planned');
  const vacHalf = toggle(t('vacation.half_day'), !!vac?.half);
  const vacBox = h('div.vac-box', vacStatus, vacHalf);
  const syncVac = () => { vacBox.hidden = !vacT.input.checked; };
  vacT.input.addEventListener('change', () => {
    syncVac();
    if (vacT.input.checked && !allDayT.input.checked) { allDayT.input.checked = true; syncAllDay(); }
    if (vacT.input.checked && !title.value) title.value = t('vacation.default_title');
  });

  function syncAllDay() {
    const on = allDayT.input.checked;
    sTime.hidden = on;
    eTime.hidden = on;
  }
  allDayT.input.addEventListener('change', syncAllDay);

  // Keep the duration when the start moves.
  let lastStart = sDate.value + 'T' + sTime.value;
  const onStart = () => {
    const ns = sDate.value + 'T' + (sTime.value || '00:00');
    const oldEnd = eDate.value + 'T' + (eTime.value || '00:00');
    if (sDate.value && lastStart.length === 16) {
      const len = D.diffMinutes(lastStart, oldEnd);
      const ne = D.addMinutes(ns, Math.max(0, len));
      eDate.value = ne.slice(0, 10);
      eTime.value = ne.slice(11, 16);
    }
    lastStart = ns;
  };
  sDate.addEventListener('change', onStart);
  sTime.addEventListener('change', onStart);

  const more = h('details.editor-more', { open: !!(src.url || src.notes || vac || (src.alarms && src.alarms.length > 1)) },
    h('summary', t('event.more_options')),
    field(t('event.url'), url),
    h('div.field', h('span.field-label', t('event.availability')), busyT),
    h('div.field', vacT, vacBox));

  const form = h('form.editor', { novalidate: true, onsubmit: (e) => { e.preventDefault(); sheet.el.querySelector('.btn--primary')?.click(); } },
    title,
    h('div.editor-times',
      allDayT,
      h('div.time-row', h('span.time-label', t('event.starts')), sDate, sTime),
      h('div.time-row', h('span.time-label', t('event.ends')), eDate, eTime)),
    field(t('event.calendar'), h('div.with-dot', calDot, calSel)),
    h('div.field', h('label.field-label', t('rule.repeat')), freq, complexNote, ruleBox),
    h('div.field', h('span.field-label', t('alarm.title')), alarmList, alarmAdd),
    field(t('event.location'), location),
    field(t('event.notes'), notes),
    more);
  syncAllDay();
  syncRule();
  syncVac();

  function collect() {
    const isAllDay = allDayT.input.checked;
    const s = isAllDay ? sDate.value : sDate.value + 'T' + (sTime.value || '00:00');
    let e = isAllDay ? D.addDays(eDate.value, 1) : eDate.value + 'T' + (eTime.value || '00:00');
    if (!sDate.value || !eDate.value) throw new Error(t('event.bad_dates'));
    if (e < s || (isAllDay && e <= s)) throw new Error(t('event.end_before_start'));
    const data = {
      title: title.value.trim(), location: location.value.trim(), notes: notes.value, url: url.value.trim(),
      allDay: isAllDay, start: s, end: e, alarms: [...alarms], busy: busyT.input.checked,
      vacation: vacT.input.checked ? { status: vacStatus.value, half: vacHalf.input.checked } : null,
    };
    if (!ev || ruleTouched || !ev.recurring) {
      data.rrule = freq.value ? {
        freq: freq.value, interval: Math.max(1, Number(interval.value) || 1),
        byday: freq.value === 'WEEKLY' ? [...byday] : [],
        count: endKind.value === 'count' ? Math.max(1, Number(count.value) || 1) : null,
        until: endKind.value === 'until' ? until.value : null,
      } : null;
      if (ev?.rrule?.complex && !ruleTouched) data.rrule = 'keep';
    } else {
      data.rrule = 'keep';
    }
    return data;
  }

  const sheet = openSheet({
    title: ev ? t('event.edit') : t('event.new'),
    body: form,
    size: 'wide',
    className: 'sheet--editor',
    actions: [
      { label: t('common.cancel'), kind: 'ghost' },
      {
        label: t('common.save'), kind: 'primary', icon: 'check',
        run: async () => {
          let data;
          try { data = collect(); } catch (e) { toastError(e.message); return false; }
          if (!calSel.value) { toastError(t('event.no_calendar')); return false; }
          if (!ev) return (await actions.save(null, data, { calendar: calSel.value })) || false;
          let scope = 'all';
          if (ev.recurring) {
            scope = await actions.askScope(ev, 'edit');
            if (!scope) return false;
          }
          if (scope === 'single') delete data.rrule;
          return (await actions.save(ev, data, { scope, target: calSel.value })) || false;
        },
      },
    ],
  });
  if (!ev) setTimeout(() => title.focus(), 50);
  return sheet;
}
