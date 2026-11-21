<div class="sima-menu-wrap">
    <button class="sima-hamburger" id="simaMenuBtn" aria-label="منو" aria-expanded="false" type="button">
        <span></span><span></span><span></span>
    </button>
    <div class="sima-menu" id="simaTopMenu">
        <a href="/">داشبورد</a>
        <a href="/profile">پروفایل</a>
        <a href="/chat">گفتگو با دستیار</a>
        <a href="/chat/history">سوابق گفتگو</a>
        <a href="/hr/kanban">کانبان کاندیدها</a>
        <a href="/hr/inbox">صندوق ورودی</a>
        <a href="/hr/process-list">لیست فرآیندها</a>
        <hr>
        <button class="item" type="button" id="simaOpenVersion">نسخه و تغییرات</button>
        <a href="#" id="simaLogoutLink">خروج</a>
        <div class="ver" id="simaVerLabel"></div>
    </div>
</div>

<button type="button" class="sima-version-badge" id="simaVersionBadge" title="نمایش جزئیات نسخه">v…</button>

<div class="sima-overlay" id="simaVersionOverlay" role="dialog" aria-modal="true" aria-label="نسخه و تغییرات">
    <div class="sima-modal">
        <div class="sima-modal-h">
            <h2>نسخه و سوابق تغییرات</h2>
            <button class="sima-close" type="button" id="simaCloseVersion" aria-label="بستن">×</button>
        </div>
        <div class="sima-modal-b">
            <div id="simaVersionInfo" style="margin-bottom:.75rem;color:#64748b;font-size:.9rem">در حال بارگذاری...</div>
            <ul class="sima-history" id="simaVersionHistory"></ul>
        </div>
    </div>
</div>

