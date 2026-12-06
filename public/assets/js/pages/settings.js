// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The settings page: tabs, each tab is its own module.

import { h, icon } from '../core/dom.js';
import { t } from '../core/i18n.js';
import { openSheet } from '../ui/sheet.js';
import { renderGeneral, renderDisplay } from './general.js';
import { renderCalendars } from './calendars.js';
import { renderAccounts } from './accounts.js';
import { renderSecurity } from './security.js';
import { renderAbout } from './about.js';

const TABS = [
  ['general', 'settings', renderGeneral],
  ['display', 'eye', renderDisplay],
  ['calendars', 'calendar', renderCalendars],
  ['accounts', 'cloud', renderAccounts],
  ['security', 'shield', renderSecurity],
  ['about', 'info', renderAbout],
];

export function openSettings(tab = 'general', params = {}) {
  const nav = h('nav.tabs', { role: 'tablist' });
  const panel = h('div.tab-panel', { role: 'tabpanel' });
  const body = h('div.page', nav, panel);
  const select = (id) => {
    for (const b of nav.children) b.setAttribute('aria-selected', b.dataset.tab === id ? 'true' : 'false');
    panel.replaceChildren(h('div.loading-line'));
    const entry = TABS.find((x) => x[0] === id) || TABS[0];
    Promise.resolve(entry[2](panel, params)).catch((e) => {
      panel.replaceChildren(h('p.notice.notice--error', e.message || t('error.server')));
    });
    params = {};
  };
  for (const [id, ic] of TABS) {
    nav.append(h('button.tab', { type: 'button', role: 'tab', dataset: { tab: id }, onclick: () => select(id) }, icon(ic), h('span', t('settings.tab.' + id))));
  }
  openSheet({ title: t('settings.title'), body, size: 'full', className: 'sheet--page' });
  select(tab);
}
