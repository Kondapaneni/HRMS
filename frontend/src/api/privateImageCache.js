import { openDB } from 'idb';

const MiB = 1024 * 1024;
const IMAGE_TYPES = ['image/jpeg','image/png','image/webp'];
const UUID = '[0-9a-f-]{36}';
const AVATAR = new RegExp('^/media/avatars/(employee|candidate)/' + UUID + '/[0-9a-f]{48}$');
const HOLIDAY = new RegExp('^/holiday-files/' + UUID + '$', 'i');
const ATTENDANCE = new RegExp('^/attendance-files/' + UUID + '/(check-in|check-out|punch)$', 'i');
const EXPENSE = new RegExp('^/expense-files/' + UUID + '$', 'i');
const LOAN_PHOTO = new RegExp('^/media/loan-applications/' + UUID + '/documents/(applicant_photo|co_applicant_photo|guarantor_[123]_photo)/[0-9a-f]{48}$');
const SIGNATURE = new RegExp('^/media/loan-applications/' + UUID + '/signature/[0-9a-f]{48}$');

export const IMAGE_CACHE_LIMITS = Object.freeze({ maxBytes: 24 * MiB, maxEntries: 160 });
export const isAvatarPath = path => typeof path === 'string' && AVATAR.test(path);
export const isHolidayPath = path => typeof path === 'string' && HOLIDAY.test(path);
export const isLoanImagePath = path => typeof path === 'string' && (LOAN_PHOTO.test(path) || SIGNATURE.test(path));

export function privateMediaPolicy(path) {
  if (isAvatarPath(path)) return { types: IMAGE_TYPES, maxSize: 5 * MiB, ttl: 5 * 60_000, disk: true };
  if (isHolidayPath(path)) return { types: IMAGE_TYPES, maxSize: 5 * MiB, ttl: 5 * 60_000, disk: true };
  if (ATTENDANCE.test(path)) return { types: IMAGE_TYPES, maxSize: 5 * MiB, ttl: 60_000, disk: false };
  if (EXPENSE.test(path)) return { types: [...IMAGE_TYPES,'application/pdf'], maxSize: 5 * MiB, ttl: 60_000, disk: false };
  if (LOAN_PHOTO.test(path)) return { types: ['image/webp'], maxSize: 10 * MiB, ttl: 60_000, disk: false };
  if (SIGNATURE.test(path)) return { types: ['image/webp'], maxSize: 10 * MiB, ttl: 0, disk: false };
  return null;
}

function isValidBlob(blob, policy) {
  return blob instanceof Blob && policy.types.includes(blob.type) && blob.size > 0 && blob.size <= policy.maxSize;
}

function trimEntries(entries, now, limits) {
  const expired = entries.filter(entry => entry.expiresAt <= now);
  const keep = entries.filter(entry => entry.expiresAt > now).sort((a,b) => a.touchedAt - b.touchedAt);
  let bytes = keep.reduce((total, entry) => total + entry.blob.size, 0);
  while (keep.length > limits.maxEntries || bytes > limits.maxBytes) {
    const entry = keep.shift();
    bytes -= entry.blob.size;
    expired.push(entry);
  }
  return expired.map(entry => entry.key);
}

// Binary image data belongs in IndexedDB, never in the persisted JSON query
// cache. Browser storage failures must fall back to normal authenticated reads.
function createImageDisk(limits, now) {
  let dbPromise;
  const database = () => {
    if (!globalThis.indexedDB) return Promise.reject(new Error('Image storage unavailable'));
    if (!dbPromise) dbPromise = openDB('karyahr-private-images-v1', 1, {
      upgrade(db) { db.createObjectStore('images', { keyPath: 'key' }); },
      blocking() { void dbPromise?.then(db => db.close()).catch(()=>{}); dbPromise = undefined; },
    }).catch(error => { dbPromise = undefined; throw error; });
    return dbPromise;
  };
  return {
    async read(key) { return (await database()).get('images',key); },
    async write(entry, current) {
      const db = await database();
      if (!current()) return;
      const tx = db.transaction('images','readwrite');
      const all = await tx.store.getAll();
      if (current()) {
        const entries = all.filter(item => item.key !== entry.key && item.scope === entry.scope);
        const remove = new Set([...all.filter(item => item.scope !== entry.scope).map(item=>item.key),
          ...trimEntries([...entries,entry], now(),limits)]);
        for (const key of remove) await tx.store.delete(key);
        if (!remove.has(entry.key) && current()) await tx.store.put(entry);
      }
      await tx.done;
    },
    async purge(keep) {
      const db = await database();
      const tx = db.transaction('images','readwrite');
      const entries = await tx.store.getAll();
      for (const entry of entries) if (!keep(entry)) await tx.store.delete(entry.key);
      await tx.done;
    },
  };
}

