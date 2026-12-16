// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Changes made while offline. They are kept (encrypted) in IndexedDB, shown
// at once on top of the loaded events, and sent in order when the
// connection is back. A conflict (someone changed the event meanwhile) is
// handed to the user to decide.

import * as api from '../core/api.js';
import * as store from '../core/store.js';
import { emit } from '../core/bus.js';

let pending = [];
let flushing = false;
let conflictHandler = async () => 'theirs';

export async function init() {
  pending = await store.queueAll();
  emit('queue:changed', pending.length);
}

export const count = () => pending.length;
export const setConflictHandler = (fn) => { conflictHandler = fn; };

/**
 * op: { kind: 'save'|'delete', payload: {...api body}, preview?: event, target?: {calendar, href, id, scope, occurrenceStart} }
 */
export async function add(op) {
  await store.queueAdd({ ...op, at: Date.now() });
  pending = await store.queueAll();
  emit('queue:changed', pending.length);
}

function hides(t, ev) {
  if (!t || !t.href || ev.calendar !== t.calendar || ev.href !== t.href) return false;
  if (t.scope === 'all') return true;
  if (t.scope === 'following') return ev.start >= t.occurrenceStart;
  return ev.id === t.id;
}

/** The loaded events with the queued changes applied, so offline edits show right away. */
export function overlay(events) {
  if (!pending.length) return events;
  let out = events;
  for (const op of pending) {
    if (op.target) out = out.filter((ev) => !hides(op.target, ev));
    if (op.kind === 'save' && op.preview) out = out.concat([{ ...op.preview, pending: true, id: 'pending-' + op.id }]);
  }
  return out;
}

/** Sends the queue. Stops at the first network failure and tries again later. */
export async function flush() {
  if (flushing || !pending.length) return;
  flushing = true;
  let changed = false;
  try {
    for (const op of await store.queueAll()) {
      let r;
      try {
        r = await api.post(op.kind === 'delete' ? 'events/delete' : 'events/save', op.payload, { timeout: 15000 });
      } catch (e) {
        if (e.offline) break;
        emit('queue:failed', { op, error: e });
        await store.queueRemove(op.id);
        changed = true;
        continue;
      }
      if (r.ok === false && r.error === 'conflict') {
        const choice = await conflictHandler(op, r);
        if (choice === 'mine') {
          try {
            await api.post(op.kind === 'delete' ? 'events/delete' : 'events/save', { ...op.payload, etag: r.etag });
          } catch (e) {
            if (e.offline) break;
            emit('queue:failed', { op, error: e });
          }
        }
      }
      await store.queueRemove(op.id);
      changed = true;
    }
  } finally {
    pending = await store.queueAll();
    flushing = false;
    emit('queue:changed', pending.length);
    if (changed) emit('queue:flushed');
  }
}
