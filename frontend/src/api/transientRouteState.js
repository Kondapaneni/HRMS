// React Router's browser history stores user navigation state under "usr".
// Store only an opaque handle in browser history; payloads belong to this
// running document and are retired together with the authenticated cache.
export function createTransientRouteStateStore({ maxEntries = 40, maxBytes = 4 * 1024 * 1024 } = {}) {
  const entries = new Map();
  let bytes = 0;
  const marker = '__karyaRouteHandle';
  const handles = value => value && typeof value === 'object' && typeof value[marker] === 'string';
  const remove = key => {
    const item = entries.get(key);
    if (item) { bytes -= item.bytes; entries.delete(key); }
  };
  return {
    pack(value) {
      if (value == null) return null;
      if (handles(value)) return entries.has(value[marker]) ? value : null;
      let size;
      try { size = 2 * JSON.stringify(value).length; } catch { return null; }
      if (!Number.isFinite(size) || size > maxBytes) return null;
      const key = crypto.randomUUID();
      entries.set(key, { value, bytes: size });
      bytes += size;
      while (entries.size > maxEntries || bytes > maxBytes) remove(entries.keys().next().value);
      return { [marker]: key };
    },
    resolve(value) {
      if (!handles(value)) return null;
      const item = entries.get(value[marker]);
      if (!item) return null;
      // Recently visited history entries stay available within this session.
      entries.delete(value[marker]);
      entries.set(value[marker], item);
      return item.value;
    },
    clear() { entries.clear(); bytes = 0; },
  };
}

const store = createTransientRouteStateStore();
export const resolveRouteState = value => store.resolve(value);
export const clearTransientRouteState = () => store.clear();

export function installTransientRouteState(history) {
  const push = history.pushState.bind(history);
  const replace = history.replaceState.bind(history);
  const encode = data => data && typeof data === 'object' && Object.hasOwn(data, 'usr')
    ? { ...data, usr: store.pack(data.usr) } : data;
  // Never import a pre-existing history payload from a prior document/session.
  if (history.state && Object.hasOwn(history.state, 'usr')) {
    replace({ ...history.state, usr: null }, '');
  }
  history.pushState = (data, title, url) => push(encode(data), title, url);
  history.replaceState = (data, title, url) => replace(encode(data), title, url);
}
