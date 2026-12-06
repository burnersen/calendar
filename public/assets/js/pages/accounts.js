// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Connected accounts: iCloud, Google, any CalDAV server. The passwords go
// straight to the server, which encrypts them with the user's key.

import { h, icon } from '../core/dom.js';
import { t, fdate } from '../core/i18n.js';
import * as api from '../core/api.js';
import { section, field, input, select, button, busy } from '../ui/form.js';
import { openSheet, confirmSheet } from '../ui/sheet.js';
import { toast, toastError } from '../ui/toast.js';
import { load as loadCalendars } from '../data/calendars.js';
import * as extras from '../data/extras.js';
import * as events from '../data/events.js';

const PROVIDER_ICON = { icloud: 'apple', google: 'google', caldav: 'server' };

export async function renderAccounts(host, params = {}) {
  if (params.connected) toast(t('accounts.connected'), { kind: 'ok' });
  if (params.error) toastError(t('oauth.' + params.error) !== 'oauth.' + params.error ? t('oauth.' + params.error) : t('oauth.failed'));
  const [list, prov] = await Promise.all([api.get('accounts'), api.get('providers')]);
  const cards = list.accounts.map((a) => accountCard(a, host));
  const add = h('div.provider-grid',
    providerButton('icloud', 'iCloud', t('accounts.icloud_hint'), () => icloudForm(host)),
    prov.available.includes('google')
      ? providerButton('google', 'Google', t('accounts.google_hint'), () => { location.href = api.baseUrl() + 'oauth/google/start'; })
      : null,
    prov.available.includes('caldav') ? providerButton('caldav', t('accounts.caldav'), t('accounts.caldav_hint'), () => caldavForm(host, prov.templates)) : null);
  host.replaceChildren(
    section(t('accounts.yours'), cards.length ? h('div.account-list', cards) : h('p.muted', t('accounts.none_yet'))),
    section(t('accounts.add'), add, prov.available.includes('google') ? null : h('p.muted.small', t('accounts.google_off'))),
    h('p.muted.small', icon('shield'), ' ', t('accounts.privacy')));
}

function providerButton(id, name, hint, run) {
  return h('button.provider', { type: 'button', onclick: run }, icon(PROVIDER_ICON[id] || 'server', 'provider-icon'), h('span', h('strong', name), h('small', hint)));
}

async function afterAccountChange(host) {
  events.clearMemory();
  extras.invalidate();
  await loadCalendars();
  await renderAccounts(host);
}

function accountCard(a, host) {
  const status = a.status === 'auth_error'
    ? h('span.status.status--bad', icon('alert'), t('accounts.status_auth'))
    : h('span.status.status--ok', icon('check'), t('accounts.status_ok'));
  const meta = [
    a.server || null,
    t('accounts.calendar_count', a.calendars),
    a.contacts ? t('accounts.with_contacts') : null,
    a.checkedAt ? t('accounts.checked', fdate(new Date(a.checkedAt * 1000).toISOString().slice(0, 16), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })) : null,
  ].filter(Boolean).join(' · ');
  return h('div.account-card', { class: a.status === 'auth_error' ? 'is-bad' : '' },
    icon(PROVIDER_ICON[a.provider] || 'server', 'provider-icon'),
    h('div.account-text', h('strong', a.label || a.provider), h('small', meta), status),
    h('div.account-actions',
      button(t('accounts.test'), async (e) => {
        await busy(e.currentTarget, async () => {
          try {
            const r = await api.post('accounts/refresh', { id: a.id });
            toast(t('accounts.test_ok', r.calendars), { kind: 'ok' });
            await afterAccountChange(host);
          } catch (err) { toastError(err.message); await renderAccounts(host); }
        });
      }, { kind: 'ghost', iconName: 'refresh', small: true }),
      button(t('common.rename'), () => renameAccount(a, host), { kind: 'ghost', iconName: 'edit', small: true }),
      a.status === 'auth_error' && a.provider === 'google'
        ? button(t('accounts.reconnect'), () => { location.href = api.baseUrl() + 'oauth/google/start'; }, { kind: 'primary', small: true })
        : null,
      button(t('common.remove'), async () => {
        if (!(await confirmSheet(t('accounts.remove_confirm', a.label || a.provider), { danger: true, ok: t('common.remove') }))) return;
        try {
          await api.post('accounts/delete', { id: a.id });
          toast(t('accounts.removed'), { kind: 'ok' });
          await afterAccountChange(host);
        } catch (err) { toastError(err.message); }
      }, { kind: 'ghost-danger', iconName: 'trash', small: true })));
}

