<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پروفایل کاربری | ســـیــمـا</title>
    <link rel="icon" type="image/svg+xml" href="/images/brand/mark.svg">
    <style>
        :root { --bg:#f8fafc; --surface:#fff; --border:#e2e8f0; --text:#0f172a; --muted:#64748b; --brand:#4f46e5; --brand-soft:#eef2ff; --error:#b91c1c; --ok:#166534; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font:15px/1.7 system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif; }
        .header { background:var(--surface); border-bottom:1px solid var(--border); padding:.75rem 1.25rem; display:flex; align-items:center; justify-content:space-between; gap:1rem; }
        .logo { display:flex; align-items:center; gap:.5rem; font-weight:600; font-size:1.1rem; }
        .logo img { width:30px; height:30px; }
        .main { max-width:720px; margin:2rem auto; padding:0 1rem; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:.75rem; padding:1.5rem; }
        h1 { margin:0 0 1rem; font-size:1.15rem; }
        .field { margin-bottom:1rem; }
        label { display:block; font-size:.85rem; color:var(--muted); margin-bottom:.3rem; }
        input { width:100%; padding:.6rem .75rem; border:1px solid var(--border); border-radius:10px; font:inherit; background:var(--bg); color:var(--text); }
        input:focus { outline:2px solid var(--brand-soft); border-color:var(--brand); }
        input[readonly] { background:#f1f5f9; color:var(--muted); }
        .actions { display:flex; gap:.5rem; margin-top:1.25rem; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:.5rem 1rem; border-radius:10px; border:1px solid var(--border); background:var(--surface); color:var(--text); font:inherit; cursor:pointer; text-decoration:none; }
        .btn:hover { border-color:var(--brand); color:var(--brand); background:var(--brand-soft); }
        .btn-primary { background:var(--brand); color:#fff; border-color:var(--brand); }
        .btn-primary:hover { opacity:.92; color:#fff; }
        .msg { margin-top:.75rem; font-size:.85rem; }
        .msg.ok { color:var(--ok); } .msg.err { color:var(--error); }
        /* hamburger menu */
        .menu-wrap { position:relative; }
        .hamburger { display:inline-flex; flex-direction:column; justify-content:center; gap:4px; width:38px; height:34px; padding:6px 8px; border:1px solid var(--border); border-radius:10px; background:var(--surface); cursor:pointer; }
        .hamburger span { display:block; height:2px; background:var(--text); border-radius:2px; }
        .hamburger:hover { border-color:var(--brand); background:var(--brand-soft); }
        .menu { display:none; position:absolute; left:0; top:calc(100% + 6px); min-width:220px; background:var(--surface); border:1px solid var(--border); border-radius:12px; box-shadow:0 8px 24px rgba(15,23,42,.12); padding:.4rem; z-index:50; }
        .menu.open { display:block; }
        .menu a, .menu button.item { display:flex; width:100%; align-items:center; gap:.5rem; padding:.55rem .7rem; border:0; border-radius:8px; background:transparent; color:var(--text); font:inherit; font-size:.9rem; text-decoration:none; cursor:pointer; text-align:start; }
        .menu a:hover, .menu button.item:hover { background:var(--brand-soft); color:var(--brand); }
        .menu hr { border:0; border-top:1px solid var(--border); margin:.35rem 0; }
        .menu .ver { padding:.4rem .7rem; font-size:.75rem; color:var(--muted); }
        /* modal */
        .overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,.45); z-index:100; align-items:center; justify-content:center; padding:1rem; }
        .overlay.open { display:flex; }
        .modal { background:var(--surface); border:1px solid var(--border); border-radius:14px; max-width:640px; width:100%; max-height:80vh; display:flex; flex-direction:column; }
        .modal-h { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.25rem; border-bottom:1px solid var(--border); }
        .modal-h h2 { margin:0; font-size:1rem; }
        .modal-b { padding:1rem 1.25rem; overflow:auto; }
        .close { border:0; background:transparent; font-size:1.25rem; cursor:pointer; color:var(--muted); }
        .history { list-style:none; padding:0; margin:0; }
        .history li { padding:.45rem 0; border-bottom:1px solid var(--border); font-size:.85rem; }
        .history li:last-child { border-bottom:0; }
        .history .hash { font-family:ui-monospace,monospace; color:var(--brand); }
        .history .date { color:var(--muted); font-size:.8rem; }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo"><img src="/images/brand/mark.svg" alt=""><span>ســـیــمـا</span></div>
        <div class="menu-wrap">
            <button class="hamburger" id="menuBtn" aria-label="منو" aria-expanded="false"><span></span><span></span><span></span></button>
            <div class="menu" id="topMenu">
                <a href="/">داشبورد</a>
                <a href="/profile">پروفایل</a>
                <a href="/chat">گفتگو با دستیار</a>
                <a href="/chat/history">سوابق گفتگو</a>
                <hr>
                <button class="item" type="button" id="openVersion">نسخه و تغییرات</button>
                <a href="/api/v1/auth/logout">خروج</a>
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
                <ul class="history" id="versionHistory"></ul>
            </div>
        </div>
    </div>

    <script>
        const TOKEN_KEY = 'sima_chat_token';
        const token = localStorage.getItem(TOKEN_KEY);
        const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json' };
        if (token) headers['Authorization'] = 'Bearer ' + token;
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
        let versionLoaded = false;
        async function fetchVersionData() {
            const sources = ['/api/v1/app/version', '/version.json'];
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
        async function openVersion() {
            menu.classList.remove('open');
            overlay.classList.add('open');
            if (versionLoaded) return;
            try {
                const d = await fetchVersionData() || {};
                document.getElementById('verLabel').textContent = d.version ? ('نسخه: ' + d.version) : '';
                document.getElementById('versionInfo').textContent = d.version ? ('نسخه فعلی: ' + d.version + (d.commit ? ' ('+d.commit+')' : '')) : 'اطلاعات نسخه در دسترس نیست.';
                const ul = document.getElementById('versionHistory');
                ul.innerHTML = '';
                const isFa = (document.documentElement.lang||'').startsWith('fa') || document.documentElement.dir === 'rtl';
                (d.history || []).forEach(h => {
                    const li = document.createElement('li');
                    const subject = (isFa && h.subject_fa) ? h.subject_fa : (h.subject||'');
                    li.innerHTML = '<span class="hash">' + (h.hash||'') + '</span> <span class="date">' + (h.date||'') + '</span><div>' + String(subject).replace(/</g,'&lt;') + '</div>';
                    ul.appendChild(li);
                });
                if (!ul.children.length) ul.innerHTML = '<li>سابقه‌ای یافت نشد.</li>';
                if (d.version) versionLoaded = true;
            } catch (e) {
                document.getElementById('versionInfo').textContent = 'خطا در دریافت اطلاعات نسخه.';
            }
        }
        document.getElementById('openVersion').addEventListener('click', openVersion);
        document.getElementById('closeVersion').addEventListener('click', () => overlay.classList.remove('open'));
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.classList.remove('open'); });

        // preload version label quietly
        (async () => { try { const d = await fetchVersionData(); const v = d && d.version; if (v) document.getElementById('verLabel').textContent = 'نسخه: ' + v; } catch(e){} })();

        loadProfile();
    </script>

    @include('components.debug-widget')
    <script src="https://www.clarity.ms/tag/z11bd23vsf" async="" defer=""></script>
</body>
</html>