const abortError = () => new Error('Private image request retired');

// A blocked or slow IndexedDB database must never hold up an authenticated
// network read. Keep the disk operation guarded and fall back promptly.
async function readWithDeadline(read) {
  let timer;
  try {
    return await Promise.race([read(),new Promise(resolve=>{timer=setTimeout(resolve,500);})]);
  } finally { clearTimeout(timer); }
}

export function createPrivateImageCache({ now = Date.now, limits = IMAGE_CACHE_LIMITS, disk } = {}) {
  const memory = new Map();
  const pending = new Map();
  let scope = null;
  let generation = 0;
  let diskQueue = Promise.resolve();
  const enqueue = task => {
    diskQueue = diskQueue.then(task).catch(()=>{});
    return diskQueue;
  };
  const persistentScope = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
  const resetMemory = () => {
    generation++;
    for (const item of pending.values()) item.controller.abort();
    pending.clear();
    memory.clear();
  };
  function activate(next) {
    if (scope === next) return;
    resetMemory();
    scope = next;
    if (disk) void enqueue(() => disk.purge(entry => persistentScope(next) && entry.scope === next && entry.expiresAt > now()));
  }
  function clear() {
    resetMemory();
    scope = null;
    if (disk) return enqueue(() => disk.purge(()=>false));
    return Promise.resolve();
  }
  function invalidate(prefix) {
    for (const [key, entry] of memory) if (entry.path.startsWith(prefix)) memory.delete(key);
    for (const [key, item] of pending) if (item.path.startsWith(prefix)) {
      item.controller.abort();
      pending.delete(key);
    }
    if (disk) return enqueue(() => disk.purge(entry => !entry.path.startsWith(prefix)));
    return Promise.resolve();
  }
  function remember(entry) {
    memory.set(entry.key,entry);
    for (const key of trimEntries([...memory.values()], now(), limits)) memory.delete(key);
  }
  function get(path, load, revision = '') {
    const policy = privateMediaPolicy(path);
    if (!scope || !policy) return Promise.reject(new Error('Private image unavailable'));
    const owner = scope;
    const epoch = generation;
    const key = JSON.stringify([owner,path,revision]);
    const cached = memory.get(key);
    if (cached && cached.expiresAt > now() && isValidBlob(cached.blob,policy)) {
      cached.touchedAt = now();
      return Promise.resolve().then(() => {
        if (generation !== epoch || scope !== owner || memory.get(key) !== cached) throw abortError();
        return cached.blob;
      });
    }
    memory.delete(key);
    const existing = pending.get(key);
    if (existing) return existing.promise;
    const controller = new AbortController();
    const item = { path,controller,promise:null };
    const current = () => generation === epoch && scope === owner && !controller.signal.aborted;
    const check = () => { if (!current()) throw abortError(); };
    const canPersist = disk && policy.disk && persistentScope(owner) && (!isHolidayPath(path) || Boolean(revision));
    item.promise = Promise.resolve().then(async () => {
      check();
      if (canPersist) {
        let stored;
        try { stored = await readWithDeadline(async () => { await diskQueue; check(); return disk.read(key); }); } catch { /* Fall back to the server. */ }
        check();
        if (stored?.scope === owner && stored.path === path && stored.expiresAt > now() && isValidBlob(stored.blob,policy)) {
          remember({...stored,touchedAt:now()});
          return stored.blob;
        }
      }
      const blob = await load(controller.signal);
      check();
      if (!isValidBlob(blob,policy)) throw new Error('Invalid private media');
      // Receipts may be PDFs; never retain a PDF or signature after the read.
      if (policy.ttl && IMAGE_TYPES.includes(blob.type)) {
        const timestamp = now();
        const entry = { key,path,scope:owner,blob,expiresAt:timestamp+policy.ttl,touchedAt:timestamp };
        remember(entry);
        if (canPersist) void enqueue(() => current() ? disk.write(entry,current) : undefined);
      }
      return blob;
    }).finally(() => { if (pending.get(key) === item) pending.delete(key); });
    pending.set(key,item);
    return item.promise;
  }
  return { activate,clear,invalidate,get,settleDisk:()=>diskQueue };
}

const cache = createPrivateImageCache({ disk: createImageDisk(IMAGE_CACHE_LIMITS,Date.now) });
export const activatePrivateImageCache = scope => cache.activate(scope);
export const clearPrivateImageCache = () => { void cache.clear(); };
export const invalidatePrivateImages = prefix => { void cache.invalidate(prefix); };

export const fetchPrivateMediaBlob = (api,path,revision) => cache.get(path,async signal => {
  const { data } = await api.get(path,{ responseType:'blob',signal });
  return data;
},revision);
