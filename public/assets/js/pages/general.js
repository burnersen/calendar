// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// General and display settings. Every change is saved at once.

import { h, fill } from '../core/dom.js';
import { t } from '../core/i18n.js';
import { state, savePrefs, DESIGNS } from '../core/state.js';
import { haptic } from '../core/haptics.js';
import { section, row, select, toggle, segmented, input } from '../ui/form.js';
import { toast, toastError } from '../ui/toast.js';
import { writable } from '../data/calendars.js';

export const STATES = {
  BW: 'Baden-Württemberg', BY: 'Bayern', BE: 'Berlin', BB: 'Brandenburg', HB: 'Bremen', HH: 'Hamburg', HE: 'Hessen',
  MV: 'Mecklenburg-Vorpommern', NI: 'Niedersachsen', NW: 'Nordrhein-Westfalen', RP: 'Rheinland-Pfalz', SL: 'Saarland',
  SN: 'Sachsen', ST: 'Sachsen-Anhalt', SH: 'Schleswig-Holstein', TH: 'Thüringen',
};

async function save(changes, reload = false) {
  try {
    await savePrefs(changes);
    if (reload) { location.reload(); return; }
    toast(t('settings.saved'), { kind: 'ok', timeout: 1500 });
  } catch (e) {
    toastError(e.message);
  }
}

function zones() {
  try { return Intl.supportedValuesOf('timeZone'); } catch { return ['Europe/Berlin', 'Europe/Vienna', 'Europe/Zurich', 'Europe/London', 'UTC']; }
}

export function renderGeneral(host) {
  const p = state.prefs;
  const lang = select(Object.entries(window.CAL_LANGUAGES || { de: 'Deutsch', en: 'English' }), p.lang);
  lang.addEventListener('change', () => save({ lang: lang.value }, true));

  const stateSel = select(Object.entries(STATES), p.state);
  stateSel.addEventListener('change', () => save({ state: stateSel.value }));

  const tz = select(zones().map((z) => [z, z.replace(/_/g, ' ')]), p.timezone);
  tz.addEventListener('change', () => save({ timezone: tz.value }, true));

  const ws = select([[1, t('weekday.monday')], [0, t('weekday.sunday')], [6, t('weekday.saturday')]], p.week_start);
  ws.addEventListener('change', () => save({ week_start: Number(ws.value) }));

  const view = select(['day', 'week', 'month', 'year', 'agenda'].map((v) => [v, t('view.' + v)]), p.default_view);
  view.addEventListener('change', () => save({ default_view: view.value }));

  const cal = select([['', t('settings.first_writable')], ...writable().map((c) => [c.key, c.name + (c.accountLabel ? ' · ' + c.accountLabel : '')])], p.default_calendar);
  cal.addEventListener('change', () => save({ default_calendar: cal.value }));

  const dur = select([15, 30, 45, 60, 90, 120].map((m) => [m, t('settings.minutes', m)]), p.default_duration);
  dur.addEventListener('change', () => save({ default_duration: Number(dur.value) }));

  const alarm = select([[-1, t('alarm.none')], [0, t('alarm.at_start')], ...[5, 10, 15, 30, 60, 1440].map((m) => [m, t('settings.minutes_before', m)])], p.default_alarm);
  alarm.addEventListener('change', () => save({ default_alarm: Number(alarm.value) }));

  const dayStart = input({ type: 'number', min: 0, max: 12, value: p.day_start, class: 'input--narrow' });
  dayStart.addEventListener('change', () => save({ day_start: Number(dayStart.value) }));

  fill(host,
    section(t('settings.section.basics'),
      row(t('settings.language'), lang),
      row(t('settings.state'), stateSel, t('settings.state_hint')),
      row(t('settings.timezone'), tz),
      row(t('settings.week_start'), ws)),
    section(t('settings.section.events'),
      row(t('settings.default_view'), view),
      row(t('settings.default_calendar'), cal),
      row(t('settings.default_duration'), dur),
      row(t('settings.default_alarm'), alarm, t('settings.default_alarm_hint')),
      row(t('settings.day_start'), dayStart, t('settings.day_start_hint'))));
}

export function renderDisplay(host) {
  const p = state.prefs;
  const theme = segmented([['auto', t('theme.auto'), 'contrast'], ['light', t('theme.light'), 'sun'], ['dark', t('theme.dark'), 'moon']], p.theme || 'auto', (v) => save({ theme: v }), t('settings.theme'));
  const notice = select([0, 1, 3, 7, 14].map((d) => [d, d === 0 ? t('settings.off') : t('settings.days_ahead', d)]), p.birthday_notice_days);
  notice.addEventListener('change', () => save({ birthday_notice_days: Number(notice.value) }));
  const flag = (key, label, hint = '') => toggle(label, p[key] !== false, (v) => save({ [key]: v }), hint);

  fill(host,
    section(t('settings.section.look'),
      designPicker(p.design || 'papier'),
      row(t('settings.theme'), theme),
      flag('page_flip', t('settings.page_flip'), t('settings.page_flip_hint')),
      flag('haptics', t('settings.haptics'), t('settings.haptics_hint'))),
    section(t('settings.section.days'),
      flag('show_holidays', t('settings.show_holidays')),
      flag('show_bridge_days', t('settings.show_bridge_days'), t('settings.show_bridge_days_hint')),
      flag('show_school', t('settings.show_school'), t('settings.show_school_hint')),
      flag('show_birthdays', t('settings.show_birthdays'), t('settings.show_birthdays_hint')),
      row(t('settings.birthday_notice'), notice)),
    h('p.muted.small', t('settings.saved_everywhere')));
}

/** Four cards with a small preview of each design. */
function designPicker(current) {
  const wrap = h('div.designs', { role: 'radiogroup', 'aria-label': t('settings.design') });
  for (const id of DESIGNS) {
    const card = h('button.design-card', { type: 'button', role: 'radio', 'aria-checked': String(id === current), dataset: { preview: id } },
      h('span.design-preview', { 'aria-hidden': 'true' },
        h('span.dp-bar'), h('span.dp-line'), h('span.dp-line.dp-line--short'), h('span.dp-dot')),
      h('span.design-name', t('design.' + id)));
    card.addEventListener('click', () => {
      for (const c of wrap.children) c.setAttribute('aria-checked', String(c === card));
      haptic('select');
      save({ design: id });
    });
    wrap.append(card);
  }
  return h('div.field', h('span.field-label', t('settings.design')), wrap);
}