<style>
.sima-menu-wrap { position: relative; }
.sima-hamburger { display:inline-flex; flex-direction:column; justify-content:center; gap:4px; width:38px; height:34px; padding:6px 8px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; cursor:pointer; }
.sima-hamburger span { display:block; height:2px; background:#0f172a; border-radius:2px; }
.sima-hamburger:hover { border-color:#4f46e5; background:#eef2ff; }
.sima-menu { display:none; position:absolute; left:0; top:calc(100% + 6px); min-width:220px; background:#fff; border:1px solid #e2e8f0; border-radius:12px; box-shadow:0 8px 24px rgba(15,23,42,.12); padding:.4rem; z-index:200; font-size:.9rem; }
.sima-menu.open { display:block; }
.sima-menu a, .sima-menu button.item { display:flex; width:100%; align-items:center; gap:.5rem; padding:.55rem .7rem; border:0; border-radius:8px; background:transparent; color:#0f172a; font:inherit; font-size:.9rem; text-decoration:none; cursor:pointer; text-align:start; }
.sima-menu a:hover, .sima-menu button.item:hover { background:#eef2ff; color:#4f46e5; }
.sima-menu hr { border:0; border-top:1px solid #e2e8f0; margin:.35rem 0; }
.sima-menu .ver { padding:.4rem .7rem; font-size:.75rem; color:#64748b; }
.sima-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,.45); z-index:300; align-items:center; justify-content:center; padding:1rem; }
.sima-overlay.open { display:flex; }
.sima-modal { background:#fff; border:1px solid #e2e8f0; border-radius:14px; max-width:640px; width:100%; max-height:80vh; display:flex; flex-direction:column; color:#0f172a; }
.sima-modal-h { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.25rem; border-bottom:1px solid #e2e8f0; }
.sima-modal-h h2 { margin:0; font-size:1rem; }
.sima-modal-b { padding:1rem 1.25rem; overflow-y:auto; flex:1 1 auto; min-height:0; -webkit-overflow-scrolling:touch; }
.sima-close { border:0; background:transparent; font-size:1.25rem; cursor:pointer; color:#64748b; }
.sima-history { list-style:none; padding:0; margin:0; }
.sima-history li { padding:.45rem 0; border-bottom:1px solid #e2e8f0; font-size:.85rem; }
.sima-history li:last-child { border-bottom:0; }
.sima-history .hash { font-family:ui-monospace,monospace; color:#4f46e5; }
.sima-history .date { color:#64748b; font-size:.8rem; }
.sima-version-badge { position:fixed; left:.75rem; bottom:.75rem; z-index:250; border:1px solid #e2e8f0; background:rgba(255,255,255,.92); color:#64748b; font:12px/1.4 ui-monospace,monospace; padding:.3rem .55rem; border-radius:999px; cursor:pointer; box-shadow:0 2px 8px rgba(15,23,42,.08); backdrop-filter:blur(4px); direction:ltr; }
.sima-version-badge:hover { color:#4f46e5; border-color:#c7d2fe; background:#fff; }
</style>
<script>
(function(){
  const TOKEN_KEY = 'sima_chat_token';
  const menuBtn = document.getElementById('simaMenuBtn');
  const menu = document.getElementById('simaTopMenu');
  const overlay = document.getElementById('simaVersionOverlay');
  if (!menuBtn || !menu || !overlay) return;
  // always refresh on open so new commits appear
  menuBtn.addEventListener('click', function(){ const o = menu.classList.toggle('open'); menuBtn.setAttribute('aria-expanded', o); });
  document.addEventListener('click', function(e){ if (!e.target.closest('.sima-menu-wrap')) { menu.classList.remove('open'); menuBtn.setAttribute('aria-expanded','false'); } });
  async function fetchVersionData(){
    const token = localStorage.getItem(TOKEN_KEY);
    // Try authenticated API first (live git when available), then static generated file.
    const sources = ['/api/v1/app/version', '/version.json?_=' + Date.now()];
    for (const url of sources) {
      try {
        const headers = { 'Accept':'application/json' };
        if (url.indexOf('/api/') === 0 && token) headers['Authorization'] = 'Bearer '+token;
        const r = await fetch(url, { headers });
        if (!r.ok) continue;
        const j = await r.json().catch(()=>null);
        const d = (j && j.data) ? j.data : j;
        if (d && d.version) return d;
      } catch(e){}
    }
    return null;
  }

  async function openVersion(){
    menu.classList.remove('open');
    overlay.classList.add('open');
    const infoEl = document.getElementById('simaVersionInfo');
    if (infoEl) infoEl.textContent = 'در حال بارگذاری...';
    try {
      const d = await fetchVersionData() || {};
      const ver = d.version || '';
      const label = document.getElementById('simaVerLabel'); if (label) label.textContent = ver ? ('نسخه: '+ver) : '';
      const badge = document.getElementById('simaVersionBadge'); if (badge && ver) badge.textContent = ver;
      if (infoEl) infoEl.textContent = ver ? ('نسخه فعلی: '+ver + (d.commit ? ' ('+d.commit+')' : '')) : 'اطلاعات نسخه در دسترس نیست.';
      const ul = document.getElementById('simaVersionHistory');
      if (ul) {
        ul.innerHTML = '';
        const isFa = (document.documentElement.lang||'').startsWith('fa') || document.documentElement.dir === 'rtl';
        (d.history || []).forEach(function(h){
          const li = document.createElement('li');
          const subject = (isFa && h.subject_fa) ? h.subject_fa : (h.subject||'');
          li.innerHTML = '<span class="hash">'+(h.hash||'')+'</span> <span class="date">'+(h.date||'')+'</span><div>'+String(subject).replace(/</g,'&lt;')+'</div>';
          ul.appendChild(li);
        });
        if (!ul.children.length) ul.innerHTML = '<li>سابقه‌ای یافت نشد.</li>';
      }
    } catch(e){ if (infoEl) infoEl.textContent = 'خطا در دریافت اطلاعات نسخه.'; }
  }
  const logoutLink = document.getElementById('simaLogoutLink'); if (logoutLink) logoutLink.addEventListener('click', function(e){ e.preventDefault(); localStorage.removeItem(TOKEN_KEY); window.location.href = '/'; });
  const openBtn = document.getElementById('simaOpenVersion'); if (openBtn) openBtn.addEventListener('click', openVersion);
  const badgeBtn = document.getElementById('simaVersionBadge'); if (badgeBtn) badgeBtn.addEventListener('click', openVersion);
  const closeBtn = document.getElementById('simaCloseVersion'); if (closeBtn) closeBtn.addEventListener('click', function(){ overlay.classList.remove('open'); });
  overlay.addEventListener('click', function(e){ if (e.target === overlay) overlay.classList.remove('open'); });
  (async function(){ try{ const d=await fetchVersionData(); const v=d&&d.version; const label=document.getElementById('simaVerLabel'); if(v&&label) label.textContent='نسخه: '+v; const badge=document.getElementById('simaVersionBadge'); if(v&&badge) badge.textContent=v; }catch(e){} })();
})();
</script>
