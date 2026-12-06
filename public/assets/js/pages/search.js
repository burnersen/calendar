// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Search through the events of the last and next months (also offline).

import { h, debounce } from '../core/dom.js';
import { t, fdate, ftime } from '../core/i18n.js';
import { state, todayKey } from '../core/state.js';
import * as D from '../core/dates.js';
import * as events from '../data/events.js';
import { openSheet } from '../ui/sheet.js';
import { openDetail } from '../panels/detail.js';
import { paint, eventTitle } from '../views/common.js';

export function openSearch() {
  const q = h('input.input.input--search', { type: 'search', placeholder: t('search.placeholder'), autocomplete: 'off', enterkeyhint: 'search' });
  const results = h('div.search-results', h('p.muted', t('search.hint')));
  const sheet = openSheet({ title: t('search.title'), body: [q, results], size: 'wide', className: 'sheet--search' });
  // Load a year around today in the background, so the search has something to look through.
  const base = state.date || todayKey();
  const loading = events.range(D.addMonths(D.startOfMonth(base), -6), D.addMonths(D.startOfMonth(base), 7)).catch(() => null);
  const run = debounce(async () => {
    await loading;
    const found = events.search(q.value).slice(0, 100);
    if (q.value.trim().length < 2) { results.replaceChildren(h('p.muted', t('search.hint'))); return; }
    if (!found.length) { results.replaceChildren(h('p.muted', t('search.none'))); return; }
    results.replaceChildren(...found.map((ev) => paint(h('button.agenda-item', {
      type: 'button',
      onclick: () => { sheet.close(); openDetail(ev); },
    },
    h('span.agenda-time', h('strong', fdate(ev.start, { day: 'numeric', month: 'short' })), h('small', fdate(ev.start, { year: 'numeric' }))),
    h('span.agenda-dot'),
    h('span.agenda-text', h('span.agenda-title', eventTitle(ev)), h('span.agenda-loc', (ev.allDay ? t('event.all_day') : ftime(ev.start)) + (ev.location ? ' · ' + ev.location : '')))), ev)));
  }, 150);
  q.addEventListener('input', run);
  setTimeout(() => q.focus(), 60);
}
