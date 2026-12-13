// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Shared app state. Changes go through the setters, which announce them
// on the bus ("state:prefs", "state:view", ...), so views simply re-render.

import { emit } from './bus.js';
import * as api from './api.js';
import * as store from './store.js';
import { today } from './dates.js';

export const state = {
  user: { name: '', admin: false },
  prefs: {},
  version: '',
  view: 'week',
  date: '',
  online: navigator.onLine,
  offlineStart: false,
};

export const tz = () => state.prefs.timezone || 'Europe/Berlin';
export const todayKey = () => today(tz());

export function setView(view, date) {
  const changed = view !== state.view || (date && date !== state.date);
  if (view) state.view = view;
  if (date) state.date = date;
  if (changed) emit('state:view', { view: state.view, date: state.date });
}

/** Saves preference changes on the server and in the offline copy. */
export async function savePrefs(changes) {
  Object.assign(state.prefs, changes);
  applyTheme();
  emit('state:prefs', changes);
  const r = await api.post('prefs', { prefs: changes });
  state.prefs = r.prefs;
  await store.put('session', { user: state.user, prefs: state.prefs, version: state.version });
  return r.prefs;
}

export const DESIGNS = ['papier', 'klar', 'wald', 'mitternacht'];

/** Applies design (papier, klar, ...) and mode (auto, light, dark); see js/boot.js. */
export function applyTheme() {
  const theme = state.prefs.theme || 'auto';
  const design = DESIGNS.includes(state.prefs.design) ? state.prefs.design : 'papier';
  const root = document.documentElement;
  root.classList.remove('theme-auto', 'theme-light', 'theme-dark');
  root.classList.add('theme-' + theme);
  root.dataset.design = design;
  try {
    localStorage.setItem('cal.theme', theme);
    localStorage.setItem('cal.design', design);
  } catch { /* private mode */ }
  if (window.calApplyDark) window.calApplyDark();
  else root.classList.toggle('is-dark', theme === 'dark' || (theme === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches));
  // The browser bar takes the colour of the desk.
  const bg = getComputedStyle(root).getPropertyValue('--bg').trim() || '#efe8dc';
  for (const m of document.querySelectorAll('meta[name="theme-color"]')) m.remove();
  const meta = document.createElement('meta');
  meta.name = 'theme-color';
  meta.content = bg;
  document.head.append(meta);
}

export function setOnline(on) {
  if (state.online === on) return;
  state.online = on;
  emit('state:online', on);
}
