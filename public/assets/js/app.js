// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Start of the app: texts, session, offline copy, calendars, then the
// calendar screen. Also wires the sidebar, banners, pages and the
// service worker.

import { h, $, icon, fill } from './core/dom.js';
import { setStrings, t, fdate } from './core/i18n.js';
import { on, emit } from './core/bus.js';
import * as api from './core/api.js';
import * as store from './core/store.js';
import { state, applyTheme, todayKey, setOnline } from './core/state.js';
import * as calendars from './data/calendars.js';
import * as queue from './data/queue.js';
import * as extras from './data/extras.js';
import * as events from './data/events.js';
import * as cal from './calendar.js';
import { resolveConflict } from './panels/conflict.js';
import { openEditor } from './panels/editor.js';
import { toast, toastError } from './ui/toast.js';
import { confirmSheet } from './ui/sheet.js';

const boot = JSON.parse($('#boot')?.textContent || '{}');

async function loadStrings(lang) {
  const key = 'cal.i18n.' + lang + '.' + (boot.version || '');
  try {
    const r = await api.get('i18n', { lang });
    setStrings(r.lang, r.strings);
    try { localStorage.setItem(key, JSON.stringify(r.strings)); } catch { /* full */ }
  } catch {
    const cached = localStorage.getItem(key) || Object.keys(localStorage).filter((k) => k.startsWith('cal.i18n.' + lang)).map((k) => localStorage.getItem(k))[0];
    setStrings(lang, cached ? JSON.parse(cached) : {});
  }
}

async function loadSession() {
  try {
    const s = await api.get('session');
    api.configure({ csrf: s.csrf });
    Object.assign(state, { user: s.user, prefs: s.prefs, version: s.version });
    await store.unlock(s.userTag, s.clientKey);
    await store.put('session', { user: s.user, prefs: s.prefs, version: s.version });
    setOnline(true);
    return true;
  } catch (e) {
    if (e.code === 'auth') { location.href = api.baseUrl() + 'login'; return false; }
    if (!e.offline) throw e;
    if (!(await store.unlockOffline())) return false;
    const s = await store.get('session');
    if (!s) return false;
    Object.assign(state, { user: s.user, prefs: s.prefs, version: s.version, offlineStart: true });
    setOnline(false);
    return true;
  }
}

async function start() {
  api.configure({ base: boot.base || '/' });
  window.CAL_LANGUAGES = boot.languages;
  const lang = boot.lang || document.documentElement.lang || 'de';
  await loadStrings(lang);
  if (!(await loadSession())) {
    showFatal(t('offline.no_copy'));
    return;
  }
  if (state.prefs.lang && state.prefs.lang !== lang) await loadStrings(state.prefs.lang);
  applyTheme();
  matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyTheme);

  await queue.init();
  queue.setConflictHandler(resolveConflict);
  await calendars.load().catch((e) => toastError(e.message));

  wireShell();
  cal.init();
  cal.renderCalendarList();
  const fromHash = cal.readHash();
  cal.show(fromHash?.view || state.prefs.default_view || 'week', fromHash?.date || todayKey(), 0);
  document.body.classList.add('is-ready');

  openPageFromHash();
  window.addEventListener('hashchange', openPageFromHash);
  registerServiceWorker();
  if (state.online) queue.flush();
  birthdayNotice();
}

function showFatal(text) {
  const stage = $('#stage');
  fill(stage, h('div.empty-state', icon('cloud-off', 'empty-icon'), h('p', text),
    h('a.btn.btn--primary', { href: api.baseUrl() + 'login' }, t('login.submit'))));
  document.body.classList.add('is-ready');
}

// --- shell

function wireShell() {
  $('#user-name').textContent = state.user.name;
  $('#nav-admin').hidden = !state.user.admin;
  const shell = $('.app-shell');
  const closeSide = () => shell.classList.remove('side-open');
  $('#menu-btn').addEventListener('click', () => shell.classList.toggle('side-open'));
  $('#side-scrim').addEventListener('click', closeSide);
  for (const b of document.querySelectorAll('.sidebar [data-page], .sidebar [data-nav], .sidebar .mm-day')) b.addEventListener('click', closeSide);
  on('nav:go', () => { if (matchMedia('(max-width: 1099px)').matches) closeSide(); });

  for (const b of document.querySelectorAll('[data-action="new"]')) b.addEventListener('click', () => openEditor({}));
  for (const b of document.querySelectorAll('[data-action="search"]')) b.addEventListener('click', () => emit('search:open'));
  for (const b of document.querySelectorAll('[data-page]')) b.addEventListener('click', () => openPage(b.dataset.page));
  $('#logout-btn').addEventListener('click', logout);
  $('#refresh-btn')?.addEventListener('click', manualRefresh);
  on('search:open', async () => (await import('./pages/search.js')).openSearch());
  on('page:open', (p) => openPage(p));

  // Banners: offline, account problems, waiting changes.
  on('state:online', renderBanner);
  on('queue:changed', renderBanner);
  on('events:errors', renderBanner);
  on('queue:flushed', () => { events.invalidate(); cal.refresh(); });
  on('queue:failed', ({ error }) => toastError(t('offline.failed', error.message)));
  on('auth:signed-out', () => { location.href = api.baseUrl() + 'login'; });
  on('net:online', () => { if (!state.online) { setOnline(true); queue.flush(); } });
  on('net:offline', () => setOnline(false));
  window.addEventListener('online', () => { queue.flush(); events.reload(state.range?.from, state.range?.to).catch(() => null); });
  window.addEventListener('offline', () => setOnline(false));
  setInterval(() => { if (queue.count()) queue.flush(); }, 30000);
  renderBanner();
}

