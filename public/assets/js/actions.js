// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Everything that changes events: save, move, delete. Asks which part of
// a series is meant, handles conflicts and offline queuing, and offers
// Undo where that is safe.

import * as api from './core/api.js';
import { emit } from './core/bus.js';
import { t } from './core/i18n.js';
import { state } from './core/state.js';
import * as events from './data/events.js';
import * as queue from './data/queue.js';
import { toast, toastError } from './ui/toast.js';
import { chooseSheet, confirmSheet } from './ui/sheet.js';
import { resolveConflict } from './panels/conflict.js';

/** The editable fields of a loaded event, as the save API expects them. */
export function dataOf(ev) {
  return {
    title: ev.title, location: ev.location, notes: ev.notes, url: ev.url,
    allDay: ev.allDay, start: ev.start, end: ev.end, alarms: ev.alarms, busy: ev.busy,
    rrule: ev.rrule && !ev.rrule.complex ? { ...ev.rrule } : null,
    vacation: ev.vacation,
  };
}

/** For a recurring event: which occurrences? Resolves 'single' | 'following' | 'all' or null (cancelled). */
export async function askScope(ev, verb = 'edit') {
  if (!ev || !ev.recurring) return 'all';
  return chooseSheet(t(verb === 'delete' ? 'series.delete_title' : 'series.edit_title'), [
    { value: 'single', label: t('series.single'), hint: t('series.single_hint'), icon: 'event' },
    { value: 'following', label: t('series.following'), hint: t('series.following_hint'), icon: 'forward' },
    { value: 'all', label: t('series.all'), hint: t('series.all_hint'), icon: 'repeat', danger: verb === 'delete' },
  ]);
}

function targetOf(ev, scope) {
  return ev ? { calendar: ev.calendar, href: ev.href, id: ev.id, scope, occurrenceStart: ev.start } : null;
}

async function afterChange() {
  events.invalidate();
  const r = state.range;
  await events.reload(r?.from, r?.to);
  emit('events:changed');
}

function friendly(e) {
  return e?.message && e.message !== e.code ? e.message : t('error.server');
}

/**
 * Saves new or changed data.
 * opts: { calendar (new events), target (move to another calendar), scope, quiet }
 * Resolves true when saved (or queued offline), false when not.
 */
export async function save(original, data, opts = {}) {
  const scope = opts.scope || 'all';
  const payload = {
    calendar: original ? original.calendar : opts.calendar,
    href: original?.href || undefined,
    // New events carry their own ID: if the answer gets lost on a bad
    // connection and the change is sent again, no second event appears.
    uid: original?.href ? undefined : crypto.randomUUID(),
    etag: opts.noEtag ? undefined : original?.etag || undefined,
    occurrence: original?.occurrence || undefined,
    scope,
    target: opts.target && opts.target !== (original?.calendar || opts.calendar) ? opts.target : undefined,
    data,
  };
  try {
    let r = await api.post('events/save', payload, { timeout: 15000 });
    if (r.ok === false && r.error === 'conflict') {
      const choice = await resolveConflict({ kind: 'save', payload }, r);
      if (choice === 'mine') r = await api.post('events/save', { ...payload, etag: r.etag });
      else { await afterChange(); return false; }
      if (r.ok === false) { toastError(t('conflict.again')); await afterChange(); return false; }
    }
    await afterChange();
    if (!opts.quiet) toast(t(original ? 'event.saved' : 'event.created'), { kind: 'ok', timeout: 2500 });
    return true;
  } catch (e) {
    if (e.offline) {
      const preview = { ...(original || {}), ...data, calendar: opts.target || payload.calendar, href: original?.href || '', recurring: false, readonly: false };
      await queue.add({ kind: 'save', payload, preview, target: targetOf(original, scope) });
      emit('events:changed');
      toast(t('offline.queued'), { timeout: 4000 });
      return true;
    }
    toastError(friendly(e));
    return false;
  }
}

/** Drag and drop or resize: new times, same everything else. Offers Undo. */
export async function move(ev, start, end, allDay) {
  if (ev.readonly) { toastError(t('event.readonly')); return false; }
  const scope = await askScope(ev, 'edit');
  if (!scope) { emit('events:changed'); return false; }
  const data = { start, end, allDay };
  const ok = await save(ev, data, { scope, quiet: true });
  if (ok && scope !== 'following') {
    toast(t('event.moved'), {
      action: { label: t('common.undo'), run: () => save(ev, { start: ev.start, end: ev.end, allDay: ev.allDay }, { scope, quiet: true, noEtag: true }) },
    });
  }
  return ok;
}

export async function remove(ev) {
  if (ev.readonly) { toastError(t('event.readonly')); return false; }
  let scope = 'all';
  if (ev.recurring) {
    scope = await askScope(ev, 'delete');
    if (!scope) return false;
  } else if (!(await confirmSheet(t('event.delete_confirm', ev.title || t('event.untitled')), { ok: t('common.delete'), danger: true }))) {
    return false;
  }
  const payload = { calendar: ev.calendar, href: ev.href, etag: ev.etag, occurrence: ev.occurrence || undefined, scope };
  try {
    const r = await api.post('events/delete', payload, { timeout: 15000 });
    if (r.ok === false && r.error === 'conflict') {
      const choice = await resolveConflict({ kind: 'delete', payload }, r);
      if (choice === 'mine') await api.post('events/delete', { ...payload, etag: r.etag });
    }
    await afterChange();
    if (!ev.recurring) {
      toast(t('event.deleted'), { action: { label: t('common.undo'), run: () => save(null, dataOf(ev), { calendar: ev.calendar }) } });
    } else {
      toast(t('event.deleted'), { timeout: 2500 });
    }
    return true;
  } catch (e) {
    if (e.offline) {
      await queue.add({ kind: 'delete', payload, target: targetOf(ev, scope) });
      emit('events:changed');
      toast(t('offline.queued'));
      return true;
    }
    toastError(friendly(e));
    return false;
  }
}
