// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Admin area: users, registration and server policy, Google sign in,
// blocked addresses, system check, updates. It never shows anyone's
// calendars or accounts: the server does not have those keys.

import { h, icon, fill } from '../core/dom.js';
import { t, fdate } from '../core/i18n.js';
import * as api from '../core/api.js';
import { section, row, field, input, textarea, toggle, segmented, button, busy } from '../ui/form.js';
import { openSheet, confirmSheet, chooseSheet } from '../ui/sheet.js';
import { toast, toastError } from '../ui/toast.js';

const TABS = [['users', 'people'], ['settings', 'settings'], ['bans', 'block'], ['system', 'server']];

export function openAdmin(tab = 'users') {
  const nav = h('nav.tabs', { role: 'tablist' });
  const panel = h('div.tab-panel', { role: 'tabpanel' });
  const select = (id) => {
    for (const b of nav.children) b.setAttribute('aria-selected', b.dataset.tab === id ? 'true' : 'false');
    fill(panel, h('div.loading-line'));
    ({ users, settings, bans, system })[id](panel).catch((e) => fill(panel, h('p.notice.notice--error', e.message)));
  };
  for (const [id, ic] of TABS) nav.append(h('button.tab', { type: 'button', role: 'tab', dataset: { tab: id }, onclick: () => select(id) }, icon(ic), h('span', t('admin.tab.' + id))));
  openSheet({ title: t('admin.title'), body: h('div.page', nav, panel), size: 'full', className: 'sheet--page' });
  select(tab);
}

const when = (ts) => (ts ? fdate(new Date(ts * 1000).toISOString().slice(0, 10), { day: 'numeric', month: 'short', year: 'numeric' }) : '–');

async function users(host) {
  const r = await api.get('admin/users');
  const rows = r.users.map((u) => {
    const me = u.id === r.me;
    const badges = [
      u.role === 'admin' ? h('span.badge.badge--accent', t('admin.role_admin')) : null,
      u.status !== 'active' ? h('span.badge', { class: u.status === 'pending' ? 'badge--warn' : 'badge--bad' }, t('admin.status_' + u.status)) : null,
      u.totp ? h('span.badge', { title: t('security.totp_on') }, '2FA') : null,
      me ? h('span.badge', t('admin.you')) : null,
    ];
    return h('div.user-row',
      h('div.user-text', h('strong', u.username, ...badges),
        h('small', t('admin.user_meta', when(u.created_at), when(u.last_login_at)))),
      me ? null : button(t('admin.actions'), () => userActions(u, host), { kind: 'ghost', small: true, iconName: 'more' }));
  });
  fill(host,
    section(t('admin.users_count', r.users.length), h('div.user-list', rows)),
    h('p.muted.small', icon('shield'), ' ', t('admin.privacy')));
}

async function userActions(u, host) {
  const opts = [];
  if (u.status === 'pending') opts.push({ value: 'approve', label: t('admin.approve'), icon: 'check' });
  if (u.status === 'locked') opts.push({ value: 'unlock', label: t('admin.unlock'), icon: 'unlock' });
  if (u.status === 'active') opts.push({ value: 'lock', label: t('admin.lock'), hint: t('admin.lock_hint'), icon: 'lock' });
  opts.push(u.role === 'admin' ? { value: 'demote', label: t('admin.demote'), icon: 'user' } : { value: 'promote', label: t('admin.promote'), icon: 'shield' });
  opts.push({ value: 'reset', label: t('admin.reset'), hint: t('admin.reset_hint'), icon: 'key', danger: true });
  opts.push({ value: 'delete', label: t('admin.delete'), hint: t('admin.delete_hint'), icon: 'trash', danger: true });
  const action = await chooseSheet(u.username, opts);
  if (!action) return;
  let body = { id: u.id, action };
  if (action === 'reset') {
    const pw = await resetPassword(u);
    if (!pw) return;
    body.password = pw;
  } else if (action === 'delete' && !(await confirmSheet(t('admin.delete_confirm', u.username), { danger: true, ok: t('common.delete') }))) {
    return;
  }
  try {
    await api.post('admin/users/action', body);
    toast(t('admin.done'), { kind: 'ok' });
    await users(host);
  } catch (e) { toastError(e.message); }
}

function resetPassword(u) {
  return new Promise((resolve) => {
    let answer = null;
    const pw = input({ type: 'text', autocomplete: 'off', minlength: 12, value: suggestPassword() });
    openSheet({
      title: t('admin.reset'), size: 'small',
      body: [h('p.notice.notice--warn', t('admin.reset_warning', u.username)), field(t('admin.temp_password'), pw, t('admin.temp_password_hint'))],
      actions: [{ label: t('common.cancel'), kind: 'ghost' }, { label: t('admin.reset'), kind: 'danger', run: () => { answer = pw.value; } }],
      onClose: () => resolve(answer),
    });
  });
}

function suggestPassword() {
  const abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  return [...bytes].map((b) => abc[b % abc.length]).join('').replace(/(.{4})(?!$)/g, '$1-');
}