function renderBanner() {
  const host = $('#banner');
  const items = [];
  if (!state.online) {
    items.push(h('div.banner.banner--offline', icon('cloud-off'),
      h('span', t('offline.banner') + (queue.count() ? ' ' + t('offline.waiting', queue.count()) : ''))));
  } else if (queue.count()) {
    items.push(h('div.banner', icon('sync'), h('span', t('offline.syncing', queue.count()))));
  }
  for (const e of events.errors()) {
    const acc = calendars.all().find((c) => c.account === e.account);
    const name = acc?.accountLabel || t('accounts.account');
    items.push(h('div.banner.banner--warn', icon('alert'),
      h('span', t('dav.banner.' + (e.reason === 'auth' ? 'auth' : 'other'), name)),
      h('button.btn.btn--small.btn--ghost', { type: 'button', onclick: () => openPage('accounts') }, t('accounts.open'))));
  }
  fill(host, ...items);
  host.hidden = items.length === 0;
}

async function manualRefresh(e) {
  const btn = e.currentTarget;
  btn.classList.add('is-spinning');
  try {
    events.invalidate();
    await Promise.all([calendars.load(), events.reload(state.range?.from, state.range?.to, true)]);
    extras.invalidate();
  } catch (err) {
    toastError(err.message);
  } finally {
    btn.classList.remove('is-spinning');
  }
}

async function openPage(name, params = {}) {
  if (['settings', 'general', 'display', 'calendars', 'accounts', 'security', 'about'].includes(name)) {
    (await import('./pages/settings.js')).openSettings(name === 'settings' ? 'general' : name, params);
  } else if (name === 'admin' && state.user.admin) {
    (await import('./pages/admin.js')).openAdmin();
  } else if (name === 'vacation') {
    (await import('./pages/vacation.js')).openVacation();
  }
}

/** "#accounts?connected=google" after the Google sign in, "#settings", "#vacation", ... */
function openPageFromHash() {
  const m = /^#(settings|accounts|security|calendars|vacation|admin)(?:\?(.*))?$/.exec(location.hash);
  if (!m) return;
  const params = Object.fromEntries(new URLSearchParams(m[2] || ''));
  history.replaceState(null, '', '#' + state.view + '/' + state.date);
  openPage(m[1], params);
}

async function logout() {
  if (queue.count() && !(await confirmSheet(t('offline.logout_warning', queue.count()), { danger: true, ok: t('nav.logout') }))) return;
  await store.wipe(true).catch(() => null);
  const form = h('form', { method: 'post', action: api.baseUrl() + 'logout' }, h('input', { type: 'hidden', name: '_csrf', value: api.csrfToken() }));
  document.body.append(form);
  form.submit();
}

function birthdayNotice() {
  const days = Number(state.prefs.birthday_notice_days) || 0;
  if (!days || !state.prefs.show_birthdays) return;
  const mark = 'cal.bdnotice.' + todayKey();
  if (localStorage.getItem(mark)) return;
  extras.loadBirthdays().then(() => {
    const soon = extras.upcomingBirthdays(todayKey(), days + 1);
    if (!soon.length) return;
    localStorage.setItem(mark, '1');
    const text = soon.slice(0, 3).map((b) => b.name + ' (' + (b.date === todayKey() ? t('day.today') : fdate(b.date, { weekday: 'short', day: 'numeric', month: 'short' })) + ')').join(', ');
    toast(t('birthday.soon', text), { timeout: 9000 });
  }).catch(() => null);
}

function registerServiceWorker() {
  if (!('serviceWorker' in navigator)) return;
  navigator.serviceWorker.register(api.baseUrl() + 'sw.js', { scope: api.baseUrl() }).then((reg) => {
    reg.addEventListener('updatefound', () => {
      const w = reg.installing;
      w?.addEventListener('statechange', () => {
        if (w.state === 'installed' && navigator.serviceWorker.controller) {
          toast(t('app.update_ready'), { timeout: 0, action: { label: t('app.reload'), run: () => { w.postMessage('skipWaiting'); } } });
        }
      });
    });
  }).catch(() => null);
  // Reload only when an update takes over, not on the very first install.
  const hadController = !!navigator.serviceWorker.controller;
  let reloading = false;
  navigator.serviceWorker.addEventListener('controllerchange', () => { if (hadController && !reloading) { reloading = true; location.reload(); } });
}

start().catch((e) => {
  console.error(e);
  showFatal(t('error.server'));
});
