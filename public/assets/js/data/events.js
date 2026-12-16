// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Loads events month by month and keeps them in memory and in the
// encrypted offline copy. Shows what is there at once and refreshes in the
// background (the server only asks the providers what changed).

import * as api from '../core/api.js';
import * as store from '../core/store.js';
import { emit } from '../core/bus.js';
import { setOnline } from '../core/state.js';
import { addMonths, startOfMonth, eventDays } from '../core/dates.js';
import { isVisible } from './calendars.js';
import { overlay } from './queue.js';

// The regular sync keeps the shown months fresh; older loaded ones are
// checked again only after a while (else scrolling triggers reloads).
const FRESH_MS = 5 * 60000;

/** What counts as a change: the events themselves, not how a request sliced them. */
const sigOf = (evs) => evs.map((e) => JSON.stringify(e)).sort().join('\n');
const months = new Map(); // "2026-03" -> {events, at}
const inflight = new Map();
let lastErrors = [];

const monthKey = (key) => key.slice(0, 7);

/** Month keys that cover [from, to). */
function monthsOf(from, to) {
  const out = [];
  for (let m = startOfMonth(from); m < to; m = addMonths(m, 1)) out.push(monthKey(m));
  return out;
}

async function fetchMonth(mk, force = false) {
  if (inflight.has(mk)) return inflight.get(mk);
  const from = mk + '-01';
  const to = addMonths(from, 1);
  const p = (async () => {
    try {
      const r = await api.get('events', { from, to, force: force ? 1 : '' }, { timeout: 30000 });
      const sig = sigOf(r.events);
      const entry = { events: r.events, at: Date.now(), sig, changed: months.get(mk)?.sig !== sig };
      months.set(mk, entry);
      setOnline(true);
      noteErrors(r.errors || []);
      store.put('ev:' + mk, r.events);
      return entry;
    } catch (e) {
      if (!e.offline) throw e;
      setOnline(false);
      const cached = await store.get('ev:' + mk);
      const entry = { events: cached || [], at: 0, offline: true };
      if (!months.has(mk) || months.get(mk).offline) months.set(mk, entry);
      return months.get(mk);
    } finally {
      inflight.delete(mk);
    }
  })();
  inflight.set(mk, p);
  return p;
}

function noteErrors(errors) {
  const sig = JSON.stringify(errors);
  if (sig !== JSON.stringify(lastErrors)) {
    lastErrors = errors;
    emit('events:errors', errors);
  }
}

export const errors = () => lastErrors;

function collect(mks, from, to) {
  const seen = new Set();
  const out = [];
  for (const mk of mks) {
    for (const ev of months.get(mk)?.events || []) {
      if (seen.has(ev.id)) continue;
      seen.add(ev.id);
      out.push(ev);
    }
  }
  return overlay(out)
    .filter((ev) => isVisible(ev.calendar) && ev.start.slice(0, 10) < to && eventDays(ev).last >= from)
    .sort((a, b) => (a.allDay === b.allDay ? 0 : a.allDay ? -1 : 1) || a.start.localeCompare(b.start) || b.end.localeCompare(a.end));
}

/**
 * Events between from (inclusive) and to (exclusive), as date keys.
 * Resolves quickly from memory or the offline copy; when that data is
 * old, it refreshes in the background and emits "events:changed".
 */
