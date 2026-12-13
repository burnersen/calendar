// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Someone changed the event at the provider while it was being edited
// here (HTTP 412). Show both versions and let the user pick.

import { h } from '../core/dom.js';
import { t, fdate, ftime } from '../core/i18n.js';
import { openSheet } from '../ui/sheet.js';

function when(ev) {
  if (!ev) return '';
  if (ev.allDay) return fdate(ev.start, { weekday: 'short', day: 'numeric', month: 'short' });
  return fdate(ev.start, { weekday: 'short', day: 'numeric', month: 'short' }) + ', ' + ftime(ev.start) + '–' + ftime(ev.end);
}

function card(title, ev, deleted = false) {
  return h('div.conflict-card',
    h('h3', title),
    deleted ? h('p.muted', t('conflict.deleted_here'))
      : ev ? [h('p.conflict-title', ev.title || t('event.untitled')), h('p.muted', when(ev)), ev.location ? h('p.muted', ev.location) : null]
        : h('p.muted', t('conflict.gone')));
}

/** Resolves 'mine' or 'theirs'. */
export function resolveConflict(op, result) {
  return new Promise((resolve) => {
    let answer = 'theirs';
    const mine = op.kind === 'delete' ? null : { ...(result.server || {}), ...(op.payload.data || {}) };
    openSheet({
      title: t('conflict.title'),
      body: [
        h('p.sheet-text', t('conflict.text')),
        h('div.conflict-grid',
          card(t('conflict.mine'), mine, op.kind === 'delete'),
          card(t('conflict.theirs'), result.server)),
      ],
      actions: [
        { label: t('conflict.take_theirs'), kind: 'ghost', run: () => { answer = 'theirs'; } },
        { label: op.kind === 'delete' ? t('conflict.delete_anyway') : t('conflict.keep_mine'), kind: 'primary', run: () => { answer = 'mine'; } },
      ],
      onClose: () => resolve(answer),
    });
  });
}
