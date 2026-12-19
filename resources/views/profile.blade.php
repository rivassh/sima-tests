@extends('layouts.app')

@section('title', 'پروفایل کاربری | ســـیــمـا')

@push('styles')
<style>
    :root {
        --bg: var(--sima-bg, #F7F9F6);
        --surface: var(--sima-surface, #FFFFFF);
        --border: var(--sima-border, #DFE5D9);
        --text: var(--sima-text, #293E34);
        --muted: var(--sima-muted, #62705C);
        --brand: var(--sima-brand, {{ config('theme.brand') }});
        --brand-soft: var(--sima-brand-soft, #EAF1E3);
        --error: var(--sima-error, #B91C1C);
        --ok: var(--sima-success, #2E7D5C);
    }
    * { box-sizing: border-box; }
    body { margin:0; background:var(--bg); color:var(--text); font:15px/1.7 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; }
    .header { background:var(--surface); border-bottom:1px solid var(--border); padding:.75rem 1.25rem; display:flex; align-items:center; justify-content:space-between; gap:1rem; }
    .logo { display:flex; align-items:center; gap:.5rem; font-weight:600; font-size:1.1rem; }
    .logo img { width:30px; height:30px; }
    .main { max-width:720px; margin:2rem auto; padding:0 1rem; }
    .card { background:var(--surface); border:1px solid var(--border); border-radius:.75rem; padding:1.5rem; }
    h1 { margin:0 0 1rem; font-size:1.15rem; }
    .field { margin-bottom:1rem; }
    label { display:block; font-size:.85rem; color:var(--muted); margin-bottom:.3rem; }
    input { width:100%; padding:.6rem .75rem; border:1px solid var(--border); border-radius:10px; font:inherit; background:var(--bg); color:var(--text); }
    input:focus { outline:2px solid color-mix(in srgb, var(--sima-brand-soft), transparent 20%); border-color:var(--brand); }
    input[readonly] { background: color-mix(in srgb, var(--sima-bg), transparent 12%); color:var(--muted); }
    .actions { display:flex; gap:.5rem; margin-top:1.25rem; }
    .btn { display:inline-flex; align-items:center; justify-content:center; padding:.5rem 1rem; border-radius:10px; border:1px solid var(--border); background:var(--surface); color:var(--text); font:inherit; cursor:pointer; text-decoration:none; }
    .btn:hover { border-color:var(--brand); color:var(--brand); background:var(--brand-soft); }
    .btn-primary { background:var(--brand); color:#fff; border-color:var(--brand); }
    .btn-primary:hover { opacity:.92; color:#fff; }
    .msg { margin-top:.75rem; font-size:.85rem; }
    .msg.ok { color:var(--ok); } .msg.err { color:var(--error); }
    /* hamburger menu */
    .menu-wrap { position:relative; }
    .hamburger { display:inline-flex; flex-direction:column; justify-content:center; gap:4px; width:38px; height:34px; padding:6px 8px; border:1px solid var(--border); border-radius:10px; background:var(--surface); cursor:pointer; font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; }
    .hamburger span { display:block; height:2px; background:var(--text); border-radius:2px; }
    .hamburger:hover { border-color:var(--brand); background:var(--brand-soft); }
    .menu { display:none; position:absolute; left:0; top:calc(100% + 6px); min-width:220px; background:var(--surface); border:1px solid var(--border); border-radius:12px; box-shadow:0 8px 24px color-mix(in srgb, var(--sima-text), transparent 88%); padding:.4rem; z-index:50; direction: rtl; }
    .menu.open { display:block; }
    .menu a, .menu button.item { display:flex; width:100%; align-items:center; gap:.5rem; padding:.55rem .7rem; border:0; border-radius:8px; background:transparent; color:var(--text); font:inherit; font-size:.9rem; text-decoration:none; cursor:pointer; text-align:start; font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; }
    .menu a:hover, .menu button.item:hover { background:var(--brand-soft); color:var(--brand); }
    .menu hr { border:0; border-top:1px solid var(--border); margin:.35rem 0; }
    .menu .ver { padding:.4rem .7rem; font-size:.75rem; color:var(--muted); }
    /* modal */
    .overlay { display:none; position:fixed; inset:0; background:color-mix(in srgb, var(--sima-text), transparent 65%); z-index:100; align-items:center; justify-content:center; padding:1rem; }
    .overlay.open { display:flex; }
    .modal { background:var(--surface); border:1px solid var(--border); border-radius:14px; max-width:640px; width:100%; max-height:80vh; display:flex; flex-direction:column; color:var(--text); }
    .modal-h { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.25rem; border-bottom:1px solid var(--border); }
    .modal-h h2 { margin:0; font-size:1rem; }
    .modal-b { padding:1rem 1.25rem; overflow-y:auto; flex:1 1 auto; min-height:0; -webkit-overflow-scrolling:touch; }
    .modal-f { display:flex; gap:.5rem; justify-content:flex-end; padding:.75rem 1.25rem; border-top:1px solid var(--border); }
    .jump { border:1px solid var(--border); background:var(--surface); color:var(--brand); font:inherit; font-size:.8rem; padding:.35rem .7rem; border-radius:8px; cursor:pointer; font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; }
    .jump:hover { background:var(--brand-soft); border-color:color-mix(in srgb, var(--sima-brand), transparent 20%); }
    .version-hint { margin:0 0 .75rem; color:var(--sima-muted); font-size:.78rem; }
    .close { border:0; background:transparent; font-size:1.25rem; cursor:pointer; color:var(--muted); }
    .history { list-style:none; padding:0; margin:0; }
    .history li { padding:.45rem 0; border-bottom:1px solid var(--border); font-size:.85rem; }
    .history li:last-child { border-bottom:0; }
    .history .hash { font-family:ui-monospace,monospace; color:var(--brand); }
    .history .date { color:var(--muted); font-size:.8rem; }

    @media (prefers-reduced-motion: reduce) {
        * { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; }
    }

    a:focus-visible, button:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%);
        outline-offset: 2px;
    }
</style>
@endpush

@section('content')
<div class="header">
    <div class="logo"><img src="/images/brand/logo-icon.png" alt=""><span>ســـیــمـا</span></div>
    <div class="menu-wrap">
        <button class="hamburger" id="menuBtn" aria-label="منو" aria-expanded="false"><span></span><span></span><span></span></button>
        <div class="menu" id="topMenu">
            <a href="/">داشبورد</a>
            <a href="/profile">پروفایل</a>
            <a href="/chat">گفتگو با دستیار</a>
            <a href="/chat/history">سوابق گفتگو</a>
            <hr>
            <button class="item" type="button" id="openVersion">نسخه و تغییرات</button>
            <a href="#" id="simaLogoutLink">خروج</a>
            <div class="ver" id="verLabel"></div>
        </div>
    </div>
</div>

<div class="main">
    <div class="card">
        <h1>پروفایل کاربری</h1>
        <form id="profileForm">
            <div class="field">
                <label for="name">نام</label>
                <input id="name" name="name" type="text" autocomplete="name">
            </div>
            <div class="field">
                <label for="phone">شماره موبایل</label>
                <input id="phone" type="text" readonly>
            </div>
            <div class="field">
                <label for="email">ایمیل</label>
                <input id="email" name="email" type="email" autocomplete="email">
            </div>
            <div class="actions">
                <button class="btn btn-primary" type="submit" id="saveBtn">ذخیره تغییرات</button>
                <a class="btn" href="/">بازگشت</a>
            </div>
            <div class="msg" id="msg"></div>
        </form>
    </div>
</div>

<div class="overlay" id="versionOverlay" role="dialog" aria-modal="true" aria-label="نسخه و تغییرات">
    <div class="modal">
        <div class="modal-h">
            <h2>نسخه و سوابق تغییرات</h2>
            <button class="close" type="button" id="closeVersion" aria-label="بستن">×</button>
        </div>
        <div class="modal-b">
            <div id="versionInfo" style="margin-bottom:.75rem;color:var(--muted);font-size:.9rem">در حال بارگذاری...</div>
            <p class="version-hint">تاریخ‌ها شمسی هستند. با اسکرول تا انتهای فهرست می‌توانید اولین نسخه (روز اول توسعه) را ببینید.</p>
            <ul class="history" id="versionHistory" dir="rtl"></ul>
        </div>
        <div class="modal-f">
            <button type="button" class="jump" id="jumpFirst">پرش به اولین نسخه</button>
            <button type="button" class="jump" id="jumpLast">پرش به آخرین نسخه</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const TOKEN_KEY = 'sima_chat_token';
    const token = localStorage.getItem(TOKEN_KEY);
    const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;
    const logoutLink = document.getElementById('simaLogoutLink');
    if (logoutLink) logoutLink.addEventListener('click', (e) => { e.preventDefault(); localStorage.removeItem(TOKEN_KEY); window.location.href = '/'; });
    const msg = document.getElementById('msg');

    function showMsg(text, ok) {
        msg.textContent = text || '';
        msg.className = 'msg ' + (ok ? 'ok' : 'err');
    }

    async function loadProfile() {
        if (!token) { showMsg('برای مشاهده پروفایل وارد حساب شوید.', false); return; }
        try {
            const r = await fetch('/api/v1/profile', { headers });
            const j = await r.json().catch(() => null);
            if (!r.ok) throw new Error(j?.message || 'خطا در دریافت اطلاعات');
            const d = j.data || {};
            document.getElementById('name').value = d.name || '';
            document.getElementById('email').value = d.email || '';
            document.getElementById('phone').value = d.phone_number || '';
        } catch (e) { showMsg(e.message, false); }
    }

    document.getElementById('profileForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!token) { showMsg('ابتدا وارد حساب شوید.', false); return; }
        const btn = document.getElementById('saveBtn');
        btn.disabled = true;
        try {
            const body = { name: document.getElementById('name').value, email: document.getElementById('email').value || null };
            const r = await fetch('/api/v1/profile', { method: 'PUT', headers, body: JSON.stringify(body) });
            const j = await r.json().catch(() => null);
            if (!r.ok) {
                const err = j?.message || (j?.errors ? Object.values(j.errors).flat().join(' ') : 'خطا در ذخیره');
                throw new Error(err);
            }
            showMsg(j.message || 'ذخیره شد.', true);
        } catch (e) { showMsg(e.message, false); }
        finally { btn.disabled = false; }
    });

    // menu
    const menuBtn = document.getElementById('menuBtn');
    const menu = document.getElementById('topMenu');
    menuBtn.addEventListener('click', () => { const o = menu.classList.toggle('open'); menuBtn.setAttribute('aria-expanded', o); });
    document.addEventListener('click', (e) => { if (!e.target.closest('.menu-wrap')) { menu.classList.remove('open'); menuBtn.setAttribute('aria-expanded', 'false'); } });

    // version modal
    const overlay = document.getElementById('versionOverlay');
    async function fetchVersionData() {
        const sources = ['/api/v1/app/version', '/version.json?_=' + Date.now()];
        for (const url of sources) {
            try {
                const h = { 'Accept': 'application/json' };
                if (url.indexOf('/api/') === 0 && token) h['Authorization'] = 'Bearer ' + token;
                const r = await fetch(url, { headers: h });
                if (!r.ok) continue;
                const j = await r.json().catch(() => null);
                const d = (j && j.data) ? j.data : j;
                if (d && d.version) return d;
            } catch (e) {}
        }
        return null;
    }
    function faDate(value) {
        if (!value) return '';
        const iso = String(value).slice(0, 10);
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
        if (!m) return String(value);
        try {
            const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
            return new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric', month: 'long', day: 'numeric', timeZone: 'UTC' }).format(d);
        } catch (e) { return String(value); }
    }
    function renderHistory(history) {
        const ul = document.getElementById('versionHistory');
        if (!ul) return;
        ul.innerHTML = '';
        (history || []).forEach(h => {
            const li = document.createElement('li');
            const hash = document.createElement('span');
            hash.className = 'hash';
            hash.textContent = h.hash || '';
            const date = document.createElement('span');
            date.className = 'date';
            date.textContent = ' ' + (h.date_fa || faDate(h.date));
            const subject = document.createElement('div');
            subject.textContent = h.subject_fa || h.subject || '';
            li.appendChild(hash);
            li.appendChild(date);
            li.appendChild(subject);
            ul.appendChild(li);
        });
        if (!ul.children.length) {
            const li = document.createElement('li');
            li.textContent = 'سابقه‌ای یافت نشد.';
            ul.appendChild(li);
        }
    }
    async function openVersion() {
        menu.classList.remove('open');
        overlay.classList.add('open');
        const bodyEl = overlay.querySelector('.modal-b');
        if (bodyEl) bodyEl.scrollTop = 0;
        const infoEl = document.getElementById('versionInfo');
        if (infoEl) infoEl.textContent = 'در حال بارگذاری...';
        try {
            const d = await fetchVersionData() || {};
            const ver = d.version || '';
            const history = Array.isArray(d.history) ? d.history : [];
            document.getElementById('verLabel').textContent = ver ? ('نسخه: ' + ver) : '';
            if (infoEl) {
                if (!ver) {
                    infoEl.textContent = 'اطلاعات نسخه در دسترس نیست.';
                } else {
                    const latest = history.length ? (history[0].date_fa || faDate(history[0].date)) : '';
                    infoEl.textContent = 'نسخه فعلی: ' + ver + (d.commit ? ' (' + d.commit + ')' : '')
                        + (latest ? ' • آخرین تغییر: ' + latest : '')
                        + ' • ' + history.length + ' نسخه';
                }
            }
            renderHistory(history);
        } catch (e) {
            if (infoEl) infoEl.textContent = 'خطا در دریافت اطلاعات نسخه.';
        }
    }
    document.getElementById('openVersion').addEventListener('click', openVersion);
    document.getElementById('closeVersion').addEventListener('click', () => overlay.classList.remove('open'));
    const modalBody = overlay.querySelector('.modal-b');
    const jumpFirst = document.getElementById('jumpFirst');
    if (jumpFirst && modalBody) jumpFirst.addEventListener('click', () => modalBody.scrollTo({ top: modalBody.scrollHeight, behavior: 'smooth' }));
    const jumpLast = document.getElementById('jumpLast');
    if (jumpLast && modalBody) jumpLast.addEventListener('click', () => modalBody.scrollTo({ top: 0, behavior: 'smooth' }));
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.classList.remove('open'); });

    // preload version label quietly
    (async () => { try { const d = await fetchVersionData(); const v = d && d.version; if (v) document.getElementById('verLabel').textContent = 'نسخه: ' + v; } catch(e){} })();

    loadProfile();
</script>
@endpush