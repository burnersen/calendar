// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Talks to the server's JSON API. Every changing request carries the CSRF
// token. Network failures become ApiError('offline') so callers can fall
// back to the offline copy and queue.

import { emit } from './bus.js';

let base = '/';
let csrf = '';
let csrfReady;
const csrfWait = new Promise((r) => { csrfReady = r; });

export function configure(opts) {
  if (opts.base) base = opts.base.endsWith('/') ? opts.base : opts.base + '/';
  if (opts.csrf) { csrf = opts.csrf; csrfReady(); }
}

export const baseUrl = () => base;
export const csrfToken = () => csrf;

export class ApiError extends Error {
  constructor(code, message, status = 0, data = null) {
    super(message || code);
    this.code = code;
    this.status = status;
    this.data = data;
  }
  get offline() { return this.code === 'offline'; }
}

// A connection that has bars but brings nothing through counts as offline
// after this long, so the app falls back to its copy and the queue instead
// of waiting. Reads have a limit by default; changes only where the caller
// sets one (event changes, which are safe to send twice), since a change
// may have gone through even when its answer is lost.
const TIMEOUT_GET = 10000;

async function request(method, path, { query, body, signal, timeout, retried = false } = {}) {
  let url = base + 'api/' + path;
  if (query) {
    const q = new URLSearchParams();
    for (const [k, v] of Object.entries(query)) if (v !== undefined && v !== null && v !== '') q.set(k, String(v));
    const s = q.toString();
    if (s) url += '?' + s;
  }
  const limit = new AbortController();
  const ms = timeout ?? (method === 'GET' ? TIMEOUT_GET : 0);
  let timedOut = false;
  const timer = ms > 0 ? setTimeout(() => { timedOut = true; limit.abort(); }, ms) : 0;
  if (signal) {
    if (signal.aborted) limit.abort();
    else signal.addEventListener('abort', () => limit.abort(), { once: true });
  }
  const init = { method, credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: limit.signal, cache: 'no-store' };
  if (method !== 'GET') {
    // A start from the copy gets its token a moment later: changes wait for it (at most 8 s).
    if (!csrf) await Promise.race([csrfWait, new Promise((r) => setTimeout(r, 8000))]);
    init.headers['Content-Type'] = 'application/json';
    init.headers['X-CSRF-Token'] = csrf;
    init.body = JSON.stringify(body || {});
  }
  let resp;
  let data = null;
  try {
    resp = await fetch(url, init);
    try { data = await resp.json(); } catch (e) { if (timedOut) throw e; /* not JSON */ }
  } catch (e) {
    if (e.name === 'AbortError' && !timedOut) throw e;
    emit('net:offline');
    throw new ApiError('offline', timedOut ? 'timeout' : 'offline');
  } finally {
    clearTimeout(timer);
  }
  if (resp.status === 401) {
    emit('auth:signed-out');
    throw new ApiError('auth', data?.message || 'signed out', 401, data);
  }
  if (!data) {
    // A proxy or captive portal answered: treat it like no connection.
    emit('net:offline');
    throw new ApiError('offline', 'bad response', resp.status);
  }
  emit('net:online');
  if (resp.status === 403 && data.error === 'csrf' && method !== 'GET' && !retried) {
    // The token belongs to another session than the cookie now names: after
    // the app was closed, requests that run side by side at the start each
    // sign in again from the "stay signed in" cookie, and the last one wins.
    // Fetch the token of the current session and send the change once more.
    try {
      const s = await request('GET', 'session', {});
      if (s.csrf) configure({ csrf: s.csrf });
    } catch { /* keep the error below */ }
    if (csrf) return request(method, path, { query, body, signal, timeout, retried: true });
  }
  if (data.ok === false && data.error !== 'conflict') {
    throw new ApiError(data.error || 'server', data.message, resp.status, data);
  }
  return data;
}

export const get = (path, query, opts) => request('GET', path, { query, ...opts });
export const post = (path, body, opts) => request('POST', path, { body, ...opts });
