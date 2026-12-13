// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Haptic feedback, so taps feel like a native app. Android: the Vibration
// API. iPhone (Safari 18 and later): toggling a hidden <input switch>
// makes the Taptic Engine tick; it only works inside a user gesture, which
// is where all calls come from. Off in the settings or without touch.

import { state } from './state.js';

const PATTERN = { light: 6, select: 10, medium: 16, heavy: 24, success: [10, 70, 14], warn: [24, 60, 24] };
const TICKS = { success: 2, warn: 2 };
const coarse = matchMedia('(pointer: coarse)');
const ios = /iP(hone|ad|od)/.test(navigator.platform) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
let label = null;
let last = 0;

function tick() {
  if (!label) {
    const input = document.createElement('input');
    input.type = 'checkbox';
    input.setAttribute('switch', '');
    input.id = 'cal-haptic';
    input.tabIndex = -1;
    label = document.createElement('label');
    label.htmlFor = input.id;
    label.className = 'haptic-switch';
    label.setAttribute('aria-hidden', 'true');
    label.append(input);
    document.body.append(label);
  }
  label.click();
}

/** haptic('light' | 'select' | 'medium' | 'heavy' | 'success' | 'warn') */
export function haptic(kind = 'light') {
  if (state.prefs.haptics === false || !coarse.matches) return;
  const now = performance.now();
  if (now - last < 40) return; // no buzzing on fast repeats
  last = now;
  try {
    if (navigator.vibrate) {
      navigator.vibrate(PATTERN[kind] ?? PATTERN.light);
    } else if (ios) {
      tick();
      for (let i = 1; i < (TICKS[kind] || 1); i++) setTimeout(tick, 90 * i);
    }
  } catch { /* not allowed here */ }
}
