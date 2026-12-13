// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Date arithmetic on wall clock values. The app works with date keys
// ("2026-03-05") and wall times ("2026-03-05T09:30") in the user's time
// zone, exactly as the server sends them. Calculations run on UTC Date
// objects, so daylight saving time never shifts a day.

const pad = (n) => String(n).padStart(2, '0');

export function toDate(key) {
  const [y, m, d] = key.slice(0, 10).split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d));
}

export function toKey(date) {
  return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
}

export const ymd = (y, m, d) => `${y}-${pad(m)}-${pad(d)}`;
export const year = (key) => Number(key.slice(0, 4));
export const month = (key) => Number(key.slice(5, 7));
export const day = (key) => Number(key.slice(8, 10));

export function addDays(key, n) {
  const d = toDate(key);
  d.setUTCDate(d.getUTCDate() + n);
  return toKey(d);
}

/** Adds months; the 31st becomes the last day of a shorter month. */
export function addMonths(key, n) {
  const y = year(key);
  const m = month(key) - 1 + n;
  const ny = y + Math.floor(m / 12);
  const nm = ((m % 12) + 12) % 12 + 1;
  return ymd(ny, nm, Math.min(day(key), daysInMonth(ny, nm)));
}

export const daysInMonth = (y, m) => new Date(Date.UTC(y, m, 0)).getUTCDate();

export function diffDays(a, b) {
  return Math.round((toDate(b) - toDate(a)) / 86400000);
}

/** 1 = Monday ... 7 = Sunday */
export function weekday(key) {
  return toDate(key).getUTCDay() || 7;
}

/** First day of the week containing key; weekStart 1 = Monday, 7 = Sunday, 6 = Saturday. */
export function startOfWeek(key, weekStart = 1) {
  const back = (weekday(key) - weekStart + 7) % 7;
  return addDays(key, -back);
}

export const startOfMonth = (key) => key.slice(0, 8) + '01';
export const endOfMonth = (key) => ymd(year(key), month(key), daysInMonth(year(key), month(key)));

/** ISO 8601 week number. */
export function isoWeek(key) {
  const d = toDate(key);
  d.setUTCDate(d.getUTCDate() + 4 - (d.getUTCDay() || 7));
  const y0 = new Date(Date.UTC(d.getUTCFullYear(), 0, 1));
  return Math.ceil(((d - y0) / 86400000 + 1) / 7);
}

/** The current wall time in a time zone, as "YYYY-MM-DDTHH:MM". */
export function nowWall(tz) {
  try {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
      timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date()).map((p) => [p.type, p.value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
  } catch {
    const d = new Date();
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  }
}

export const today = (tz) => nowWall(tz).slice(0, 10);

/** Minutes since midnight of a wall time. */
export function minutesOf(wall) {
  const t = wall.slice(11, 16);
  if (!t) return 0;
  const [hh, mm] = t.split(':').map(Number);
  return hh * 60 + mm;
}

export function wallAt(key, minutes) {
  const d = toDate(key);
  d.setUTCMinutes(minutes);
  return toKey(d) + 'T' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
}

export function addMinutes(wall, n) {
  return wallAt(wall.slice(0, 10), minutesOf(wall) + n);
}

/** Minutes from wall a to wall b (plain wall clock difference). */
export function diffMinutes(a, b) {
  return diffDays(a.slice(0, 10), b.slice(0, 10)) * 1440 + minutesOf(b) - minutesOf(a);
}

/** List of date keys from a (inclusive) to b (exclusive). */
export function range(a, b) {
  const out = [];
  for (let k = a; k < b; k = addDays(k, 1)) out.push(k);
  return out;
}

/** Day keys an event touches. All day ends are exclusive; timed ends at 00:00 do not touch the next day. */
export function eventDays(ev) {
  const first = ev.start.slice(0, 10);
  let last;
  if (ev.allDay) {
    last = addDays(ev.end.slice(0, 10), -1);
  } else {
    last = ev.end.slice(0, 10);
    if (ev.end.slice(11, 16) === '00:00' && last > first) last = addDays(last, -1);
  }
  if (last < first) last = first;
  return { first, last };
}

/** Rounds minutes to a step (default a quarter hour). */
export const snap = (minutes, step = 15) => Math.round(minutes / step) * step;

/** First day of the week from the settings as 1 (Monday) ... 7 (Sunday); the setting stores Sunday as 0. */
export function weekStartOf(prefs) {
  const n = Number(prefs.week_start);
  if (n === 0) return 7;
  return n >= 1 && n <= 7 ? n : 1;
}
