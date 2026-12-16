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
import { startPolling, syncNow } from './data/sync.js';
import { haptic } from './core/haptics.js';
import { openMenu } from './ui/popmenu.js';

const boot = JSON.parse($('#boot')?.textContent || '{}');

async function loadStrings(lang) {
  const key = 'cal.i18n.' + lang + '.' + (boot.version || '');
  const fetchStrings = async () => {
    const r = await api.get('i18n', { lang });
    try {
      // One copy per language: older versions would fill the storage over time.
      for (const k of Object.keys(localStorage)) if (k !== key && k.startsWith('cal.i18n.' + lang + '.')) localStorage.removeItem(k);
      localStorage.setItem(key, JSON.stringify(r.strings));
    } catch { /* full */ }
    return r;
  };
  // Texts of this version on hand: start with them, no waiting for the network.
  const exact = localStorage.getItem(key);
  if (exact) {
    setStrings(lang, JSON.parse(exact));
    fetchStrings().catch(() => null);
    return;
  }
  // New version (the service worker normally has its texts already): ask,
  // but on a poor connection start with the texts of an older version
  // after a moment instead of waiting. The fresh ones follow when they come.
  const older = Object.keys(localStorage).filter((k) => k.startsWith('cal.i18n.' + lang + '.')).map((k) => localStorage.getItem(k))[0];
  const fresh = fetchStrings();
  const r = await Promise.race([
    fresh.catch(() => null),
    new Promise((res) => setTimeout(() => res(null), older ? 2500 : 10000)),
  ]);
  if (r) { setStrings(r.lang, r.strings); return; }
  setStrings(lang, older ? JSON.parse(older) : {});
  fresh.then((x) => setStrings(x.lang, x.strings), () => null);
}

/** Asks the server for the session; offline: false. Throws on other errors. */
async function freshSession() {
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
    return false;
  }
}