export async function range(from, to) {
  const mks = monthsOf(from, to);
  const missing = mks.filter((mk) => !months.has(mk));
  if (missing.length) {
    // Offline copy first, so the screen fills instantly.
    await Promise.all(missing.map(async (mk) => {
      const cached = await store.get('ev:' + mk);
      if (cached && !months.has(mk)) months.set(mk, { events: cached, at: 0, stale: true, sig: sigOf(cached) });
    }));
    const stillMissing = mks.filter((mk) => !months.has(mk));
    if (stillMissing.length) {
      // A year around what is missing in one request: scrolling on needs no more.
      const first = stillMissing[0] + '-01';
      const last = stillMissing[stillMissing.length - 1] + '-01';
      try {
        await fetchSpan(addMonths(first, -6), addMonths(last, 7));
      } catch (e) {
        if (!e.offline) emit('events:failed', e);
        await Promise.all(stillMissing.filter((mk) => !months.has(mk)).map((mk) => fetchMonth(mk).catch((e2) => { emit('events:failed', e2); })));
      }
    }
  }
  const stale = mks.filter((mk) => months.has(mk) && Date.now() - months.get(mk).at > FRESH_MS && !inflight.has(mk));
  if (stale.length) {
    // One request for all of them; fetchSpan tells the views when something changed.
    fetchSpan(stale[0] + '-01', addMonths(stale[stale.length - 1] + '-01', 1)).catch(() => null);
  }
  return collect(mks, from, to);
}

/**
 * Loads a wide span (default two years back and ahead) in one request and
 * keeps it per month, so scrolling there needs no more requests. The
 * server holds the whole calendar anyway; this saves the round trips.
 */
export function prefetch(around, back = 24, ahead = 24) {
  return fetchSpan(addMonths(startOfMonth(around), -back), addMonths(startOfMonth(around), ahead + 1));
}

/** One request for [from, to) (whole months), stored month by month. */
async function fetchSpan(from, to) {
  const r = await api.get('events', { from, to }, { timeout: 30000 });
  const by = new Map(monthsOf(from, to).map((mk) => [mk, []]));
  for (const ev of r.events) {
    const d = eventDays(ev);
    const first = d.first < from ? from : d.first;
    for (let m = startOfMonth(first); m <= d.last && m < to; m = addMonths(m, 1)) by.get(monthKey(m))?.push(ev);
  }
  const now = Date.now();
  let changed = false;
  for (const [mk, evs] of by) {
    if (inflight.has(mk)) continue;
    const sig = sigOf(evs);
    if (months.has(mk) && months.get(mk).sig !== sig) changed = true;
    months.set(mk, { events: evs, at: now, sig, changed: false });
    store.put('ev:' + mk, evs);
  }
  setOnline(true);
  noteErrors(r.errors || []);
  if (changed) emit('events:changed');
}

/**
 * Reloads months (after a change, "refresh" by the user, or the regular
 * sync). With onlyIfChanged the views redraw only when something changed.
 */
export async function reload(from, to, force = false, { onlyIfChanged = false } = {}) {
  const mks = from ? monthsOf(from, to) : [...months.keys()];
  const rs = await Promise.all(mks.map((mk) => fetchMonth(mk, force).catch(() => null)));
  if (!onlyIfChanged || rs.some((r) => r && !r.offline && r.changed)) emit('events:changed');
}

/** Month keys loaded so far ("2026-03", ...). */
export const loadedMonths = () => [...months.keys()];

/** Forgets loaded months, so the next view loads them again. */
export function invalidate(from = null, to = null) {
  if (!from) {
    for (const v of months.values()) v.at = 0;
  } else {
    for (const mk of monthsOf(from, to)) if (months.has(mk)) months.get(mk).at = 0;
  }
}

export function clearMemory() {
  months.clear();
}

/** Simple search through what is loaded (offline friendly). */
export function search(text) {
  const q = text.trim().toLowerCase();
  if (q.length < 2) return [];
  const seen = new Set();
  const out = [];
  for (const { events } of months.values()) {
    for (const ev of events) {
      if (seen.has(ev.id) || !isVisible(ev.calendar)) continue;
      if ((ev.title + ' ' + ev.location + ' ' + ev.notes).toLowerCase().includes(q)) {
        seen.add(ev.id);
        out.push(ev);
      }
    }
  }
  return out.sort((a, b) => a.start.localeCompare(b.start));
}

export function find(id) {
  for (const { events } of months.values()) {
    const ev = events.find((e) => e.id === id);
    if (ev) return ev;
  }
  return null;
}
