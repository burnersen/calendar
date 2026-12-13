// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// The offline copy: IndexedDB, every value encrypted with AES-GCM.
// The key comes from the server after sign in (derived from the user's own
// key) and is kept as a non-extractable CryptoKey, so scripts can use it but
// never read it out. Signing out wipes all of it (Clear-Site-Data).

const DB_NAME = 'calendar';
const LAST_USER = 'cal.lastUser';
let dbp = null;
let key = null;
let tag = '';

function db() {
  if (!dbp) {
    dbp = new Promise((resolve, reject) => {
      const r = indexedDB.open(DB_NAME, 1);
      r.onupgradeneeded = () => {
        const d = r.result;
        d.createObjectStore('keys');
        d.createObjectStore('kv');
        d.createObjectStore('queue', { keyPath: 'id', autoIncrement: true });
      };
      r.onsuccess = () => resolve(r.result);
      r.onerror = () => reject(r.error);
    });
  }
  return dbp;
}

function tx(store, mode, fn) {
  return db().then((d) => new Promise((resolve, reject) => {
    const t = d.transaction(store, mode);
    const s = t.objectStore(store);
    let out;
    Promise.resolve(fn(s)).then((r) => { out = r; });
    t.oncomplete = () => resolve(out instanceof IDBRequest ? out.result : out);
    t.onerror = () => reject(t.error);
    t.onabort = () => reject(t.error);
  }));
}

const b64ToBytes = (b64) => Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
const enc = new TextEncoder();
const dec = new TextDecoder();

/** Online start: import the key from the session answer and remember it for offline starts. */
export async function unlock(userTag, clientKeyB64) {
  tag = userTag;
  try {
    key = await crypto.subtle.importKey('raw', b64ToBytes(clientKeyB64), { name: 'AES-GCM' }, false, ['encrypt', 'decrypt']);
    await tx('keys', 'readwrite', (s) => s.put(key, userTag));
    localStorage.setItem(LAST_USER, userTag);
    return true;
  } catch (e) {
    console.warn('offline store unavailable', e);
    key = null;
    return false;
  }
}

/** Offline start: use the key kept from the last online start. */
export async function unlockOffline() {
  const last = localStorage.getItem(LAST_USER);
  if (!last) return false;
  try {
    const k = await tx('keys', 'readonly', (s) => s.get(last));
    if (!k) return false;
    key = k;
    tag = last;
    return true;
  } catch {
    return false;
  }
}

export const ready = () => key !== null;

async function seal(name, value) {
  const iv = crypto.getRandomValues(new Uint8Array(12));
  const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: enc.encode(tag + '|' + name) }, key, enc.encode(JSON.stringify(value)));
  return { iv, data };
}

async function open(name, box) {
  const plain = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: box.iv, additionalData: enc.encode(tag + '|' + name) }, key, box.data);
  return JSON.parse(dec.decode(plain));
}

export async function get(name) {
  if (!key) return null;
  try {
    const box = await tx('kv', 'readonly', (s) => s.get(tag + '/' + name));
    return box ? await open(name, box) : null;
  } catch {
    return null;
  }
}

export async function put(name, value) {
  if (!key) return;
  try {
    const box = await seal(name, value);
    await tx('kv', 'readwrite', (s) => s.put(box, tag + '/' + name));
  } catch (e) {
    console.warn('offline store write failed', e);
  }
}

export async function remove(name) {
  if (!key) return;
  await tx('kv', 'readwrite', (s) => s.delete(tag + '/' + name)).catch(() => {});
}

/** Names (without the user prefix) that start with prefix. */
export async function names(prefix) {
  if (!key) return [];
  const all = await tx('kv', 'readonly', (s) => s.getAllKeys()).catch(() => []);
  const p = tag + '/' + prefix;
  return all.filter((k) => typeof k === 'string' && k.startsWith(p)).map((k) => k.slice(tag.length + 1));
}

// The offline queue: changes made without a connection, sent later in order.

export async function queueAdd(op) {
  if (!key) throw new Error('no offline store');
  const box = await seal('queue', op);
  return tx('queue', 'readwrite', (s) => s.add({ user: tag, box }));
}

export async function queueAll() {
  if (!key) return [];
  const rows = await tx('queue', 'readonly', (s) => s.getAll()).catch(() => []);
  const out = [];
  for (const r of rows.filter((x) => x.user === tag)) {
    try { out.push({ id: r.id, ...(await open('queue', r.box)) }); } catch { /* foreign or broken */ }
  }
  return out;
}

export function queueRemove(id) {
  return tx('queue', 'readwrite', (s) => s.delete(id)).catch(() => {});
}

/** Removes the offline copy of this user (keeps the queue unless all is true). */
export async function wipe(all = false) {
  const ks = await tx('kv', 'readonly', (s) => s.getAllKeys()).catch(() => []);
  await tx('kv', 'readwrite', (s) => { for (const k of ks) if (String(k).startsWith(tag + '/')) s.delete(k); });
  if (all) {
    const rows = await tx('queue', 'readonly', (s) => s.getAll()).catch(() => []);
    await tx('queue', 'readwrite', (s) => { for (const r of rows) if (r.user === tag) s.delete(r.id); });
    await tx('keys', 'readwrite', (s) => s.delete(tag));
    localStorage.removeItem(LAST_USER);
  }
}
