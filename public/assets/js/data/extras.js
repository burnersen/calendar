// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// What is shown on days besides events: public holidays, bridge days,
// school holidays and birthdays.

import * as api from '../core/api.js';
import * as store from '../core/store.js';
import { emit } from '../core/bus.js';
import { state } from '../core/state.js';
import { year as yearOf, month, day, addDays } from '../core/dates.js';

const years = new Map(); // "2026|MV" -> {holidays, bridges, best, school}
const loading = new Map();
let birthdays = null;
let birthdaysAt = 0;

const yearKey = (y) => y + '|' + (state.prefs.state || 'MV') + '|' + (state.prefs.lang || 'de');

export function invalidate() {
  years.clear();
  birthdays = null;
  emit('extras:changed');
}

export async function year(y) {
  const k = yearKey(y);
  if (years.has(k)) return years.get(k);
  if (!loading.has(k)) {
    loading.set(k, (async () => {
      let data;
      try {
        data = await api.get('holidays', { year: y }, { timeout: 30000 });
        await store.put('hol:' + k, data);
      } catch (e) {
        if (!e.offline) throw e;
        data = (await store.get('hol:' + k)) || { holidays: [], bridges: [], best: [], school: [] };
      }
      years.set(k, data);
      loading.delete(k);
      return data;
    })());
  }
  return loading.get(k);
}

export async function ensure(from, to) {
  const jobs = [];
  for (let y = yearOf(from) - (month(from) === 1 ? 1 : 0); y <= yearOf(to); y++) jobs.push(year(y).catch(() => null));
  if (state.prefs.show_birthdays) jobs.push(loadBirthdays().catch(() => null));
  await Promise.all(jobs);
}

export async function loadBirthdays(force = false) {
  if (birthdays && !force && Date.now() - birthdaysAt < 15 * 60000) return birthdays;
  try {
    const r = await api.get('birthdays', force ? { force: 1 } : {}, { timeout: 30000 });
    birthdays = r.birthdays;
    await store.put('birthdays', birthdays);
  } catch (e) {
    if (!e.offline) throw e;
    birthdays = (await store.get('birthdays')) || [];
  }
  birthdaysAt = Date.now();
  return birthdays;
}

/** Everything special about one day; only from data already loaded (call ensure first). */
export function dayInfo(key) {
  const p = state.prefs;
  const y = yearOf(key);
  const data = years.get(yearKey(y));
  const info = { holiday: null, partial: false, bridge: false, school: [], birthdays: [] };
  if (data) {
    if (p.show_holidays !== false) {
      const hol = data.holidays.find((x) => x.date === key);
      if (hol) { info.holiday = hol.name; info.partial = !!hol.partial; }
    }
    if (p.show_bridge_days !== false) {
      info.bridge = data.bridges.some((b) => b.days.includes(key));
    }
    if (p.show_school !== false) {
      for (const s of [...data.school, ...(years.get(yearKey(y - 1))?.school || [])]) {
        if (s.from <= key && key <= s.to && !info.school.includes(s.name)) info.school.push(s.name);
      }
    }
  }
  if (p.show_birthdays && birthdays) {
    const m = month(key);
    const d = day(key);
    for (const b of birthdays) {
      // People born on 29 February celebrate on 28 February in other years.
      const leap = (y % 4 === 0 && y % 100 !== 0) || y % 400 === 0;
      const bm = b.month; const bd = b.month === 2 && b.day === 29 && !leap ? 28 : b.day;
      if (bm === m && bd === d) info.birthdays.push({ name: b.name, age: b.year ? y - b.year : null });
    }
  }
  return info;
}

/** Upcoming birthdays within the next n days, for the agenda and the notice. */
export function upcomingBirthdays(fromKey, days) {
  const out = [];
  for (let i = 0; i < days; i++) {
    const k = addDays(fromKey, i);
    for (const b of dayInfo(k).birthdays) out.push({ date: k, ...b });
  }
  return out;
}

export function bridgeSuggestions(y) {
  return years.get(yearKey(y))?.best || [];
}

export function holidaysOf(y) {
  return years.get(yearKey(y))?.holidays || [];
}

