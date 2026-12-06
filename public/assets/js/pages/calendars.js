// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Which calendars are shown, which one holds vacation, new calendars.

import { h } from '../core/dom.js';
import { t } from '../core/i18n.js';
import * as api from '../core/api.js';
import { state, savePrefs } from '../core/state.js';
import { section, row, select, toggle, field, input, button, busy } from '../ui/form.js';
import { toast, toastError } from '../ui/toast.js';
import { grouped, writable, load as loadCalendars } from '../data/calendars.js';
import { openSheet } from '../ui/sheet.js';

const COLORS = ['#b5654a', '#c98a2e', '#7d9a4e', '#3f8f7a', '#3d7fb0', '#6a64b8', '#a45a9a', '#8a7f74'];

export function renderCalendars(host) {
  const groups = grouped();
  const vac = select([['', t('settings.same_as_default')], ...writable().map((c) => [c.key, c.name + (c.accountLabel ? ' · ' + c.accountLabel : '')])], state.prefs.vacation_calendar);
  vac.addEventListener('change', () => savePrefs({ vacation_calendar: vac.value }).then(() => toast(t('settings.saved'), { kind: 'ok', timeout: 1500 })).catch((e) => toastError(e.message)));

  const lists = groups.map((g) => section(g.label || g.provider,
    ...g.calendars.map((c) => {
      const hidden = (state.prefs.hidden_calendars || []).includes(c.key);
      const tg = toggle(c.name, !hidden, (on) => {
        const set = new Set(state.prefs.hidden_calendars || []);
        if (on) set.delete(c.key); else set.add(c.key);
        savePrefs({ hidden_calendars: [...set] }).catch((e) => toastError(e.message));
      }, c.writable ? '' : t('event.readonly'));
      tg.classList.add('cal-toggle');
      tg.style.setProperty('--c', c.color);
      return tg;
    }),
    h('div.row-actions', button(t('calendars.create'), () => createCalendar(g, host), { kind: 'ghost', iconName: 'plus', small: true }))));

  host.replaceChildren(
    groups.length ? null : h('p.notice', t('accounts.none_yet')),
    ...lists,
    section(t('vacation.title'), row(t('settings.vacation_calendar'), vac, t('settings.vacation_calendar_hint'))),
    section(t('calendars.cache'),
      h('p.muted.small', t('calendars.cache_hint')),
      h('div.row-actions', button(t('calendars.reload_all'), async (e) => {
        await busy(e.currentTarget, async () => {
          try {
            await api.post('cache/reset');
            location.reload();
          } catch (err) { toastError(err.message); }
        });
      }, { iconName: 'refresh', small: true }))));
}

function createCalendar(group, host) {
  const name = input({ maxlength: 80, required: true });
  let color = COLORS[0];
  const swatches = h('div.swatches', COLORS.map((c) => {
    const b = h('button.swatch', { type: 'button', 'aria-label': c, 'aria-pressed': c === color ? 'true' : 'false', style: { '--c': c }, onclick: () => {
      color = c;
      for (const s of swatches.children) s.setAttribute('aria-pressed', s === b ? 'true' : 'false');
    } });
    return b;
  }));
  openSheet({
    title: t('calendars.create'),
    size: 'small',
    body: [field(t('calendars.name'), name), h('div.field', h('span.field-label', t('calendars.color')), swatches)],
    actions: [
      { label: t('common.cancel'), kind: 'ghost' },
      {
        label: t('common.create'), kind: 'primary', run: async () => {
          if (!name.value.trim()) { name.focus(); return false; }
          try {
            const r = await api.post('calendars/create', { account: group.account, name: name.value.trim(), color });
            if (!r.ok) { toastError(t('calendars.create_unsupported')); return false; }
            await loadCalendars();
            renderCalendars(host);
            toast(t('calendars.created'), { kind: 'ok' });
            return true;
          } catch (e) { toastError(e.message); return false; }
        },
      },
    ],
  });
}
