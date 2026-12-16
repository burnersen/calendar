// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The user's calendars from all connected accounts.

import * as api from '../core/api.js';
import * as store from '../core/store.js';
import { emit } from '../core/bus.js';
import { state } from '../core/state.js';

let list = [];

/** The calendars of the offline copy, if there is one (true then). */
export async function loadCached() {
  const c = await store.get('calendars').catch(() => null);
  if (!c?.length) return false;
  list = c;
  return true;
}

export async function load() {
  try {
    const r = await api.get('calendars', null, { timeout: 20000 });
    list = r.calendars;
    await store.put('calendars', list);
  } catch (e) {
    if (!e.offline) throw e;
    list = (await store.get('calendars')) || [];
  }
  emit('calendars:changed', list);
  return list;
}

export const all = () => list;
export const byKey = (key) => list.find((c) => c.key === key) || null;
export const isVisible = (key) => !(state.prefs.hidden_calendars || []).includes(key);
export const visible = () => list.filter((c) => isVisible(c.key));
export const writable = () => list.filter((c) => c.writable);
export const color = (key) => byKey(key)?.color || '#8a7f74';

export function defaultCalendar() {
  const pref = state.prefs.default_calendar;
  return writable().find((c) => c.key === pref) || writable()[0] || null;
}

export function vacationCalendar() {
  const pref = state.prefs.vacation_calendar;
  return writable().find((c) => c.key === pref) || defaultCalendar();
}

/** Accounts with their calendars, in account order, for lists and pickers. */
export function grouped() {
  const groups = new Map();
  for (const c of list) {
    if (!groups.has(c.account)) groups.set(c.account, { account: c.account, label: c.accountLabel, provider: c.provider, calendars: [] });
    groups.get(c.account).calendars.push(c);
  }
  return [...groups.values()];
}
