// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// A tiny event bus. Modules talk through named events instead of importing
// each other, which keeps them independent.

const handlers = new Map();

export function on(name, fn) {
  if (!handlers.has(name)) handlers.set(name, new Set());
  handlers.get(name).add(fn);
  return () => handlers.get(name)?.delete(fn);
}

export function emit(name, detail) {
  for (const fn of handlers.get(name) || []) {
    try { fn(detail); } catch (e) { console.error(e); }
  }
}
