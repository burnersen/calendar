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

async function request(method, path, { query, body, signal } = {}) {
  let url = base + 'api/' + path;
  if (query) {
    const q = new URLSearchParams();
    for (const [k, v] of Object.entries(query)) if (v !== undefined && v !== null && v !== '') q.set(k, String(v));
    const s = q.toString();
    if (s) url += '?' + s;
  }
  const init = { method, credentials: 'same-origin', headers: { Accept: 'application/json' }, signal, cache: 'no-store' };
  if (method !== 'GET') {
    // A start from the copy gets its token a moment later: changes wait for it (at most 8 s).
    if (!csrf) await Promise.race([csrfWait, new Promise((r) => setTimeout(r, 8000))]);
    init.headers['Content-Type'] = 'application/json';
    init.headers['X-CSRF-Token'] = csrf;
    init.body = JSON.stringify(body || {});
  }
  let resp;
  try {
    resp = await fetch(url, init);
  } catch (e) {
    if (e.name === 'AbortError') throw e;
    emit('net:offline');
    throw new ApiError('offline', 'offline');
  }
  let data = null;
  try { data = await resp.json(); } catch { /* not JSON */ }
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
  if (data.ok === false && data.error !== 'conflict') {
    throw new ApiError(data.error || 'server', data.message, resp.status, data);
  }
  return data;
}

export const get = (path, query, opts) => request('GET', path, { query, ...opts });
export const post = (path, body, opts) => request('POST', path, { body, ...opts });
