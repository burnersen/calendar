// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Texts and locale aware formatting. The table comes from /api/i18n (the
// same files the server pages use) and is kept for offline starts.

let strings = {};
let lang = 'de';
const fmtCache = new Map();

export function setStrings(code, table) {
  lang = code;
  strings = table || {};
  fmtCache.clear();
  document.documentElement.lang = code;
}

export const language = () => lang;
export const locale = () => (lang === 'de' ? 'de-DE' : lang === 'en' ? 'en-GB' : lang);

/** Text for a key with %s / %d filled in order. Unknown keys show the key, so gaps are easy to spot. */
export function t(key, ...args) {
  let s = strings[key] ?? key;
  let i = 0;
  s = s.replace(/%[sd]/g, () => (i < args.length ? String(args[i++]) : ''));
  return s;
}

/** "1 Termin" / "3 Termine": keys "x.one" and "x.other". */
export function tn(key, n) {
  return t(n === 1 ? key + '.one' : key + '.other', n);
}

function fmt(opts) {
  const k = JSON.stringify(opts);
  if (!fmtCache.has(k)) fmtCache.set(k, new Intl.DateTimeFormat(locale(), { timeZone: 'UTC', ...opts }));
  return fmtCache.get(k);
}

/**
 * Formats a date key ("2026-03-05") or wall time ("2026-03-05T09:30").
 * Both are wall clock values already, so formatting happens in UTC to
 * leave them unchanged.
 */
export function fdate(value, opts) {
  const [d, time] = String(value).split('T');
  const [y, m, day] = d.split('-').map(Number);
  const [hh, mm] = (time || '00:00').split(':').map(Number);
  return fmt(opts).format(new Date(Date.UTC(y, m - 1, day, hh, mm)));
}

export const ftime = (wall) => fdate(wall, { hour: '2-digit', minute: '2-digit' });

export function fnumber(n, digits = 1) {
  return new Intl.NumberFormat(locale(), { maximumFractionDigits: digits }).format(n);
}

/** Names of weekdays starting Monday, short or long. */
export function weekdayNames(style = 'short') {
  const out = [];
  for (let i = 0; i < 7; i++) out.push(fmt({ weekday: style }).format(new Date(Date.UTC(2024, 0, 1 + i))));
  return out;
}

export function monthName(month, style = 'long') {
  return fmt({ month: style }).format(new Date(Date.UTC(2024, month - 1, 1)));
}
