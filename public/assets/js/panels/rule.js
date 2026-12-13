// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Readable text for a repeat rule, in the user's language.

import { t, fdate, weekdayNames, tn } from '../core/i18n.js';

const DAY_INDEX = { MO: 0, TU: 1, WE: 2, TH: 3, FR: 4, SA: 5, SU: 6 };

export function ruleText(rule) {
  if (!rule) return '';
  if (rule.complex) return rule.text || t('rule.complex');
  const n = Number(rule.interval) || 1;
  const freq = String(rule.freq || '').toLowerCase();
  let s = n === 1 ? t('rule.every_' + freq) : tn('rule.every_n_' + freq, n);
  if (freq === 'weekly' && rule.byday?.length) {
    const names = weekdayNames('long');
    s += ' ' + t('rule.on_days', rule.byday.map((d) => names[DAY_INDEX[d]]).join(', '));
  }
  if (rule.count) s += ', ' + tn('rule.times', Number(rule.count));
  else if (rule.until) s += ', ' + t('rule.until', fdate(rule.until, { day: 'numeric', month: 'long', year: 'numeric' }));
  return s;
}

export function alarmText(minutes) {
  if (minutes === 0) return t('alarm.at_start');
  if (minutes % 10080 === 0) return tn('alarm.weeks', minutes / 10080);
  if (minutes % 1440 === 0) return tn('alarm.days', minutes / 1440);
  if (minutes % 60 === 0) return tn('alarm.hours', minutes / 60);
  return tn('alarm.minutes', minutes);
}

export const ALARM_CHOICES = [0, 5, 10, 15, 30, 60, 120, 1440, 2880, 10080];
