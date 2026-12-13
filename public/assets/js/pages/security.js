// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Password, two-factor sign in, recovery code, sessions, deleting the account.

import { h, icon, fill } from '../core/dom.js';
import { t } from '../core/i18n.js';
import * as api from '../core/api.js';
import * as store from '../core/store.js';
import { section, field, input, button, busy } from '../ui/form.js';
import { openSheet, confirmSheet, passwordSheet } from '../ui/sheet.js';
import { toast, toastError } from '../ui/toast.js';

export async function renderSecurity(host) {
  const st = await api.get('security/status');
  fill(host,
    section(t('security.password'), passwordForm()),
    section(t('security.totp'),
      h('p.muted.small', t('security.totp_hint')),
      st.totp
        ? h('div.row-actions', h('span.status.status--ok', icon('check'), t('security.totp_on')),
          button(t('security.totp_disable'), () => disableTotp(host), { kind: 'ghost-danger', small: true }))
        : h('div.row-actions', h('span.status', t('security.totp_off')),
          button(t('security.totp_enable'), () => setupTotp(host), { kind: 'primary', small: true, iconName: 'shield' }))),
    section(t('security.recovery'),
      h('p.muted.small', t('security.recovery_hint')),
      h('div.row-actions', button(t('security.recovery_new'), newRecovery, { kind: 'ghost', small: true, iconName: 'key' }))),
    section(t('security.sessions'),
      h('p.muted.small', t('security.sessions_hint')),
      h('div.row-actions', button(t('security.sign_out_all'), signOutAll, { kind: 'ghost', small: true, iconName: 'logout' }))),
    section(t('security.delete'),
      h('p.muted.small', t('security.delete_hint')),
      h('div.row-actions', button(t('security.delete_account'), deleteAccount, { kind: 'ghost-danger', small: true, iconName: 'trash' }))));
}

function passwordForm() {
  const old = input({ type: 'password', autocomplete: 'current-password' });
  const pw1 = input({ type: 'password', autocomplete: 'new-password', minlength: 12 });
  const pw2 = input({ type: 'password', autocomplete: 'new-password', minlength: 12 });
  const save = button(t('pw.change_submit'), async () => {
    if (pw1.value !== pw2.value) { toastError(t('pw.mismatch')); return; }
    await busy(save, async () => {
      try {
        await api.post('security/password', { old: old.value, new: pw1.value });
        old.value = ''; pw1.value = ''; pw2.value = '';
        toast(t('security.password_changed'), { kind: 'ok' });
      } catch (e) { toastError(e.message); }
    });
  }, { kind: 'primary', small: true });
  return h('form.stack', { onsubmit: (e) => { e.preventDefault(); save.click(); } },
    field(t('pw.old'), old), field(t('pw.new'), pw1, t('pw.hint')), field(t('pw.repeat'), pw2), h('div.row-actions', save));
}

async function setupTotp(host) {
  let r;
  try { r = await api.post('security/totp/setup'); } catch (e) { toastError(e.message); return; }
  // The QR code is an SVG from our own server; shown as an image it cannot run anything.
  const qr = h('img.qr', { alt: t('security.qr_alt'), src: 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(r.qr))) });
  const secret = h('code.secret', r.secret.replace(/(.{4})/g, '$1 ').trim());
  const code = input({ inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: 8, class: 'input--code' });
  openSheet({
    title: t('security.totp_enable'),
    body: [h('ol.steps', h('li', t('security.totp_step1')), h('li', t('security.totp_step2'))), h('div.qr-box', qr, secret), field(t('totp.code'), code)],
    actions: [{ label: t('common.cancel'), kind: 'ghost' }, {
      label: t('security.totp_confirm'), kind: 'primary', run: async () => {
        try {
          await api.post('security/totp/enable', { code: code.value });
          toast(t('security.totp_enabled'), { kind: 'ok' });
          await renderSecurity(host);
          return true;
        } catch (e) { toastError(e.message); return false; }
      },
    }],
  });
}

async function disableTotp(host) {
  const pw = await passwordSheet(t('security.totp_disable'), t('security.confirm_password'));
  if (!pw) return;
  try {
    await api.post('security/totp/disable', { password: pw });
    toast(t('security.totp_disabled'), { kind: 'ok' });
    await renderSecurity(host);
  } catch (e) { toastError(e.message); }
}

async function newRecovery() {
  const pw = await passwordSheet(t('security.recovery_new'), t('security.recovery_new_hint'));
  if (!pw) return;
  try {
    const r = await api.post('security/recovery', { password: pw });
    const codeEl = h('p.recovery-code', { translate: 'no' }, String(r.code).split('-').map((part, i, all) => h('span', part + (i < all.length - 1 ? '-' : ''))));
    openSheet({
      title: t('recovery.title'),
      dismissable: false,
      body: [h('p.sheet-text', t('recovery.explain')), codeEl, h('p.muted.small', t('recovery.warning'))],
      actions: [
        { label: t('common.copy'), kind: 'ghost', icon: 'copy', run: async () => { try { await navigator.clipboard.writeText(r.code); toast(t('common.copied'), { kind: 'ok', timeout: 1500 }); } catch { /* no clipboard */ } return false; } },
        { label: t('recovery.saved'), kind: 'primary' },
      ],
    });
  } catch (e) { toastError(e.message); }
}

async function signOutAll() {
  if (!(await confirmSheet(t('security.sign_out_all_confirm'), { ok: t('security.sign_out_all') }))) return;
  try {
    await api.post('security/sign-out-everywhere');
  } catch { /* signed out anyway */ }
  await store.wipe(true);
  location.href = api.baseUrl() + 'login';
}

async function deleteAccount() {
  if (!(await confirmSheet(t('security.delete_confirm'), { danger: true, ok: t('security.delete_account') }))) return;
  const pw = await passwordSheet(t('security.delete_account'), t('security.confirm_password'));
  if (!pw) return;
  try {
    await api.post('security/delete-account', { password: pw });
    await store.wipe(true);
    location.href = api.baseUrl() + 'login';
  } catch (e) { toastError(e.message); }
}
