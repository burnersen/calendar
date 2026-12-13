// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Keeps the screen in step with the calendar servers: a quiet check every
// 30 seconds while the app is open, a fresh one when it comes back to the
// front, and on pull to refresh. The server only asks the providers what
// changed (ctag / sync token), so this stays cheap; views redraw only when
// something really changed.

import * as events from './events.js';
import * as calendars from './calendars.js';
import * as extras from './extras.js';
import { state } from '../core/state.js';
import { emit } from '../core/bus.js';

const POLL_MS = 30000;
let running = null;
let lastRun = 0;
let started = false;

/** Months the screen shows: the current range plus the month of the selected day. */
function shownRange() {
  const r = state.range;
  if (!r) return null;
  const m0 = (state.date || r.from).slice(0, 8) + '01';
  const from = r.from < m0 ? r.from : m0;
  return { from, to: r.to };
}

/**
 * Checks for changes now. force: ask the providers even if the server
 * checked a moment ago (pull to refresh, app back in front).
 */
export function syncNow({ force = false, full = false } = {}) {
  if (running) return running;
  running = (async () => {
    try {
      const r = shownRange();
      if (full) {
        events.invalidate();
        await Promise.all([calendars.load(), events.reload(r?.from, r?.to, true)]);
        extras.invalidate();
      } else {
        await events.reload(r?.from, r?.to, force, { onlyIfChanged: true });
      }
      emit('sync:done');
    } finally {
      lastRun = Date.now();
      running = null;
    }
  })();
  return running;
}

export function startPolling() {
  if (started) return;
  started = true;
  const visible = () => document.visibilityState === 'visible';
  setInterval(() => {
    if (visible() && state.online && Date.now() - lastRun > POLL_MS - 2000) syncNow().catch(() => null);
  }, POLL_MS);
  const back = () => {
    if (!visible()) return;
    // Older months come fresh when they are shown again.
    events.invalidate();
    if (Date.now() - lastRun > 3000) syncNow({ force: true }).catch(() => null);
  };
  document.addEventListener('visibilitychange', back);
  window.addEventListener('pageshow', (e) => { if (e.persisted) back(); });
  window.addEventListener('focus', () => { if (Date.now() - lastRun > 15000) back(); });
}
