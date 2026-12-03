// Site Log: connects the screens to this server's API (api/?r=...).
// It offers the same small interface the claude.ai version uses (db / assets / downloads),
// so index.html runs unchanged on either. New features should call SiteLogBackend.api directly.
(() => {
  const BASE = new URL('api/', document.baseURI).href;
  const POLL_MS = 15000;

  class ApiError extends Error {
    constructor(status, code, message) { super(message || code); this.status = status; this.code = code; }
  }

  async function api(path, { method = 'GET', body, form } = {}) {
    const headers = { 'X-SiteLog': '1' };
    let payload;
    if (form) payload = form;
    else if (body !== undefined) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
    let res;
    try {
      res = await fetch(BASE + '?r=' + path, { method, headers, body: payload, credentials: 'same-origin', cache: 'no-store' });
    } catch (e) { throw new ApiError(0, 'offline', 'No connection to the server.'); }
    const text = await res.text().catch(() => '');
    let data = null;
    try { data = JSON.parse(text); } catch (e) {}
    if (data === null || typeof data !== 'object') {
      // Not our API answering (wrong folder, PHP not running, host error page...)
      const err = new ApiError(res.status, 'not_api', `The server answered with something other than Site Log (HTTP ${res.status}).`);
      err.data = {}; err.body = text.slice(0, 300); throw err;
    }
    if (!res.ok) {
      const err = new ApiError(res.status, data.error || 'http_' + res.status, data.message);
      err.data = data;
      if (res.status === 401 && path !== 'auth/me' && path !== 'auth/login') window.dispatchEvent(new CustomEvent('sitelog:signedout'));
      throw err;
    }
    return data;
  }

  const newId = () => {
    const a = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', b = crypto.getRandomValues(new Uint8Array(20));
    return Array.from(b, x => a[x % 62]).join('');
  };

  // ----- live collections: fetched on subscribe, after every write, on focus, and every 15 s
  const subs = new Map(); // name -> {listeners:Set, timer}
  // Requests can finish out of order (a slow 15 s poll finishing after a fresh upload's refresh),
  // so only the newest answer is applied; an older one never hides a file that was just added.
  async function refresh(name) {
    const s = subs.get(name); if (!s) return;
    const seq = s.seq = (s.seq || 0) + 1;
    try {
      const rows = await api(encodeURIComponent(name));
      if (seq < (s.applied || 0)) return;
      s.applied = seq;
      const snap = { docs: rows.map(r => { const { id, ...rest } = r; return { id, data: () => rest }; }), metadata: { fromCache: false } };
      s.listeners.forEach(l => { try { l.next(snap); } catch (e) { console.error(e); } });
    } catch (e) {
      if (e.status !== 401) s.listeners.forEach(l => l.error && l.error(e));
    }
  }
  function refreshAll() { return Promise.all([...subs.keys()].map(n => refresh(n))); }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshAll(); });
  window.addEventListener('focus', refreshAll);

  function docRef(name, id) {
    const path = encodeURIComponent(name) + '/' + encodeURIComponent(id);
    const after = (p) => p.then(async r => { await refresh(name); return r; }, e => { refresh(name); throw e; });
    return {
      id,
      get: () => api(path),
      set: (data) => after(api(path, { method: 'PUT', body: data })),
      update: (data) => after(api(path, { method: 'PATCH', body: data })),
      delete: () => after(api(path, { method: 'DELETE' })),
    };
  }
  const db = {
    doc(path) { const [name, id] = String(path).split('/'); return docRef(name, id); },
    collection(name) {
      return {
        doc: (id) => docRef(name, id || newId()),
        onSnapshot(next, error) {
          if (!subs.has(name)) subs.set(name, { listeners: new Set(), timer: setInterval(() => { if (!document.hidden) refresh(name); }, POLL_MS) });
          const l = { next, error }; subs.get(name).listeners.add(l); refresh(name);
          return () => { const s = subs.get(name); s.listeners.delete(l); if (!s.listeners.size) { clearInterval(s.timer); subs.delete(name); } };
        },
      };
    },
  };

  const assets = {
    async upload(blob, name) {
      const form = new FormData();
      const n = name || blob.name || 'file';
      form.append('file', blob, n); form.append('name', n);
      try { return await api('files', { method: 'POST', form }); }
      catch (e) { if (e.status === 413) e.code = 'too_large'; if (e.status === 415) e.code = 'unsupported_type'; throw e; }
    },
    delete: (id) => api('files/' + encodeURIComponent(id), { method: 'DELETE' }),
  };

  const downloads = {
    // Same-origin files download directly with the browser's own Save behaviour.
    async save({ filename, data, url }) {
      const a = document.createElement('a');
      let obj = null;
      if (url) a.href = url + (url.includes('?') ? '&' : '?') + 'download=1';
      else { obj = URL.createObjectURL(data instanceof Blob ? data : new Blob([data])); a.href = obj; a.download = filename || 'file'; }
      document.body.appendChild(a); a.click(); a.remove();
      if (obj) setTimeout(() => URL.revokeObjectURL(obj), 60000);
      return { status: 'saved' };
    },
  };

  window.SiteLogBackend = {
    selfHosted: true,
    refresh: refreshAll,
    api, newId, db, assets, downloads, ApiError,
    me: () => api('auth/me'),
    login: (email, password) => api('auth/login', { method: 'POST', body: { email, password } }),
    logout: () => api('auth/logout', { method: 'POST' }),
  };
})();
