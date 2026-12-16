@extends('layouts.app')

@section('title', 'سوابق گفتگو | ســـیــمـا')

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
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        min-height: 100vh;
        background: var(--bg);
        color: var(--text);
        font: 15px/1.7 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    }

    a { color: inherit; }

    .shell { max-width: 1100px; margin: 0 auto; padding: 1.25rem; }

    header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        margin-bottom: 1rem;
    }

    h1 { margin: 0; font-size: 1.25rem; }
    .subtitle { margin: .15rem 0 0; color: var(--muted); font-size: .85rem; }
    .header-actions { display: flex; flex-wrap: wrap; gap: .5rem; }

    .button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: .45rem .8rem;
        background: var(--surface);
        color: var(--text);
        font: inherit;
        font-size: .85rem;
        text-decoration: none;
        cursor: pointer;
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    }

    .button:hover { border-color: var(--brand); color: var(--brand); background: var(--brand-soft); }
    .button:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }

    .layout { display: grid; grid-template-columns: minmax(240px, 320px) minmax(0, 1fr); gap: 1rem; }
    .panel { min-width: 0; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; }
    .list-panel { overflow: hidden; }
    .list-header { display: flex; justify-content: space-between; align-items: center; padding: 1rem; border-bottom: 1px solid var(--border); }
    .list-header h2, .conversation-header h2 { margin: 0; font-size: 1rem; }
    .conversation-list { max-height: calc(100vh - 190px); overflow-y: auto; padding: .5rem; }

    .conversation-item {
        display: block;
        width: 100%;
        padding: .75rem;
        border: 1px solid transparent;
        border-radius: 10px;
        background: transparent;
        color: inherit;
        font: inherit;
        text-align: start;
        cursor: pointer;
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    }

    .conversation-item:hover, .conversation-item[aria-current="true"] { border-color: color-mix(in srgb, var(--sima-brand), transparent 60%); background: var(--brand-soft); }
    .conversation-item:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
    .conversation-title { display: block; overflow: hidden; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; max-width: 45ch; }
    .conversation-meta { display: block; margin-top: .2rem; color: var(--muted); font-size: .75rem; }
    .conversation-panel { display: flex; min-height: 65vh; flex-direction: column; }
    .conversation-header { padding: 1rem 1.25rem; border-bottom: 1px solid var(--border); }
    .messages { display: flex; flex: 1; flex-direction: column; gap: .85rem; overflow-y: auto; padding: 1.25rem; }
    .message { max-width: 85%; }
    .message.user { align-self: flex-start; }
    .message.assistant { align-self: flex-end; }
    .message-role { display: block; margin-bottom: .2rem; color: var(--muted); font-size: .75rem; }
    .bubble { padding: .7rem .9rem; border: 1px solid var(--border); border-radius: 14px; white-space: pre-wrap; overflow-wrap: anywhere; }
    .user .bubble { border-color: var(--brand); background: var(--brand); color: #fff; }
    .assistant .bubble { background: var(--sima-brand-soft, #EAF1E3); white-space: normal; }
    .assistant .bubble p:first-child { margin-top: 0; }
    .assistant .bubble p:last-child { margin-bottom: 0; }
    .state { margin: auto; padding: 2rem; color: var(--muted); text-align: center; }
    .state.error { color: var(--error); }

    @media (max-width: 700px) {
        .shell { padding: .75rem; }
        header { align-items: flex-start; flex-direction: column; }
        .layout { grid-template-columns: 1fr; }
        .conversation-list { max-height: 220px; }
        .conversation-panel { min-height: 55vh; }
        .message { max-width: 95%; }
    }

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
<div class="shell">
    <header>
        <div>
            <h1>سوابق گفتگو</h1>
            <p class="subtitle">گفتگوهای قبلی حساب شما</p>
        </div>
        @include('partials.top-menu')
    </header>

    <main class="layout">
        <aside class="panel list-panel" aria-label="فهرست گفتگوها">
            <div class="list-header">
                <h2>گفتگوها</h2>
                <button class="button" id="refresh" type="button">تازه‌سازی</button>
            </div>
            <div class="conversation-list" id="conversation-list" aria-live="polite">
                <p class="state">در حال بارگذاری گفتگوها...</p>
            </div>
        </aside>

        <section class="panel conversation-panel" aria-label="پیام‌های گفتگو">
            <div class="conversation-header">
                <h2 id="conversation-title">یک گفتگو را انتخاب کنید</h2>
            </div>
            <div class="messages" id="messages" aria-live="polite">
                <p class="state">برای دیدن پیام‌ها، یکی از گفتگوها را انتخاب کنید.</p>
            </div>
        </section>
    </main>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/vendor/marked.min.js') }}"></script>
<script src="{{ asset('js/vendor/purify.min.js') }}"></script>
<script>
    const TOKEN_KEY = 'sima_chat_token';
    const conversationList = document.getElementById('conversation-list');
    const messagesEl = document.getElementById('messages');
    const conversationTitle = document.getElementById('conversation-title');
    let activeConversationId = null;
    let messageRequest = 0;

    function showState(container, message, isError = false, includeLoginLink = false) {
        const state = document.createElement('p');
        state.className = 'state' + (isError ? ' error' : '');
        state.textContent = message;
        container.replaceChildren(state);

        if (includeLoginLink) {
            const link = document.createElement('a');
            link.className = 'button';
            link.href = (window.SIMA_PREFIX || '') + '/chat?auth=1';
            link.textContent = 'ورود به دستیار';
            state.append(document.createElement('br'), link);
        }
    }

    async function apiGet(path) {
        const token = localStorage.getItem(TOKEN_KEY);
        if (!token) {
            const error = new Error('برای دیدن سوابق، ابتدا وارد حساب کاربری شوید.');
            error.requiresLogin = true;
            throw error;
        }

        const response = await fetch(path, {
            headers: {
                'Accept': 'application/json',
                'Authorization': 'Bearer ' + token
            }
        });
        const payload = await response.json().catch(() => null);

        if (!response.ok) {
            const error = new Error(payload?.message || 'بارگذاری سوابق گفتگو ناموفق بود.');
            error.requiresLogin = response.status === 401;
            throw error;
        }

        return payload;
    }

    function formatDate(value) {
        if (!value) return '';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';
        return new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
    }

    function renderMarkdown(content) {
        const markedLib = window.marked || {};
        const parse = typeof markedLib.parse === 'function'
            ? markedLib.parse
            : (typeof markedLib === 'function' ? markedLib : null);

        if (!parse || !window.DOMPurify) return null;
        return window.DOMPurify.sanitize(parse.call(markedLib, content));
    }

    function renderConversations(conversations) {
        conversationList.replaceChildren();

        if (conversations.length === 0) {
            showState(conversationList, 'هنوز گفتگویی برای این حساب ثبت نشده است.');
            return;
        }

        conversations.forEach((conversation) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'conversation-item';
            button.dataset.conversationId = String(conversation.id);
            button.setAttribute('aria-current', String(String(conversation.id) === activeConversationId));

            const title = document.createElement('span');
            title.className = 'conversation-title';
            title.textContent = conversation.title || `گفتگو ${formatDate(conversation.last_message_at || conversation.created_at) || '#' + conversation.id}`;

            const meta = document.createElement('span');
            meta.className = 'conversation-meta';
            const count = new Intl.NumberFormat('fa-IR').format(Number(conversation.message_count) || 0);
            meta.textContent = `${formatDate(conversation.last_message_at || conversation.created_at)} · ${count} پیام`;

            button.append(title, meta);
            button.addEventListener('click', () => openConversation(conversation.id));
            conversationList.appendChild(button);
        });
    }

    function renderMessages(messages) {
        messagesEl.replaceChildren();
        const visibleMessages = messages.filter(message => ['user', 'assistant'].includes(message.role));

        if (visibleMessages.length === 0) {
            showState(messagesEl, 'پیامی در این گفتگو ثبت نشده است.');
            return;
        }

        visibleMessages.forEach((message) => {
            const item = document.createElement('article');
            item.className = `message ${message.role}`;

            const role = document.createElement('span');
            role.className = 'message-role';
            role.textContent = message.role === 'user' ? 'شما' : 'ســـیــمـا';

            const bubble = document.createElement('div');
            bubble.className = 'bubble';
            const markdown = message.role === 'assistant' ? renderMarkdown(String(message.content || '')) : null;
            if (markdown === null) {
                bubble.textContent = message.content || '';
            } else {
                bubble.innerHTML = markdown;
            }

            item.append(role, bubble);
            messagesEl.appendChild(item);
        });
    }

    async function openConversation(id) {
        const conversationId = String(id);
        activeConversationId = conversationId;
        const requestId = ++messageRequest;
        conversationTitle.textContent = 'در حال بارگذاری...';
        showState(messagesEl, 'در حال دریافت پیام‌ها...');
        conversationList.querySelectorAll('.conversation-item').forEach((button) => {
            button.setAttribute('aria-current', String(button.dataset.conversationId === conversationId));
        });

        try {
            const payload = await apiGet(`/api/v1/chat/conversations/${encodeURIComponent(conversationId)}`);
            if (requestId !== messageRequest) return;
            if (!Array.isArray(payload?.data)) throw new Error('ساختار پاسخ تاریخچه معتبر نیست.');

            const selected = Array.from(conversationList.querySelectorAll('.conversation-item'))
                .find(button => button.dataset.conversationId === conversationId);
            conversationTitle.textContent = selected?.querySelector('.conversation-title')?.textContent || 'گفتگو';
            renderMessages(payload.data);
        } catch (error) {
            if (requestId !== messageRequest) return;
            conversationTitle.textContent = 'بارگذاری گفتگو ناموفق بود';
            showState(messagesEl, error.message, true, error.requiresLogin === true);
        }
    }

    async function loadConversations() {
        activeConversationId = null;
        messageRequest++;
        showState(conversationList, 'در حال بارگذاری گفتگوها...');
        conversationTitle.textContent = 'یک گفتگو را انتخاب کنید';
        showState(messagesEl, 'برای دیدن پیام‌ها، یکی از گفتگوها را انتخاب کنید.');

        try {
            const payload = await apiGet('/api/v1/chat/conversations');
            if (!Array.isArray(payload?.data)) throw new Error('ساختار پاسخ فهرست گفتگوها معتبر نیست.');
            renderConversations(payload.data);
            if (payload.data.length > 0) {
                await openConversation(payload.data[0].id);
            }
        } catch (error) {
            showState(conversationList, error.message, true, error.requiresLogin === true);
        }
    }

    document.getElementById('refresh').addEventListener('click', loadConversations);
    loadConversations();
</script>
@endpush