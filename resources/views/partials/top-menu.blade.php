<div class="sima-menu-wrap">
    <button class="sima-hamburger" id="simaMenuBtn" aria-label="{{ __('menu.chat', [], 'fa') }}" aria-expanded="false" type="button">
        <span></span><span></span><span></span>
    </button>
    <div class="sima-menu" id="simaTopMenu">
        @auth
            <a href="{{ route('hr.dashboard') }}">{{ __('menu.dashboard', [], 'fa') }}</a>
            <a href="/profile">{{ __('menu.profile', [], 'fa') }}</a>
            <a href="/chat">{{ __('menu.chat', [], 'fa') }}</a>
            <a href="/chat/history">{{ __('menu.chat_history', [], 'fa') }}</a>
            @can('hr.view')
                <a href="/hr/kanban" data-permission="hr.view">{{ __('menu.kanban', [], 'fa') }}</a>
                <a href="/hr/inbox" data-permission="hr.view">{{ __('menu.inbox', [], 'fa') }}</a>
                <a href="/hr/process-list" data-permission="hr.view">{{ __('menu.process_list', [], 'fa') }}</a>
                <a href="{{ route('hr.fargostar.cases', 'drafts') }}" data-permission="hr.view">{{ __('menu.fargostar_cases', [], 'فراگستر - پرونده‌ها') }}</a>
            @endcan
            @can('admin.access')
                <a href="/admin/guardrails" data-permission="admin.access">{{ __('menu.admin_guardrails', [], 'fa') }}</a>
                <a href="/admin/chat/topics" data-permission="admin.access">{{ __('menu.admin_topics', [], 'fa') }}</a>
            @endcan
        @endauth
        @guest
            <a href="/chat" data-auth-required>{{ __('menu.guest_chat', [], 'fa') }}</a>
        @endguest
        <hr>
        <button class="item" type="button" id="simaOpenVersion">{{ __('menu.version', [], 'fa') }}</button>
        @auth
            <a href="#" id="simaLogoutLink">{{ __('menu.logout', [], 'fa') }}</a>
        @endauth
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
            <div id="simaVersionInfo" style="margin-bottom:.75rem;color:var(--sima-muted);font-size:.9rem">در حال بارگذاری...</div>
            <p class="sima-version-hint">تاریخ‌ها شمسی هستند. با اسکرول تا انتهای فهرست می‌توانید اولین نسخه (روز اول توسعه) را ببینید.</p>
            <ul class="sima-history" id="simaVersionHistory" dir="rtl"></ul>
        </div>
        <div class="sima-modal-f">
            <button type="button" class="sima-jump" id="simaJumpFirst">پرش به اولین نسخه</button>
            <button type="button" class="sima-jump" id="simaJumpLast">پرش به آخرین نسخه</button>
        </div>
    </div>
</div>