function renameAccount(a, host) {
  const name = input({ value: a.label, maxlength: 80 });
  openSheet({
    title: t('common.rename'), size: 'small', body: field(t('accounts.label'), name),
    actions: [{ label: t('common.cancel'), kind: 'ghost' }, {
      label: t('common.save'), kind: 'primary', run: async () => {
        try { await api.post('accounts/rename', { id: a.id, label: name.value }); await afterAccountChange(host); return true; } catch (e) { toastError(e.message); return false; }
      },
    }],
  });
}

async function connect(sheet, host, body) {
  try {
    const r = await api.post('accounts', body);
    toast(t('accounts.connected_n', r.calendars), { kind: 'ok' });
    await afterAccountChange(host);
    return true;
  } catch (e) {
    sheet.body.querySelector('.form-error')?.remove();
    sheet.body.prepend(h('p.notice.notice--error.form-error', { role: 'alert' }, e.message));
    return false;
  }
}

function icloudForm(host) {
  const label = input({ value: 'iCloud', maxlength: 80 });
  const user = input({ type: 'email', autocomplete: 'off', autocapitalize: 'none', spellcheck: false, placeholder: 'name@icloud.com' });
  const pass = input({ type: 'password', autocomplete: 'off', placeholder: 'xxxx-xxxx-xxxx-xxxx' });
  const steps = h('ol.steps', [1, 2, 3, 4].map((i) => h('li', t('accounts.icloud_step' + i))));
  openSheet({
    title: t('accounts.connect_icloud'),
    body: [steps, field(t('accounts.apple_id'), user), field(t('accounts.app_password'), pass, t('accounts.app_password_hint')), field(t('accounts.label'), label)],
    actions: [{ label: t('common.cancel'), kind: 'ghost' }, {
      label: t('accounts.connect'), kind: 'primary', run: (s) => {
        if (!user.value || !pass.value) { (user.value ? pass : user).focus(); return false; }
        return connect(s, host, { provider: 'icloud', label: label.value, username: user.value.trim(), password: pass.value.trim() });
      },
    }],
  });
}

function caldavForm(host, templates) {
  const tpl = select([['', t('accounts.tpl_custom')], ...templates.map((x) => [x.id, x.name])], '');
  const hint = h('p.field-hint.tpl-hint');
  const url = input({ type: 'url', placeholder: 'https://cloud.example.org/remote.php/dav', autocomplete: 'off' });
  const label = input({ maxlength: 80, placeholder: t('accounts.label_placeholder') });
  const user = input({ autocomplete: 'off', autocapitalize: 'none', spellcheck: false });
  const pass = input({ type: 'password', autocomplete: 'off' });
  const auth = select([['any', t('accounts.auth_auto')], ['basic', 'Basic'], ['digest', 'Digest']], 'any');
  const urlField = field(t('accounts.server_url'), url, t('accounts.server_url_hint'));
  const current = () => templates.find((y) => y.id === tpl.value) || null;
  const sync = () => {
    const x = current();
    hint.textContent = x ? t(x.hint) : t('accounts.tpl_custom_hint');
    const needsServer = !x || x.url.includes('{server}');
    urlField.hidden = !needsServer;
    url.value = '';
    url.placeholder = x ? 'https://' + t('accounts.your_server') : 'https://cloud.example.org/remote.php/dav';
    urlField.querySelector('.field-label').textContent = x ? t('accounts.server_address') : t('accounts.server_url');
    if (x && (!label.value || templates.some((y) => y.name === label.value))) label.value = x.name;
  };
  // The full address: the template's pattern with the server filled in ({user} is filled by the server).
  const fullUrl = () => {
    const x = current();
    if (!x) return url.value.trim();
    let server = url.value.trim().replace(/\/+$/, '');
    if (server && !/^https?:\/\//i.test(server)) server = 'https://' + server;
    return x.url.replace('{server}', server);
  };
  tpl.addEventListener('change', sync);
  sync();
  openSheet({
    title: t('accounts.connect_caldav'),
    body: [field(t('accounts.provider'), tpl), hint, urlField, field(t('accounts.username'), user), field(t('accounts.password'), pass, t('accounts.password_hint')),
      field(t('accounts.label'), label), h('details.more', h('summary', t('accounts.advanced')), field(t('accounts.auth_type'), auth))],
    actions: [{ label: t('common.cancel'), kind: 'ghost' }, {
      label: t('accounts.connect'), kind: 'primary', run: (s) => {
        if (!user.value) { user.focus(); return false; }
        if (!urlField.hidden && !url.value.trim()) { url.focus(); return false; }
        return connect(s, host, { provider: 'caldav', template: tpl.value, url: fullUrl(), username: user.value.trim(), password: pass.value, auth_type: auth.value, label: label.value });
      },
    }],
  });
}