async function loadSession() {
  // A copy of the last session on this device: start with it at once and
  // check with the server alongside (it sends to the sign in page if needed).
  if (await store.unlockOffline()) {
    const s = await store.get('session').catch(() => null);
    if (s) {
      Object.assign(state, { user: s.user, prefs: s.prefs, version: s.version });
      freshSession().then((ok) => { if (ok) emit('state:prefs', {}); }, () => null);
      return true;
    }
  }
  if (await freshSession()) return true;
  if (!(await store.unlockOffline())) return false;
  const s = await store.get('session');
  if (!s) return false;
  Object.assign(state, { user: s.user, prefs: s.prefs, version: s.version, offlineStart: true });
  setOnline(false);
  return true;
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
  // Calendars from the copy first when there is one; fresh ones follow.
  if (!(await calendars.loadCached())) await calendars.load().catch((e) => toastError(e.message));
  else calendars.load().catch(() => null);

  wireShell();
  cal.init();
  // Every start begins today, in the preferred view (an old date in the address is ignored).
  cal.show(state.prefs.default_view || 'month', todayKey(), 0);
  document.body.classList.add('is-ready');

  openPageFromHash();
  window.addEventListener('hashchange', openPageFromHash);
  registerServiceWorker();
  keepStorage();
  startPolling();
  // Two years back and ahead in one go, so scrolling around needs no waiting.
  setTimeout(() => events.prefetch(todayKey()).catch(() => null), 1200);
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
  $('#menu-btn').addEventListener('click', (e) => {
    if (matchMedia('(max-width: 699px)').matches) mainMenu(e.currentTarget, shell);
    else shell.classList.toggle('side-open');
  });
  $('#side-scrim').addEventListener('click', closeSide);
  for (const b of document.querySelectorAll('.sidebar [data-page], .sidebar [data-nav], .sidebar .mm-day')) b.addEventListener('click', closeSide);
  on('nav:go', () => { if (matchMedia('(max-width: 1099px)').matches) closeSide(); });

  for (const b of document.querySelectorAll('[data-action="new"]')) b.addEventListener('click', () => openEditor({}));
  // A light tick for the controls of the frame.
  document.addEventListener('click', (e) => {
    const b = e.target.closest('.tab-btn, .fab, .view-btn, .menu-btn, .today-btn, .side-link, .tab, .segment, .switch');
    if (b) haptic(b.classList.contains('fab') ? 'medium' : 'light');
  });
  for (const b of document.querySelectorAll('[data-action="search"]')) b.addEventListener('click', () => emit('search:open'));
  for (const b of document.querySelectorAll('[data-page]')) b.addEventListener('click', () => openPage(b.dataset.page));
  $('#logout-btn').addEventListener('click', logout);
  $('#refresh-btn')?.addEventListener('click', manualRefresh);
  $('#offline-btn')?.addEventListener('click', () => toast(t('offline.banner'), { timeout: 3000 }));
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

/** Phones: the menu button opens a small menu instead of the side bar. */
function mainMenu(anchor, shell) {
  const view = (v) => ({ label: t('view.' + v), icon: v, checked: state.view === v, run: () => emit('nav:go', { view: v }) });
  openMenu(anchor, [
    view('day'), view('week'), view('month'), view('year'), view('agenda'),
    'sep',
    { label: t('vacation.title'), icon: 'sun', run: () => openPage('vacation') },
    { label: t('search.title'), icon: 'search', run: () => emit('search:open') },
    'sep',
    { label: t('settings.title'), icon: 'settings', run: () => openPage('settings') },
    state.user.admin ? { label: t('admin.title'), icon: 'shield', run: () => openPage('admin') } : null,
    { label: t('nav.logout'), icon: 'logout', run: logout },
  ], { label: t('nav.menu') });
}

function renderBanner() {
  const host = $('#banner');
  const items = [];
  // Offline is shown quietly, like a native app: a small cloud in the top
  // bar. A banner only when changes are waiting to be sent.
  const off = $('#offline-btn');
  if (off) off.hidden = state.online;
  if (!state.online) {
    if (queue.count()) items.push(h('div.banner.banner--offline', icon('cloud-off'), h('span', t('offline.banner') + ' ' + t('offline.waiting', queue.count()))));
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
    await syncNow({ full: true });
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

/**
 * Asks the browser to keep the offline copy even when the device runs low
 * on space. Only in the installed app: there it is granted without asking,
 * a browser tab could show a prompt.
 */
function keepStorage() {
  const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  if (installed && navigator.storage?.persist) navigator.storage.persisted().then((p) => p || navigator.storage.persist()).catch(() => null);
}

/**
 * Service worker, and updates of the app itself: the server installs new
 * versions on its own, the new service worker then takes over by itself
 * as soon as nothing is open (no sheet, nothing waiting to be saved), and
 * the page reloads in place.
 */
function registerServiceWorker() {
  if (!('serviceWorker' in navigator)) return;
  const hadController = !!navigator.serviceWorker.controller;
  let reloading = false;
  navigator.serviceWorker.addEventListener('controllerchange', () => { if (hadController && !reloading) { reloading = true; location.reload(); } });
  navigator.serviceWorker.register(api.baseUrl() + 'sw.js', { scope: api.baseUrl() }).then((reg) => {
    const activate = (w) => {
      const busy = () => document.querySelector('dialog[open]') || queue.count() > 0 || document.documentElement.classList.contains('is-dragging');
      const tryNow = () => {
        if (busy()) { setTimeout(tryNow, 4000); return; }
        w.postMessage('skipWaiting');
      };
      tryNow();
    };
    const watch = (w) => w?.addEventListener('statechange', () => { if (w.state === 'installed' && navigator.serviceWorker.controller) activate(w); });
    if (reg.waiting && navigator.serviceWorker.controller) activate(reg.waiting);
    reg.addEventListener('updatefound', () => watch(reg.installing));
    // Look for a new version now and then, and whenever the app comes back.
    const check = () => { if (document.visibilityState === 'visible') reg.update().catch(() => null); };
    setInterval(check, 5 * 60000);
    document.addEventListener('visibilitychange', check);
  }).catch(() => null);
}

start().catch((e) => {
  console.error(e);
  showFatal(t('error.server'));
});
