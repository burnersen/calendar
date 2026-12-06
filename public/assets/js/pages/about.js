// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Version, offline copy, keyboard shortcuts, licence.

import { h } from '../core/dom.js';
import { t } from '../core/i18n.js';
import { state } from '../core/state.js';
import * as store from '../core/store.js';
import { section, row, button } from '../ui/form.js';
import { confirmSheet } from '../ui/sheet.js';
import { toast } from '../ui/toast.js';
import * as queue from '../data/queue.js';

export function renderAbout(host) {
  const keys = [['←  →', t('keys.turn')], ['T', t('keys.today')], ['D W M Y A', t('keys.views')], ['N', t('keys.new')], ['/', t('keys.search')]];
  host.replaceChildren(
    section(t('about.app'),
      row(t('about.version'), h('code', state.version || 'dev')),
      row(t('about.source'), h('a', { href: 'https://github.com/burnersen/calendar', target: '_blank', rel: 'noopener' }, 'github.com/burnersen/calendar')),
      h('p.muted.small', t('about.license'))),
    section(t('about.offline'),
      h('p.muted.small', t('about.offline_hint')),
      row(t('about.pending'), h('span', String(queue.count()))),
      h('div.row-actions', button(t('about.clear_offline'), async () => {
        if (!(await confirmSheet(t('about.clear_offline_confirm'), { danger: true, ok: t('common.delete') }))) return;
        await store.wipe(false);
        toast(t('about.cleared'), { kind: 'ok' });
      }, { kind: 'ghost', iconName: 'trash', small: true }))),
    section(t('about.keys'), h('dl.keys', keys.map(([k, v]) => [h('dt', h('kbd', k)), h('dd', v)]))),
    section(t('about.privacy'), h('p.muted.small', t('about.privacy_text'))));
}