<style>
.sima-menu-wrap { position: relative; }
.sima-hamburger { display:inline-flex; flex-direction:column; justify-content:center; gap:4px; width:38px; height:34px; padding:6px 8px; border:1px solid var(--sima-border); border-radius:10px; background:var(--sima-surface); cursor:pointer; font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; }
.sima-hamburger span { display:block; height:2px; background:var(--sima-text); border-radius:2px; }
.sima-hamburger:hover { border-color:var(--sima-brand); background:var(--sima-brand-soft); }
.sima-menu { display:none; position:absolute; left:0; top:calc(100% + 6px); min-width:220px; background:var(--sima-surface); border:1px solid var(--sima-border); border-radius:12px; box-shadow:0 8px 24px color-mix(in srgb, var(--sima-text), transparent 88%); padding:.4rem; z-index:200; font-size:.9rem; direction: rtl; }
.sima-menu.open { display:block; }
.sima-menu a, .sima-menu button.item { display:flex; width:100%; align-items:center; gap:.5rem; padding:.55rem .7rem; border:0; border-radius:8px; background:transparent; color:var(--sima-text); font:inherit; font-size:.9rem; text-decoration:none; cursor:pointer; text-align:start; }
.sima-menu a:hover, .sima-menu button.item:hover { background:var(--sima-brand-soft); color:var(--sima-brand); }
.sima-menu a:focus-visible, .sima-menu button.item:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
.sima-menu hr { border:0; border-top:1px solid var(--sima-border); margin:.35rem 0; }
.sima-menu .ver { padding:.4rem .7rem; font-size:.75rem; color:var(--sima-muted); }
.sima-overlay { display:none; position:fixed; inset:0; background:color-mix(in srgb, var(--sima-text), transparent 65%); z-index:300; align-items:center; justify-content:center; padding:1rem; }
.sima-overlay.open { display:flex; }
.sima-modal { background:var(--sima-surface); border:1px solid var(--sima-border); border-radius:14px; max-width:640px; width:100%; max-height:80vh; display:flex; flex-direction:column; color:var(--sima-text); }
.sima-modal-h { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.25rem; border-bottom:1px solid var(--sima-border); }
.sima-modal-h h2 { margin:0; font-size:1rem; }
.sima-modal-b { padding:1rem 1.25rem; overflow-y:auto; flex:1 1 auto; min-height:0; -webkit-overflow-scrolling:touch; }
.sima-modal-f { display:flex; gap:.5rem; justify-content:flex-end; padding:.75rem 1.25rem; border-top:1px solid var(--sima-border); }
.sima-jump { border:1px solid var(--sima-border); background:var(--sima-surface); color:var(--sima-brand); font:inherit; font-size:.8rem; padding:.35rem .7rem; border-radius:8px; cursor:pointer; font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; }
.sima-jump:hover { background:var(--sima-brand-soft); border-color:color-mix(in srgb, var(--sima-brand), transparent 20%); }
.sima-version-hint { margin:0 0 .75rem; color:var(--sima-muted); font-size:.78rem; }
.sima-close { border:0; background:transparent; font-size:1.25rem; cursor:pointer; color:var(--sima-muted); }
.sima-history { list-style:none; padding:0; margin:0; }
.sima-history li { padding:.45rem 0; border-bottom:1px solid var(--sima-border); font-size:.85rem; }
.sima-history li:last-child { border-bottom:0; }
.sima-history .hash { font-family:ui-monospace,monospace; color:var(--sima-brand); }
.sima-history .date { color:var(--sima-muted); font-size:.8rem; }
.sima-version-badge { position:fixed; inset-inline-start:.75rem; inset-block-end:.75rem; z-index:250; border:1px solid var(--sima-border); background:color-mix(in srgb, var(--sima-surface), transparent 8%); color:var(--sima-muted); font:12px/1.4 ui-monospace,monospace; padding:.3rem .55rem; border-radius:999px; cursor:pointer; box-shadow:0 2px 8px color-mix(in srgb, var(--sima-text), transparent 92%); backdrop-filter:blur(4px); direction:ltr; }
.sima-version-badge:hover { color:var(--sima-brand); border-color:color-mix(in srgb, var(--sima-brand), transparent 20%); background:var(--sima-surface); }
.sima-version-badge:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
.sima-version-badge-slot:empty { display: none; }
.sima-version-badge-slot { display: block; margin-bottom: .5rem; }
.sima-version-badge-slot .sima-version-badge { position: static; inset: auto; align-self: flex-start; box-shadow: none; backdrop-filter: none; }
</style>
<script>
(function(){
  const TOKEN_KEY = 'sima_chat_token';
  const menuBtn = document.getElementById('simaMenuBtn');
  const menu = document.getElementById('simaTopMenu');
  const overlay = document.getElementById('simaVersionOverlay');
  if (!menuBtn || !menu || !overlay) return;
  menuBtn.addEventListener('click', function(){ const o = menu.classList.toggle('open'); menuBtn.setAttribute('aria-expanded', o); });
  document.addEventListener('click', function(e){ if (!e.target.closest('.sima-menu-wrap')) { menu.classList.remove('open'); menuBtn.setAttribute('aria-expanded','false'); } });
  async function fetchVersionData(){
    const token = localStorage.getItem(TOKEN_KEY);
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
  function faDate(value){
    if (!value) return '';
    const iso = String(value).slice(0, 10);
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
    if (!m) return String(value);
    try {
      const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year:'numeric', month:'long', day:'numeric', timeZone:'UTC' }).format(d);
    } catch (e) { return String(value); }
  }
  function renderHistory(history){
    const ul = document.getElementById('simaVersionHistory');
    if (!ul) return;
    ul.innerHTML = '';
    (history || []).forEach(function(h){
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
  async function openVersion(){
    menu.classList.remove('open');
    overlay.classList.add('open');
    const bodyEl = overlay.querySelector('.sima-modal-b');
    if (bodyEl) bodyEl.scrollTop = 0;
    const infoEl = document.getElementById('simaVersionInfo');
    if (infoEl) infoEl.textContent = 'در حال بارگذاری...';
    try {
      const d = await fetchVersionData() || {};
      const ver = d.version || '';
      const history = Array.isArray(d.history) ? d.history : [];
      const label = document.getElementById('simaVerLabel'); if (label) label.textContent = ver ? ('نسخه: '+ver) : '';
      const badge = document.getElementById('simaVersionBadge'); if (badge && ver) badge.textContent = ver;
      if (infoEl) {
        if (!ver) {
          infoEl.textContent = 'اطلاعات نسخه در دسترس نیست.';
        } else {
          const latest = history.length ? (history[0].date_fa || faDate(history[0].date)) : '';
          infoEl.textContent = 'نسخه فعلی: ' + ver + (d.commit ? ' ('+d.commit+')' : '')
            + (latest ? ' • آخرین تغییر: ' + latest : '')
            + ' • ' + history.length + ' نسخه';
        }
      }
      renderHistory(history);
    } catch(e){ if (infoEl) infoEl.textContent = 'خطا در دریافت اطلاعات نسخه.'; }
  }
  const logoutLink = document.getElementById('simaLogoutLink'); if (logoutLink) logoutLink.addEventListener('click', function(e){ e.preventDefault(); localStorage.removeItem(TOKEN_KEY); window.location.href = '/'; });
  const openBtn = document.getElementById('simaOpenVersion'); if (openBtn) openBtn.addEventListener('click', openVersion);
  const badgeBtn = document.getElementById('simaVersionBadge'); if (badgeBtn) badgeBtn.addEventListener('click', openVersion);
  const closeBtn = document.getElementById('simaCloseVersion'); if (closeBtn) closeBtn.addEventListener('click', function(){ overlay.classList.remove('open'); });
  const modalBody = overlay.querySelector('.sima-modal-b');
  const firstBtn = document.getElementById('simaJumpFirst'); if (firstBtn && modalBody) firstBtn.addEventListener('click', function(){ modalBody.scrollTo({ top: modalBody.scrollHeight, behavior: 'smooth' }); });
  const lastBtn = document.getElementById('simaJumpLast'); if (lastBtn && modalBody) lastBtn.addEventListener('click', function(){ modalBody.scrollTo({ top: 0, behavior: 'smooth' }); });
  overlay.addEventListener('click', function(e){ if (e.target === overlay) overlay.classList.remove('open'); });
  document.addEventListener('click', function(e){
    const target = e.target.closest('a[data-auth-required]');
    if (!target) return;
    e.preventDefault();
    if (!localStorage.getItem(TOKEN_KEY)) {
      window.location.href = '/chat';
    } else {
      window.location.href = target.getAttribute('href');
    }
  });
  (async function(){ try{ const d=await fetchVersionData(); const v=d&&d.version; const label=document.getElementById('simaVerLabel'); if(v&&label) label.textContent='نسخه: '+v; const badge=document.getElementById('simaVersionBadge'); if(v&&badge) badge.textContent=v; }catch(e){} })();
  // On mobile, relocate the fixed badge into an inline slot above the composer
  // (if the host page provides one) so it does not overlap the send button.
  const badgeEl = document.getElementById('simaVersionBadge');
  const slot = document.getElementById('simaVersionBadgeSlot');
  const mq = window.matchMedia('(max-width: 640px)');
  function placeBadge(){
    if (!badgeEl || !slot) return;
    if (mq.matches) {
      if (badgeEl.parentNode !== slot) slot.appendChild(badgeEl);
    } else {
      if (badgeEl.parentNode === slot) document.body.appendChild(badgeEl);
    }
  }
  placeBadge();
  if (mq.addEventListener) mq.addEventListener('change', placeBadge);
  else if (mq.addListener) mq.addListener(placeBadge);
})();
</script>
