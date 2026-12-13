// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Runs first, before anything is painted (a classic script in <head>):
// picks light or dark for the chosen design, so no page flashes in the
// wrong colours, and stops the browser zoom so the app feels native.
(function () {
  var root = document.documentElement;
  var store = null;
  try { store = window.localStorage; } catch (e) { /* private mode */ }
  var designs = ['papier', 'klar', 'wald', 'mitternacht'];
  // Pages without the user's settings (sign in) use the last known ones.
  if (!root.getAttribute('data-design')) {
    var d = store && store.getItem('cal.design');
    root.setAttribute('data-design', designs.indexOf(d) >= 0 ? d : 'papier');
  }
  if (!/\btheme-(auto|light|dark)\b/.test(root.className)) {
    var t = store && store.getItem('cal.theme');
    root.classList.add('theme-' + (t === 'light' || t === 'dark' ? t : 'auto'));
  }
  var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  function apply() {
    var dark = root.classList.contains('theme-dark') || (root.classList.contains('theme-auto') && !!media && media.matches);
    root.classList.toggle('is-dark', dark);
  }
  apply();
  if (media) {
    if (media.addEventListener) media.addEventListener('change', apply); else if (media.addListener) media.addListener(apply);
  }
  window.calApplyDark = apply;

  // No zoom: iOS ignores user-scalable=no, so stop its pinch gestures here
  // (double tap zoom is off through touch-action in the CSS).
  function stop(e) { e.preventDefault(); }
  document.addEventListener('gesturestart', stop, { passive: false });
  document.addEventListener('gesturechange', stop, { passive: false });
  document.addEventListener('gestureend', stop, { passive: false });
  document.addEventListener('touchmove', function (e) {
    if (e.touches && e.touches.length > 1) e.preventDefault();
  }, { passive: false });
})();
