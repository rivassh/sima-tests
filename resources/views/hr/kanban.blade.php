@extends('layouts.app')

@section('title', 'داشبورد HR - تابلو کاندیدها (کانبان)')

@push('styles')
<style>
    [x-cloak] { display: none !important; }

    :root {
        --bg: #f8fafc;
        --surface: #ffffff;
        --border: #e2e8f0;
        --text: #0f172a;
        --muted: #64748b;
        --brand: #4f46e5;
        --brand-soft: #eef2ff;
        --success: #059669;
        --warning: #d97706;
        --danger: #dc2626;
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        background: var(--bg);
        color: var(--text);
        font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif;
        font-size: 15px;
        line-height: 1.7;
    }

    .header {
        background: var(--surface);
        border-bottom: 1px solid var(--border);
        padding: 16px 24px;
        position: sticky;
        top: 0;
        z-index: 10;
    }

    .header-inner { max-width: 1320px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; color: var(--text); display: flex; align-items: center; gap: 10px; }
    .header h1 img { width: 36px; height: 36px; }
    .header-nav { display: flex; gap: 8px; flex-wrap: wrap; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--brand-soft); color: var(--brand); }

    .container { max-width: 1320px; margin: 0 auto; padding: 24px; }

    .toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
    .toolbar .summary { color: var(--muted); font-size: 14px; }
    .toolbar .summary strong { color: var(--text); }
    .btn-primary { padding: 9px 16px; border: none; background: var(--brand); color: #fff; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; transition: opacity .2s; }
    .btn-primary:hover { opacity: .9; }
    .btn-primary:disabled { opacity: .6; cursor: not-allowed; }

    .board {
        display: grid;
        grid-template-columns: repeat(5, minmax(200px, 1fr));
        gap: 16px;
        align-items: start;
        overflow-x: auto;
        padding-bottom: 8px;
    }

    .column {
        background: #f1f5f9;
        border: 1px solid var(--border);
        border-radius: 12px;
        padding: 12px;
        min-height: 140px;
        display: flex;
        flex-direction: column;
    }

    .column-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 12px; }
    .column-title { display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 14px; color: var(--text); }
    .column-count { background: var(--surface); border: 1px solid var(--border); border-radius: 999px; padding: 1px 9px; font-size: 12px; color: var(--muted); font-weight: 600; }

    .dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
    .dot-applied { background: #3b82f6; }
    .dot-reviewed { background: #6366f1; }
    .dot-shortlisted { background: #16a34a; }
    .dot-rejected { background: #dc2626; }
    .dot-hired { background: #d97706; }

    .column-applied { border-top: 3px solid #3b82f6; }
    .column-reviewed { border-top: 3px solid #6366f1; }
    .column-shortlisted { border-top: 3px solid #16a34a; }
    .column-rejected { border-top: 3px solid #dc2626; }
    .column-hired { border-top: 3px solid #d97706; }

    .column-body { display: flex; flex-direction: column; gap: 10px; flex: 1 1 auto; }

    .card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: 12px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        transition: box-shadow .2s, transform .2s;
    }
    .card:hover { box-shadow: 0 4px 12px rgba(15, 23, 42, .08); transform: translateY(-1px); }

    .card-name { font-weight: 600; color: var(--text); font-size: 14px; line-height: 1.4; }
    .card-sub { color: var(--muted); font-size: 12px; margin-top: 3px; word-break: break-word; direction: ltr; text-align: right; }
    .card-sub .sep { color: var(--border); margin: 0 4px; }

    .card-skills { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; }
    .skill-badge { font-size: 11px; padding: 2px 8px; background: var(--brand-soft); color: var(--brand); border-radius: 999px; font-weight: 500; }
    .skill-badge.more { background: #f1f5f9; color: var(--muted); }

    .card-meta { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 9px; }
    .meta-item { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: var(--muted); background: #f1f5f9; padding: 2px 8px; border-radius: 6px; }
    .meta-item svg { width: 13px; height: 13px; flex: 0 0 auto; }

    .card-foot { margin-top: 10px; padding-top: 8px; border-top: 1px dashed var(--border); }
    .card-date { font-size: 11px; color: var(--muted); }

    .column-empty { color: var(--muted); font-size: 12px; text-align: center; padding: 18px 8px; opacity: .7; }

    .empty-state { text-align: center; padding: 60px 24px; color: var(--muted); }
    .empty-state svg { width: 64px; height: 64px; margin-bottom: 16px; opacity: .5; }
    .empty-state h3 { margin: 0 0 8px; font-size: 18px; color: var(--text); }
    .empty-state p { margin: 0; font-size: 14px; }

    .loading { text-align: center; padding: 60px 24px; color: var(--muted); }
    .spinner { width: 32px; height: 32px; animation: spin 1s linear infinite; color: var(--brand); }

    .error-box { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; font-size: 14px; }

    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

    @media (max-width: 768px) {
        .container { padding: 16px; }
        .header { padding: 12px 16px; }
    }

    /* --- Circular floating chat widget --- */
    .chat-float { position:fixed; z-index:60; }
    .chat-btn { width:56px; height:56px; border-radius:50%; background:var(--brand); color:#fff; border:none; box-shadow:0 6px 16px rgba(15,23,42,.2); cursor:pointer; display:grid; place-items:center; font-size:24px; line-height:1; transition:transform .2s,opacity .2s,box-shadow .2s; }
    .chat-btn:hover { transform:scale(1.08); opacity:.95; box-shadow:0 8px 24px rgba(15,23,42,.28); }
    .chat-btn:focus-visible { outline:3px solid var(--brand-soft); outline-offset:2px; }
    .chat-backdrop { position:fixed; inset:0; z-index:65; background:rgba(15,23,42,.35); display:none; align-items:center; justify-content:center; }
    .chat-backdrop.open { display:flex; }
    .chat-panel { position:fixed; right:16px; bottom:16px; width:380px; max-height:78vh; display:flex; flex-direction:column; background:var(--surface); border:1px solid var(--border); border-radius:16px; box-shadow:0 12px 48px rgba(15,23,42,.25); overflow:hidden; }
    .chat-panel-header { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:10px 14px; border-bottom:1px solid var(--border); background:#f8fafc; flex-shrink:0; }
    .chat-panel-title { font-weight:700; font-size:14px; color:var(--text); letter-spacing:.4px; }
    .chat-btn-close { border:none; background:transparent; color:var(--muted); border-radius:8px; padding:6px; cursor:pointer; font-size:20px; line-height:1; display:grid; place-items:center; }
    .chat-btn-close:hover { background:#e2e8f0; color:var(--text); }
    .chat-messages { flex:1; overflow-y:auto; padding:12px 14px; display:flex; flex-direction:column; gap:10px; background:var(--bg); outline:none; }
    .chat-msg { display:flex; flex-direction:column; gap:5px; max-width:88%; }
    .chat-msg.user { align-self:flex-end; }
    .chat-msg.assistant { align-self:flex-start; }
    .chat-msg .role { font-size:10.5px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:.04em; }
    .chat-bubble { padding:9px 13px; border-radius:12px; border:1px solid var(--border); white-space:pre-wrap; word-break:break-word; font-size:14px; line-height:1.55; font-family:inherit; }
    .chat-msg.user .chat-bubble { background:var(--brand); color:#fff; border-color:var(--brand); }
    .chat-msg.assistant .chat-bubble { background:#f1f5f9; color:var(--text); border-color:var(--border); }
    .chat-msg.assistant .chat-bubble.streaming { opacity:.9; }
    .chat-composer { display:flex; gap:8px; padding:10px 14px; border-top:1px solid var(--border); background:var(--surface); flex-shrink:0; }
    .chat-composer textarea { flex:1; min-height:40px; max-height:130px; padding:9px 12px; border:1px solid var(--border); border-radius:11px; font:inherit; font-size:14px; resize:vertical; color:var(--text); background:var(--bg); }
    .chat-composer textarea:focus { outline:2px solid var(--brand-soft); border-color:var(--brand); }
    .chat-send { background:var(--brand); color:#fff; border:none; border-radius:11px; width:40px; min-width:40px; height:40px; cursor:pointer; font-size:20px; line-height:1; display:grid; place-items:center; flex-shrink:0; }
    .chat-send:disabled { opacity:.55; cursor:not-allowed; }
    .chat-hint { font-size:12px; color:var(--muted); text-align:center; padding:6px 12px; border-top:1px solid var(--border); background:#f8fafc; flex-shrink:0; }

    /* --- Generative UI widget renderer --- */
    .gui-wrap { margin-top:12px; }
    .gui-widget { border:1px solid var(--border); border-radius:12px; overflow:hidden; background:var(--surface); display:none; animation: guiSlide .25s ease-out; }
    .gui-widget.open { display:block; }
    @keyframes guiSlide { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
    .gui-widget-header { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:10px 14px; border-bottom:1px solid var(--border); background:#f8fafc; flex-shrink:0; }
    .gui-widget-title { font-weight:700; font-size:13px; color:var(--text); letter-spacing:.3px; }
    .gui-badge { font-size:10px; padding:1px 7px; border-radius:999px; background:var(--brand-soft); color:var(--brand); font-weight:700; border:1px solid var(--brand); }
    .gui-btn-close { border:none; background:transparent; color:var(--muted); border-radius:6px; padding:4px; cursor:pointer; font-size:16px; line-height:1; display:grid; place-items:center; }
    .gui-btn-close:hover { background:#e2e8f0; color:var(--text); }
    .gui-widget-body { padding:12px 14px; }
    .gui-empty { text-align:center; color:var(--muted); font-size:13px; padding:24px 8px; }
    .gui-table { width:100%; border-collapse:collapse; font-size:13px; }
    .gui-table th { text-align:right; padding:8px 10px; border-bottom:1px solid var(--border); color:var(--muted); font-size:11.5px; font-weight:700; background:#f8fafc; text-transform:uppercase; letter-spacing:.03em; }
    .gui-table td { padding:8px 10px; border-bottom:1px solid #f1f5f9; color:var(--text); vertical-align:top; }
    .gui-table tr:last-child td { border-bottom:none; }
    .gui-table tr:hover { background:#f8fafc; }
    .gui-cell-name { font-weight:600; color:var(--text); }
    .gui-cell-meta { font-size:11.5px; color:var(--muted); }
    .gui-cards { display:flex; flex-wrap:wrap; gap:10px; }
    .gui-card { background:var(--surface); border:1px solid var(--border); border-radius:10px; padding:11px; width:calc(50% - 5px); box-sizing:border-box; display:flex; flex-direction:column; }
    .gui-card-name { font-weight:700; font-size:14px; color:var(--text); margin-bottom:5px; }
    .gui-card-sub { font-size:12px; color:var(--muted); margin-bottom:7px; word-break:break-word; flex-shrink:0; }
    .gui-card-meta { margin-top:auto; border-top:1px dashed var(--border); padding-top:7px; display:flex; gap:8px; font-size:11px; color:var(--muted); flex-wrap:wrap; }
    @media (max-width:640px){ .chat-panel { right:8px; bottom:8px; left:8px; width:auto; max-height:65vh; border-radius:12px; } .gui-card { width:100%; } .chat-msg { max-width:92%; } }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/mark.svg" alt=""> <span>ســـیــمـا — تابلو کاندیدها</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/hr/candidates">کاندیدها</a>
            <a href="/hr/kanban" class="active">کانبان</a>
        </nav>
    </div>
</header>

<main class="container" role="main" x-data="kanbanApp()" x-init="init()">
    <div class="toolbar">
        <div class="summary">
            مجموع کاندیدها: <strong x-text="total"></strong>
        </div>
        <button type="button" class="btn-primary" @click="load()" :disabled="loading" aria-label="بازخوانی کاندیدها">بازخوانی</button>
    </div>

    <div class="error-box" x-show="error" x-cloak x-text="error" role="alert"></div>

    <!-- Loading -->
    <div class="loading" x-show="loading" x-cloak>
        <svg class="spinner" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-dasharray="31.4 31.4" stroke-linecap="round"/>
        </svg>
        <p style="margin-top:12px;">در حال بارگذاری کاندیدها...</p>
    </div>

    <!-- Board -->
    <div class="board" x-show="!loading && total > 0" x-cloak role="region" aria-label="تابلو کاندیدها">
        <template x-for="col in columns" :key="col.key">
            <section class="column" :class="'column-' + col.key">
                <div class="column-head">
                    <span class="column-title">
                        <span class="dot" :class="'dot-' + col.key" aria-hidden="true"></span>
                        <span x-text="col.label"></span>
                    </span>
                    <span class="column-count" x-text="(grouped[col.key] || []).length"></span>
                </div>
                <div class="column-body">
                    <template x-for="c in (grouped[col.key] || [])" :key="c.id">
                        <article class="card">
                            <div class="card-name" x-text="c.full_name || 'بدون نام'"></div>
                            <div class="card-sub">
                                <template x-if="c.email"><span x-text="c.email"></span></template>
                                <template x-if="!c.email && c.phone"><span x-text="c.phone"></span></template>
                            </div>
                            <div class="card-skills" x-show="(c.skills || []).length">
                                <template x-for="skill in (c.skills || []).slice(0, 4)" :key="skill">
                                    <span class="skill-badge" x-text="skill"></span>
                                </template>
                                <template x-if="(c.skills || []).length > 4">
                                    <span class="skill-badge more" x-text="'+' + ((c.skills || []).length - 4)"></span>
                                </template>
                            </div>
                            <div class="card-meta">
                                <span class="meta-item" x-show="c.experience_years">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.07a2.121 2.121 0 0 1-2.12 2.13H5.87a2.12 2.12 0 0 1-2.13-2.13v-4.07m1.5-7.5h12v-1.5a1.5 1.5 0 0 0-1.5-1.5h-9a1.5 1.5 0 0 0-1.5 1.5v1.5Zm0 0h12m-9 3.75h6" /></svg>
                                    <span x-text="c.experience_years + ' سال تجربه'"></span>
                                </span>
                                <span class="meta-item" x-show="c.source">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0 0c2.5-2.3 4-5.4 4-9a9 9 0 0 0-.5-3M12 21c-2.5-2.3-4-5.4-4-9a9 9 0 0 1 .5-3M3.6 9h16.8M3.6 15h16.8" /></svg>
                                    <span x-text="c.source"></span>
                                </span>
                            </div>
                            <div class="card-foot">
                                <span class="card-date" x-text="formatDate(c.created_at)"></span>
                            </div>
                        </article>
                    </template>
                    <div class="column-empty" x-show="(grouped[col.key] || []).length === 0" x-cloak>خالی</div>
                </div>
            </section>
        </template>
    </div>

    <!-- Empty State -->
    <div class="empty-state" x-show="!loading && !error && total === 0" x-cloak>
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15.659 14.25a4.002 4.002 0 0 0-3.862-3.75 3.98 3.98 0 0 0-2.52 1.13 4 4 0 0 0-1.116 5.344 3.976 3.976 0 0 0 3.7 1.58 3.98 3.98 0 0 0 1.153-5.313 4.003 4.003 0 0 0 .392-2.996" />
        </svg>
        <h3>کاندیدی یافت نشد</h3>
        <p>هیچ کاندیدی در وضعیت‌های فعال وجود ندارد</p>
    </div>

    <!-- Floating circular chat widget -->
    <button type="button" class="chat-float chat-btn" @click="toggleChat" :aria-expanded="chatOpen" aria-label="باز کردن پنل چت">💬</button>

    <!-- Chat panel backdrop -->
    <div class="chat-backdrop" :class="{ open: chatOpen }" @click.self="closeChat" role="region" aria-label="پنل چت دستیار">
        <div class="chat-panel" :class="{ 'open': chatOpen }" x-show="chatOpen" x-cloak role="dialog" aria-modal="true" aria-labelledby="chatPanelTitle">
            <div class="chat-panel-header">
                <span id="chatPanelTitle" class="chat-panel-title">دستیار</span>
                <button type="button" class="chat-btn-close" @click="closeChat" aria-label="بستن چت">×</button>
            </div>
            <div class="chat-messages" x-ref="messages" role="log" aria-live="polite">
                <div class="chat-msg assistant" x-cloak>
                    <div class="role">دستیار</div>
                    <div class="chat-bubble">سلام! می‌توانم در مورد کاندیدها کمک کنم (مثلاً «مهندسان مکانیک شورت‌لیست را نشان بده»).</div>
                </div>
                <template x-for="m in chatMessages" :key="m.id">
                    <div class="chat-msg" :class="m.role">
                        <div class="role" x-text="m.role === 'user' ? 'شما' : 'دستیار'"></div>
                        <div class="chat-bubble" :class="{ 'streaming': m.streaming }" x-text="m.content"></div>
                    </div>
                </template>
                <div class="chat-msg assistant" x-show="chatSending" x-cloak>
                    <div class="role">دستیار</div>
                    <div class="chat-bubble streaming">⏳ در حال پاسخ...</div>
                </div>
                <div class="chat-hint" x-show="chatError" x-text="chatError" style="color:var(--danger);"></div>
            </div>
            <div class="chat-composer">
                <textarea id="chatInput" x-model="chatInput" placeholder="پیام خود را بنویسید..." aria-label="پیام چت" @keydown.enter.prevent="sendChatMessage"></textarea>
                <button type="button" class="chat-send" @click="sendChatMessage" :disabled="chatSending || !chatInput.trim()" title="ارسال">➤</button>
            </div>
        </div>
    </div>

    <!-- Generative UI results widget (chat_table / chat_card) -->
    <div class="gui-wrap">
        <div class="gui-widget" :class="{ open: guiOpen }" x-show="guiOpen" x-cloak role="region" aria-label="نتایج جستجوی دستیار">
            <div class="gui-widget-header">
                <span class="gui-widget-title" x-text="guiTitle"></span>
                <span class="gui-badge" x-text="guiCount + ' نتیجه'"></span>
                <button type="button" class="gui-btn-close" @click="guiOpen = false" aria-label="بستن نتایج">×</button>
            </div>
            <div class="gui-widget-body">
                <div class="gui-empty" x-show="guiCandidates.length === 0" x-cloak>کاندیدی با این تفکیک یافت نشد.</div>
                <table class="gui-table" x-show="guiType === 'chat_table' && guiCandidates.length" role="grid" aria-label="جدول کاندیدها">
                    <thead>
                        <tr>
                            <th scope="col" x-for="col in guiColumns" :key="col" x-text="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="c in guiCandidates" :key="c.id">
                            <tr @click="openCandidate(c.id)" style="cursor:pointer;">
                                <td x-for="col in guiColumns" :key="c.id + '-' + col" class="gui-cell-meta" :class="{'gui-cell-name': col === 'name'}" x-text="col === 'name' ? (c.full_name || 'بدون نام') : (guiCell(c, col))"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <div class="gui-cards" x-show="guiType === 'chat_card' && guiCandidates.length">
                    <template x-for="c in guiCandidates" :key="c.id">
                        <article class="gui-card" @click="openCandidate(c.id)" style="cursor:pointer;">
                            <div class="gui-card-name" x-text="c.full_name || 'بدون نام'"></div>
                            <div class="gui-card-sub" x-text="guiCardSub(c)"></div>
                            <div class="gui-card-meta">
                                <span x-show="c.experience_years" x-text="c.experience_years + ' سال'"></span>
                                <span x-show="c.location" class="sep" x-text="'•'"></span>
                                <span x-show="c.location" x-text="c.location"></span>
                                <span x-show="c.relevance_score !== undefined" x-text="'مطابقت: ' + c.relevance_score"></span>
                            </div>
                        </article>
                    </template>
                </div>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script defer src="/js/vendor/alpine.min.js"></script>
<script>
    function kanbanApp() {
        return {
            columns: [
                { key: 'applied', label: 'درخواست داده' },
                { key: 'reviewed', label: 'بررسی شده' },
                { key: 'shortlisted', label: 'شورت‌لیست' },
                { key: 'rejected', label: 'رد شده' },
                { key: 'hired', label: 'پذیرفته شده' },
            ],
            candidates: [],
            grouped: {},
            total: 0,
            loading: false,
            error: '',

            init() {
                this.grouped = this.emptyGrouped();
                this.load();
            },

            emptyGrouped() {
                const g = {};
                this.columns.forEach((c) => { g[c.key] = []; });
                return g;
            },

            group() {
                const g = this.emptyGrouped();
                this.candidates.forEach((c) => {
                    const status = c.status || 'applied';
                    if (!g[status]) { g[status] = []; }
                    g[status].push(c);
                });
                this.grouped = g;
                this.total = this.candidates.length;
            },

            async apiGet(url) {
                const headers = { 'Accept': 'application/json' };
                const token = localStorage.getItem('sima_chat_token');
                if (token) { headers['Authorization'] = 'Bearer ' + token; }
                const resp = await fetch(url, { headers, credentials: 'same-origin' });
                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }
                return resp.json();
            },

            async load() {
                this.loading = true;
                this.error = '';
                this.candidates = [];
                try {
                    let page = 1;
                    let lastPage = 1;
                    const perPage = 100;
                    do {
                        const params = new URLSearchParams();
                        params.set('page', page);
                        params.set('per_page', perPage);
                        params.set('include_rejected', '1');
                        const data = await this.apiGet('/api/v1/hr/candidates?' + params.toString());
                        if (Array.isArray(data.data)) {
                            this.candidates.push.apply(this.candidates, data.data);
                        }
                        lastPage = (data.meta && data.meta.last_page) ? data.meta.last_page : 1;
                        page += 1;
                    } while (page <= lastPage);
                    this.group();
                } catch (e) {
                    console.error('Kanban load error:', e);
                    this.error = 'خطا در دریافت کاندیدها. اتصال یا دسترسی خود را بررسی کنید.';
                    this.candidates = [];
                    this.group();
                } finally {
                    this.loading = false;
                }
            },

            statusLabel(status) {
                const labels = {
                    applied: 'درخواست داده',
                    reviewed: 'بررسی شده',
                    shortlisted: 'شورت‌لیست',
                    rejected: 'رد شده',
                    hired: 'پذیرفته شده',
                    archived: 'بایگانی'
                };
                return labels[status] || status;
            },

            formatDate(dateStr) {
                if (!dateStr) return '—';
                try {
                    return new Date(dateStr).toLocaleDateString('fa-IR', {
                        year: 'numeric', month: 'short', day: 'numeric'
                    });
                } catch (e) {
                    return String(dateStr).split('T')[0];
                }
            },

            /* --- Chat widget state --- */
            chatOpen: false,
            chatMessages: [],
            chatInput: '',
            chatSending: false,
            chatError: '',
            chatMsgId: 0,

            /* --- Generative UI widget state --- */
            guiOpen: false,
            guiTitle: 'نتایج جستجو',
            guiType: 'chat_table',
            guiColumns: ['name', 'skills', 'experience', 'location', 'relevance_score'],
            guiCandidates: [],
            guiCount: 0,

            toggleChat() { this.chatOpen = !this.chatOpen; },
            closeChat() { this.chatOpen = false; this.chatError = ''; },

            async sendChatMessage() {
                const text = (this.chatInput || '').trim();
                if (!text || this.chatSending) return;
                this.chatError = '';
                const id = ++this.chatMsgId;
                this.chatMessages.push({ id, role: 'user', content: text, streaming: false });
                this.chatInput = '';
                this.chatSending = true;
                try {
                    await this.streamChat(text);
                } catch (e) {
                    console.error('Chat error:', e);
                    this.chatError = 'خطا در ارتباط با دستیار.';
                    this.chatMessages.push({ id: ++this.chatMsgId, role: 'assistant', content: this.chatError, streaming: false });
                } finally {
                    this.chatSending = false;
                }
                if (this.isCandidateSearch(text)) {
                    await this.renderCandidateWidget(text);
                }
            },

            async apiHeaders(accept) {
                const headers = { 'Accept': accept || 'application/json', 'Content-Type': 'application/json' };
                const token = localStorage.getItem('sima_chat_token');
                if (token) headers['Authorization'] = 'Bearer ' + token;
                return headers;
            },

            async streamChat(text) {
                const headers = await this.apiHeaders('text/event-stream');
                const messages = this.chatMessages.map(m => ({ role: m.role, content: m.content }));
                const resp = await fetch('/api/v1/chat/completions?stream=true', {
                    method: 'POST', headers, credentials: 'same-origin',
                    body: JSON.stringify({ model: 'youse', stream: true, messages })
                });
                if (!resp.ok) {
                    const txt = await resp.text().catch(() => '');
                    throw new Error('HTTP ' + resp.status + (txt ? ' ' + txt.slice(0, 120) : ''));
                }
                const reader = resp.body.getReader();
                const decoder = new TextDecoder();
                let buf = '';
                let lastIdx = this.chatMessages.length - 1;
                try {
                    while (true) {
                        const { done, value } = await reader.read();
                        if (done) break;
                        buf += decoder.decode(value, { stream: true });
                        let events = buf.split('\n\n');
                        buf = events.pop();
                        for (const ev of events) this.handleSSEEvent(ev, lastIdx);
                    }
                    if (buf.trim()) this.handleSSEEvent(buf, lastIdx);
                } finally {
                    reader.releaseLock();
                }
            },

            handleSSEEvent(part, lastIdx) {
                const lines = part.split('\n');
                let event = 'message';
                let data = '';
                for (const line of lines) {
                    if (line.startsWith('event: ')) event = line.slice(7);
                    else if (line.startsWith('data: ')) data = line.slice(6);
                }
                if (!data.trim()) return;
                try {
                    const payload = JSON.parse(data);
                    if (event === 'assistant_message' && payload.content !== undefined) {
                        this.chatMessages[lastIdx].content += payload.content;
                        this.chatMessages[lastIdx].streaming = false;
                    } else if (event === 'done') {
                        this.chatMessages[lastIdx].streaming = false;
                    } else if (event === 'error') {
                        this.chatError = payload.message || 'خطای سمت سرور';
                        this.chatMessages[lastIdx].content = this.chatError;
                        this.chatMessages[lastIdx].streaming = false;
                    }
                } catch (e) {
                    // ignore malformed SSE frames
                }
            },

            isCandidateSearch(text) {
                const t = (text || '').toLowerCase();
                return /کاندید|کارجو|رزومه|مهندس|shortlist|شورت‌لیست|candidate| skill|تجربه/.test(t);
            },

            async renderCandidateWidget(query) {
                try {
                    const headers = await this.apiHeaders('application/json');
                    const schemaResp = await fetch('/api/v1/generative-ui/dashboard-schema', {
                        method: 'POST', headers, credentials: 'same-origin',
                        body: JSON.stringify({ widgets: ['chat_table', 'chat_card'], layout: 'grid', filters: [] })
                    });
                    let widgetType = 'chat_table';
                    if (schemaResp.ok) {
                        const sj = await schemaResp.json();
                        const w = (sj.schema && sj.schema.widgets && sj.schema.widgets[0]) || {};
                        widgetType = w.type || 'chat_table';
                        this.guiColumns = (w.config && w.config.columns) || this.guiColumns;
                    }
                } catch (e) {
                    console.debug('Generative UI schema unavailable:', e);
                }
                this.guiType = widgetType;
                this.guiTitle = widgetType === 'chat_card' ? 'کارت‌های کاندیدها' : 'جدول کاندیدها';
                this.guiOpen = true;

                // Filter already-loaded kanban candidates by query terms
                const terms = (query || '').toLowerCase().split(/\s+/).filter(Boolean);
                const faStops = ['را','را ','ها','ان','در','به','از','با','و','یا','کسی','نشان','بده','بدهید','کند','می‌توانم','کمک','دوستان'];
                const keywords = terms.filter(t => t.length > 1 && !faStops.includes(t));
                const match = (c) => {
                    const haystack = [
                        c.full_name, c.email, c.phone, c.location, c.source, c.employment_type,
                        c.education_level, (c.skills || []).join(' ')
                    ].join(' ').toLowerCase();
                    if (keywords.length === 0) return true;
                    return keywords.some(k => haystack.includes(k));
                };
                const filtered = (this.candidates || []).filter(match);
                this.guiCandidates = filtered;
                this.guiCount = filtered.length;
            },

            guiCell(c, col) {
                const map = {
                    name: c.full_name || 'بدون نام',
                    skills: (c.skills || []).join(', '),
                    experience: c.experience_years ? c.experience_years + ' سال' : '—',
                    education: c.education_level || '—',
                    location: c.location || '—',
                    relevance_score: c.relevance_score !== undefined ? c.relevance_score : '—',
                };
                return map[col] !== undefined ? map[col] : (c[col] !== undefined ? c[col] : '—');
            },

            guiCardSub(c) {
                const parts = [];
                if (c.skills && c.skills.length) parts.push((c.skills || []).slice(0, 3).join(', '));
                if (c.experience_years) parts.push(c.experience_years + ' سال تجربه');
                return parts.join(' · ') || 'بدون توضیحات';
            },

            openCandidate(id) {
                window.location.href = '/api/v1/hr/candidates/' + encodeURIComponent(id);
            },
        };
    }
</script>
@endpush