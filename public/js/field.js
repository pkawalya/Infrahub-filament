/**
 * Phone web (/mobile): talks to /api/v1/field and keeps what cannot be sent yet.
 * Nothing is reported as saved until the server has said so.
 */
const Field = (() => {
    'use strict';

    const read = (key) => { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } };
    const user = () => read('m_user');
    const token = () => localStorage.getItem('m_token');

    function signOut() {
        const old = token();
        if (old) fetch('/api/v1/auth/logout', { method: 'POST', keepalive: true, headers: { Accept: 'application/json', Authorization: `Bearer ${old}` } }).catch(() => {});
        // Copies of company data go with the sign-in; unsent work stays, tied to its owner.
        Object.keys(localStorage).filter((k) => k.startsWith('m_') && k !== 'm_theme').forEach((k) => localStorage.removeItem(k));
        location.href = '/mobile/login';
    }

    class Refused extends Error { constructor(message, status) { super(message); this.status = status; } }

    async function call(path, options = {}) {
        const res = await fetch('/api/v1' + path, { ...options, headers: { Accept: 'application/json', Authorization: `Bearer ${token()}`, ...options.headers } });
        if (res.status === 401) { signOut(); throw new Refused('Please sign in again.', 401); }
        const body = await res.json().catch(() => ({}));
        if (!res.ok) {
            const first = body.errors && Object.values(body.errors)[0]?.[0];
            throw new Refused(first || (res.status === 404 ? 'Not found, or not open to you.' : body.message) || 'The server had a problem. Try again.', res.status);
        }
        return body;
    }

    /** Reads a screen's data; without a connection, the copy from last time. */
    async function get(path) {
        const key = `m_copy_${user()?.id}_${path}`;
        try {
            const body = await call(path);
            try { localStorage.setItem(key, JSON.stringify(body)); } catch { /* storage is full: no copy */ }
            return body;
        } catch (e) {
            const copy = e instanceof Refused ? null : read(key);
            if (!copy) throw e instanceof Refused ? e : new Error('No connection. Try again when you are online.');
            toast('No connection: showing the copy from last time.');
            return { ...copy, offline: true };
        }
    }

    // ── Outbox ──────────────────────────────────────────────────
    let opening;
    const db = () => opening ??= new Promise((ok, no) => {
        const r = indexedDB.open('infrahub-field', 1);
        r.onupgradeneeded = () => r.result.createObjectStore('outbox', { keyPath: 'key' });
        r.onsuccess = () => ok(r.result);
        r.onerror = () => no(r.error);
    });
    const store = async (mode, work) => {
        const tx = (await db()).transaction('outbox', mode);
        const r = work(tx.objectStore('outbox'));
        return new Promise((ok, no) => { tx.oncomplete = () => ok(r?.result); tx.onerror = tx.onabort = () => no(tx.error); });
    };
    const mine = async () => (await store('readonly', (s) => s.getAll())).filter((i) => i.user === user()?.id).sort((a, b) => a.at - b.at);

    function post(item) {
        const form = new FormData();
        Object.entries(item.fields).forEach(([k, v]) => { if (v !== null && v !== undefined && v !== '') form.append(k, v); });
        item.photos.forEach((p, i) => form.append('photos[]', p, `photo-${i + 1}.jpg`));
        return call(item.path, { method: 'POST', body: form, headers: { 'X-Idempotency-Key': item.key } });
    }

    const newKey = () => crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    const temporary = (e) => !(e instanceof Refused) || e.status >= 500 || e.status === 429 || e.status === 401;

    /** Sends now, or keeps it on this phone. Returns {sent, body}; throws when the server refuses it. */
    async function send(path, fields, { label, photos = [] } = {}) {
        const item = { key: newKey(), at: Date.now(), user: user()?.id, path, fields, photos, label, error: null };
        try {
            return { sent: true, body: await post(item) };
        } catch (e) {
            if (!temporary(e)) throw e;
            await store('readwrite', (s) => s.put(item));
            showOutbox();
            return { sent: false };
        }
    }

    async function flush() {
        if (!token() || !navigator.onLine) return;
        const run = async () => {
            let sent = 0;
            for (const item of await mine()) {
                if (item.error) continue;
                try {
                    await post(item);
                    await store('readwrite', (s) => s.delete(item.key));
                    sent++;
                } catch (e) {
                    if (temporary(e)) break;
                    await store('readwrite', (s) => s.put({ ...item, error: e.message }));
                }
            }
            if (sent) { toast(sent === 1 ? 'Saved work was sent.' : `${sent} saved items were sent.`); dispatchEvent(new Event('field:sent')); }
            showOutbox();
        };
        return navigator.locks ? navigator.locks.request('infrahub-field', { ifAvailable: true }, (lock) => lock && run()) : run();
    }

    async function showOutbox() {
        const box = document.getElementById('outbox');
        if (!box) return;
        const items = await mine().catch(() => []);
        const waiting = items.filter((i) => !i.error);
        box.innerHTML = (waiting.length ? `<div class="note">${waiting.length === 1 ? esc(waiting[0].label) + ' is' : waiting.length + ' items are'} saved on this phone and will be sent when you are online.</div>` : '')
            + items.filter((i) => i.error).map((i) => `<div class="note" role="alert"><b>${esc(i.label)} was not accepted.</b> ${esc(i.error)}<br><button data-retry="${i.key}">Try again</button> &nbsp; <button data-drop="${i.key}">Delete it</button></div>`).join('');
    }

    /** Earlier versions could not send what the quick buttons kept; pick those up once. */
    async function rescue() {
        if (!indexedDB.databases || !(await indexedDB.databases()).some((d) => d.name === 'infrahub-offline')) return;
        const old = await new Promise((ok, no) => { const r = indexedDB.open('infrahub-offline'); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
        if (!old.objectStoreNames.contains('form-queue')) return old.close();
        const all = await new Promise((ok) => { const r = old.transaction('form-queue').objectStore('form-queue').getAll(); r.onsuccess = () => ok(r.result); r.onerror = () => ok([]); });
        for (const o of all) {
            const d = o.data ?? {};
            if (!d.project_id) continue; // made on the desktop pages, which send their own
            const item = o._resource === 'daily-site-diaries'
                ? { path: '/field/reports', label: `Site report of ${d.date}`, fields: { project_id: d.project_id, date: d.date, weather: d.weather, notes: [d.summary, d.work_performed].filter(Boolean).join('\n\n') } }
                : o._resource === 'safety-incidents'
                    ? { path: '/offline-sync/safety-incidents', label: 'Safety report', fields: { cde_project_id: d.project_id, title: d.category || 'Hazard', description: d.description, severity: String(d.severity || 'medium').toLowerCase(), incident_date: (d.reported_at || o._createdAt).slice(0, 10) } }
                    : null;
            if (!item) continue;
            await store('readwrite', (s) => s.put({ key: o._offlineId, at: Date.parse(o._createdAt) || Date.now(), user: user().id, photos: [], error: null, ...item }));
            await new Promise((ok) => { const tx = old.transaction('form-queue', 'readwrite'); tx.objectStore('form-queue').delete(o._offlineId); tx.oncomplete = tx.onerror = ok; });
        }
        old.close();
    }

    // ── Page helpers ────────────────────────────────────────────
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const day = (d) => d ? new Date(d + 'T12:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short', ...(d.startsWith(String(new Date().getFullYear())) ? {} : { year: 'numeric' }) }) : '';
    const today = (at) => { const d = at ? new Date(at) : new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
    const now = () => new Date().toTimeString().slice(0, 5);
    const initials = (n) => esc((n || '?').split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase());
    const bars = (percent, { n = 30, bad = false, label = `${percent}%` } = {}) => `<div class="bars" role="img" aria-label="${esc(label)}">${Array.from({ length: n }, (_, i) => `<i class="${i < (percent > 0 ? Math.max(1, Math.round(percent / 100 * n)) : 0) ? (bad ? 'bad' : 'on') : ''}"></i>`).join('')}</div>`;

    let hide;
    function toast(text, bad = false) {
        const el = document.getElementById('toast');
        el.textContent = text; el.className = 'toast' + (bad ? ' bad' : ''); el.hidden = false;
        clearTimeout(hide); hide = setTimeout(() => { el.hidden = true; }, 4500);
    }

    /** Runs a page's loader and shows a plain message with a retry if it fails. */
    async function load(id, work) {
        const el = document.getElementById(id);
        try { await work(el); } catch (e) {
            el.innerHTML = `<div class="empty"><p>${esc(e.message)}</p><br><button class="chip">Try again</button></div>`;
            el.querySelector('button').onclick = () => load(id, work);
        }
    }

    /** Fills a project list and remembers the last choice. */
    async function projects(select, onChange) {
        const list = (await get('/field/home')).data.projects.filter((p) => !['completed', 'cancelled'].includes(p.status));
        const wanted = Number(new URLSearchParams(location.search).get('project_id') || localStorage.getItem('m_last_project'));
        select.innerHTML = list.map((p) => `<option value="${p.id}">${esc(p.name)}</option>`).join('');
        if (list.some((p) => p.id === wanted)) select.value = wanted;
        const changed = () => { localStorage.setItem('m_last_project', select.value); onChange?.(select.value); };
        select.onchange = changed;
        if (list.length) changed();
        return list;
    }

    function chips(el, items, onPick) {
        el.innerHTML = items.map(([value, text], i) => `<button type="button" class="chip" aria-pressed="${!i}" data-v="${esc(value)}">${esc(text)}</button>`).join('');
        el.onclick = (e) => {
            const b = e.target.closest('.chip');
            if (!b) return;
            el.querySelectorAll('.chip').forEach((c) => c.setAttribute('aria-pressed', c === b));
            onPick(b.dataset.v);
        };
    }

    /** Smaller photos: quick to send from a site. */
    async function shrink(file) {
        try {
            const img = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const k = Math.min(1, 1600 / Math.max(img.width, img.height));
            const c = Object.assign(document.createElement('canvas'), { width: Math.round(img.width * k), height: Math.round(img.height * k) });
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            return await new Promise((ok) => c.toBlob((b) => ok(b ?? file), 'image/jpeg', 0.8));
        } catch { return file; }
    }

    function start(page) {
        document.addEventListener('DOMContentLoaded', async () => {
            if (!token() || !user()) { location.href = '/mobile/login'; return; }
            document.addEventListener('click', async (e) => {
                const { retry, drop } = e.target.dataset ?? {};
                if (retry) { const i = (await mine()).find((x) => x.key === retry); await store('readwrite', (s) => s.put({ ...i, error: null })); flush(); }
                if (drop && confirm('Delete this unsent item from the phone?')) { await store('readwrite', (s) => s.delete(drop)); showOutbox(); }
            });
            addEventListener('online', flush);
            setInterval(flush, 60000);
            page();
            await rescue().catch((e) => console.warn('Older saved items could not be read', e));
            showOutbox();
            flush();
        });
    }

    return { start, get, send, flush, mine, signOut, user, load, projects, chips, shrink, toast, esc, day, today, now, initials, bars };
})();