async function settings(host) {
  const r = await api.get('admin/settings');
  const s = r.settings;
  const save = async (changes) => {
    try { await api.post('admin/settings', changes); toast(t('settings.saved'), { kind: 'ok', timeout: 1500 }); } catch (e) { toastError(e.message); }
  };
  const domains = textarea({ rows: 3, placeholder: 'cloud.example.org\n*.example.net' });
  domains.value = s.custom_caldav_domains || '';
  const domainsField = field(t('admin.domains'), domains, t('admin.domains_hint'));
  domainsField.hidden = s.custom_caldav !== 'list';
  domains.addEventListener('change', () => save({ custom_caldav_domains: domains.value }));
  const policy = segmented([['on', t('admin.caldav_on')], ['list', t('admin.caldav_list')], ['off', t('admin.caldav_off')]], s.custom_caldav, (v) => {
    domainsField.hidden = v !== 'list';
    save({ custom_caldav: v });
  });
  const gid = input({ value: s.google_client_id, autocomplete: 'off', spellcheck: false });
  const gsecret = input({ type: 'password', autocomplete: 'off', placeholder: s.google_secret_set ? t('admin.secret_kept') : '' });
  const redirect = h('code.copyable', r.redirectUri);
  fill(host,
    section(t('admin.registration'),
      toggle(t('admin.registration_open'), s.registration_open, (v) => save({ registration_open: v }), t('admin.registration_hint'))),
    section(t('admin.caldav'), h('p.muted.small', t('admin.caldav_hint')), policy, domainsField),
    section(t('admin.google'),
      h('p.muted.small', t('admin.google_hint')),
      row(t('admin.redirect_uri'), redirect),
      field(t('admin.client_id'), gid),
      field(t('admin.client_secret'), gsecret, t('admin.client_secret_hint')),
      h('div.row-actions',
        button(t('common.save'), async (e) => {
          await busy(e.currentTarget, () => save({ google_client_id: gid.value.trim(), google_client_secret: gsecret.value }));
          gsecret.value = '';
          await settings(host);
        }, { kind: 'primary', small: true }),
        s.google_client_id ? button(t('admin.google_clear'), async () => {
          if (await confirmSheet(t('admin.google_clear_confirm'), { danger: true })) { await save({ google_clear: true }); await settings(host); }
        }, { kind: 'ghost-danger', small: true }) : null)),
    section(t('admin.extras'),
      toggle(t('admin.school_holidays'), s.school_holidays, (v) => save({ school_holidays: v }), t('admin.school_holidays_hint')),
      toggle(t('admin.update_check'), s.update_check, (v) => save({ update_check: v }), t('admin.update_check_hint')),
      toggle(t('admin.auto_update'), s.auto_update, (v) => save({ auto_update: v }), t('admin.auto_update_hint'))));
}

async function bans(host) {
  const r = await api.get('admin/bans');
  const rows = r.bans.map((b) => h('div.user-row',
    h('div.user-text', h('strong', b.key), h('small', t('admin.ban_meta', t('admin.scope.' + b.scope.split(':')[1]), b.fails, b.blocked_until ? new Date(b.blocked_until * 1000).toLocaleString() : '–'))),
    (b.scope.endsWith(':ip') || b.scope.endsWith(':net')) ? button(t('admin.unblock'), async () => {
      try { await api.post('admin/bans/unblock', { scope: b.scope, key: b.key }); await bans(host); } catch (e) { toastError(e.message); }
    }, { kind: 'ghost', small: true }) : null));
  fill(host, section(t('admin.bans'), h('p.muted.small', t('admin.bans_hint')), rows.length ? h('div.user-list', rows) : h('p.muted', t('admin.no_bans'))));
}

async function system(host) {
  const r = await api.get('admin/system');
  const list = h('ul.checklist', r.checks.map((c) => h('li.check-row', { class: 'check-row--' + c.state },
    h('span.check-dot', { 'aria-hidden': 'true' }), h('span.check-name', c.label), h('span.check-value', c.value),
    c.state !== 'ok' ? h('span.check-hint', c.hint) : null)));
  const upd = h('div.update-box', h('div.loading-line'));
  fill(host,
    section(t('admin.system'),
      row(t('about.version'), h('code', r.version)),
      row(t('admin.database'), h('code', r.db)),
      row(t('admin.users_total'), h('span', String(r.users))),
      list),
    section(t('admin.update'), upd));
  try {
    const u = await api.get('admin/update', null, { timeout: 0 });
    if (u.disabled) { fill(upd, h('p.muted.small', t('admin.update_disabled'))); return; }
    const autoLine = h('p.muted.small', u.auto ? t('admin.auto_update_on') : t('admin.auto_update_off'),
      u.last?.at ? ' ' + (u.last.ok ? t('admin.auto_update_last', u.last.to, new Date(u.last.at * 1000).toLocaleString()) : t('admin.auto_update_failed', new Date(u.last.at * 1000).toLocaleString())) : '');
    if (!u.newer) { fill(upd, h('p', icon('check'), ' ', t('admin.up_to_date', u.current)), autoLine); return; }
    fill(upd, autoLine,
      h('p', h('strong', t('admin.update_available', u.latest)), ' ', h('a', { href: u.url, target: '_blank', rel: 'noopener' }, t('admin.release_notes'))),
      u.notes ? h('pre.release-notes', u.notes) : null,
      u.install
        ? button(t('admin.update_install'), async (e) => {
          const btn = e.currentTarget; // gone after the await below
          if (!(await confirmSheet(t('admin.update_confirm', u.latest)))) return;
          await busy(btn, async () => {
            let version = null;
            try {
              version = (await api.post('admin/update')).version;
            } catch (err) {
              // The connection may drop on a long update (proxy time limit)
              // while the server finishes it: ask a few times what runs now.
              for (let i = 0; i < 12 && !version; i++) {
                await new Promise((r) => setTimeout(r, 5000));
                const now = await api.get('admin/update', null, { timeout: 0 }).catch(() => null);
                if (now && now.current === u.latest) version = now.current;
              }
              if (!version) { toastError(err.message); return; }
            }
            toast(t('admin.updated', version), { kind: 'ok' });
            setTimeout(() => location.reload(), 1500);
          });
        }, { kind: 'primary', small: true, iconName: 'download' })
        : h('p.muted.small', t('admin.update_manual')));
  } catch (e) {
    fill(upd, h('p.muted.small', t('admin.update_unreachable')));
  }
}
