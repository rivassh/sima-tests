@extends('layouts.app')

@section('title', 'دستیار هوش مصنوعی ســـیــمـا')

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
        --user: var(--sima-user, {{ config('theme.user') }});
        --assistant: var(--sima-assistant-bubble, #f4f2ff);
        --error-bg: var(--sima-error-soft, #fef2f2);
        --error-border: var(--sima-error-border, #fecaca);
        --error-text: var(--sima-error, #ef4444);
        --widget-bg: var(--sima-surface, #FFFFFF);
        --widget-border: var(--sima-border, #DFE5D9);
        --widget-shadow: var(--sima-shadow, 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1));
        --chat-shell: 960px;
        --chat-gutter: 1rem;
        --chat-avatar: 38px;
        --chat-radius: 16px;
        --chat-ease: 0.2s;
        --chat-canvas: #F7F9F6;
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        background: var(--bg);
        color: var(--text);
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
        font-size: 15px;
        line-height: 1.7;
        height: 100vh;
        overflow: hidden;
    }

    .shell {
        max-width: 860px;
        margin: 0 auto;
        height: 100vh;
        display: flex;
        flex-direction: column;
    }

    header {
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        padding: 1rem 1.5rem;
        background: var(--surface);
        border-bottom: 1px solid var(--border);
    }

    .brand { display: flex; align-items: center; gap: .65rem; }

    .brand-word {
        font-weight: 700;
        font-size: 1.15rem;
        color: var(--brand);
        letter-spacing: .5px;
        line-height: 1;
    }

    .logo {
        width: 38px; height: 38px;
        border-radius: 12px;
        display: block;
        flex: 0 0 38px;
    }

    .brand h1 { margin: 0; font-size: 1.05rem; }
    .brand p { margin: 0; font-size: .8rem; color: var(--muted); }

    .header-actions { display: flex; gap: .5rem; }

    .btn {
        border: 1px solid var(--border);
        background: var(--surface);
        color: var(--text);
        border-radius: 10px;
        padding: .45rem .8rem;
        font: inherit;
        font-size: .85rem;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: .35rem;
    }

    .btn:hover { background: var(--brand-soft); border-color: var(--brand); color: var(--brand); }
    .btn:disabled { opacity: .55; cursor: not-allowed; }

    #messages {
        flex: 1;
        padding: 1.5rem;
        display: flex;
        flex-direction: column;
        gap: 1rem;
        overflow-y: auto;
    }

    .empty {
        margin: auto;
        text-align: center;
        color: var(--muted);
        max-width: 420px;
    }

    .empty h2 { color: var(--text); font-size: 1.1rem; margin: 0 0 .5rem; }

    .examples { display: flex; flex-direction: column; gap: .5rem; margin-top: 1rem; }

    /* Mobile: collapsed examples with a fade hint; tap to expand */
    .examples-fade { display: none; }

    .examples button {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 12px;
        padding: .6rem .8rem;
        font: inherit;
        font-size: .88rem;
        color: var(--text);
        cursor: pointer;
        text-align: start;
    }

    .examples button:hover { border-color: var(--brand); color: var(--brand); }

    .msg { display: flex; gap: .5rem; max-width: 82%; }
    .msg .avatar { flex-shrink: 0; width: var(--chat-avatar, 38px); height: var(--chat-avatar, 38px); border-radius: 50%; background: var(--sima-surface); border: 1px solid var(--sima-border); display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: .85rem; color: var(--sima-text); }
    .msg .msg-body { display: flex; flex-direction: column; gap: .15rem; }
    .msg .msg-body .role { font-size: .72rem; color: var(--sima-muted); }
    .msg.user { flex-direction: row-reverse; align-self: flex-start; }
    .msg.assistant { align-self: flex-end; }
    .msg.progress { align-self: flex-end; }

    .msg .role { font-size: .72rem; color: var(--muted); }
    .msg.progress .role { color: var(--brand); font-weight: 600; }

    .bubble {
        border-radius: 16px;
        padding: .75rem 1rem;
        white-space: pre-wrap;
        word-break: break-word;
        border: 1px solid var(--border);
    }

    .msg.user .bubble { background: var(--user); color: #fff; border-color: var(--user); }
    .msg.assistant .bubble { background: var(--assistant); }
    .msg.error .bubble { background: var(--error-bg); border-color: var(--error-border); color: var(--error-text); position: relative; }
    .msg.progress .bubble {
        display: flex;
        align-items: center;
        gap: .65rem;
        background: var(--brand-soft);
        border-color: var(--brand);
        border-inline-start-width: 3px;
        border-radius: 12px;
    }
    .progress-indicator {
        width: .65rem;
        height: .65rem;
        flex: 0 0 .65rem;
        border-radius: 50%;
        background: var(--brand);
        animation: blink 1.2s infinite;
    }

    .msg.assistant .bubble { position: relative; padding-block-start: 2.35rem; padding-inline-end: 2.5rem; }

    .msg.assistant .copy-btn {
        position: absolute;
        top: .4rem;
        inset-inline-start: .4rem;
        background: var(--widget-bg);
        border: 1px solid var(--widget-border);
        border-radius: 8px;
        width: 28px;
        height: 28px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        transition: opacity .2s;
    }

    .msg.assistant:hover .copy-btn,
    .msg.assistant:focus-within .copy-btn { opacity: 1; }
    .msg.assistant .copy-btn:hover { background: var(--brand-soft); border-color: var(--brand); }
    .msg.assistant .copy-btn svg { width: 14px; height: 14px; }

    .msg.assistant .reload-btn {
        position: absolute;
        top: .4rem;
        inset-inline-start: 2.3rem;
        background: var(--widget-bg);
        border: 1px solid var(--widget-border);
        border-radius: 8px;
        width: 28px;
        height: 28px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        transition: opacity .2s;
    }
    .msg.assistant:hover .reload-btn,
    .msg.assistant:focus-within .reload-btn { opacity: 1; }
    .msg.assistant .reload-btn:hover { background: var(--brand-soft); border-color: var(--brand); }
    .msg.assistant .reload-btn svg { width: 14px; height: 14px; }
    .msg.assistant .reload-btn:disabled { opacity: 0.5; cursor: not-allowed; }

    .msg.error .reload-btn {
        position: absolute;
        top: .4rem;
        inset-inline-start: .4rem;
        background: var(--error-bg);
        border: 1px solid var(--error-border);
        border-radius: 8px;
        width: 28px;
        height: 28px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0.85;
        transition: opacity .2s, border-color .2s;
    }
    .msg.error .reload-btn:hover { opacity: 1; border-color: var(--error-text); }
    .msg.error .reload-btn:focus-visible { outline: 2px solid var(--error-text); outline-offset: 2px; }
    .msg.error .reload-btn svg { width: 14px; height: 14px; stroke: var(--error-text); }
    .msg.error .reload-btn:disabled { opacity: 0.5; cursor: not-allowed; }

    .msg .bubble.widget {
        background: var(--widget-bg);
        border: 1px solid var(--widget-border);
        border-radius: 12px;
        padding-block-start: 2.3rem;
        padding-inline-start: .75rem;
        padding-block-end: .75rem;
        padding-inline-end: 1rem;
        box-shadow: var(--widget-shadow);
        white-space: normal;
        overflow-wrap: anywhere;
    }

    /* Collapsible widget accordion */
    .msg .bubble.widget .widget-collapsible {
        border: 1px solid var(--widget-border);
        border-radius: 8px;
        overflow: hidden;
        background: var(--surface);
    }
    .msg .bubble.widget .widget-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.75rem 1rem;
        background: var(--widget-bg);
        border-bottom: 1px solid var(--widget-border);
        cursor: pointer;
        user-select: none;
        transition: background-color 0.15s ease;
    }
    .msg .bubble.widget .widget-header:hover {
        background: var(--muted);
    }
    .msg .bubble.widget .widget-header:focus-visible {
        outline: 2px solid var(--brand);
        outline-offset: -2px;
    }
    .msg .bubble.widget .widget-title {
        font-weight: 600;
        color: var(--text);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .msg .bubble.widget .widget-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border: 1px solid var(--border);
        border-radius: 6px;
        background: var(--surface);
        color: var(--text);
        transition: transform 0.2s ease, background-color 0.15s ease;
    }
    .msg .bubble.widget .widget-toggle svg {
        width: 16px;
        height: 16px;
        stroke: currentColor;
    }
    .msg .bubble.widget .widget-collapsible.collapsed .widget-toggle {
        transform: rotate(-90deg);
    }
    .msg .bubble.widget .widget-content {
        padding: 0.75rem;
        max-height: 22rem;
        overflow-y: auto;
        overflow-x: auto;
        transition: max-height 0.3s ease-out, opacity 0.2s ease, padding 0.3s ease;
    }
    .msg .bubble.widget .widget-collapsible.collapsed .widget-content {
        max-height: 0;
        padding-top: 0;
        padding-bottom: 0;
        opacity: 0;
        pointer-events: none;
    }
    .msg .bubble.widget .widget-summary {
        font-size: 0.875rem;
        color: var(--muted);
        margin-top: 0.25rem;
        overflow-wrap: anywhere;
        white-space: normal;
    }

    /* Progress accordion specific styles */
    .msg.progress .widget-collapsible.progress-accordion {
        border-left: 3px solid var(--brand);
    }

    .progress-steps {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        padding: 0.25rem 0;
        min-width: 0;
    }

    .progress-step {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        padding: 0.4rem 0.5rem;
        border-radius: 6px;
        transition: all 0.2s ease;
        font-size: 0.875rem;
        line-height: 1.6;
        overflow-wrap: anywhere;
    }

    .progress-step .step-icon {
        flex-shrink: 0;
        width: 1.1rem;
        text-align: center;
        font-size: 1rem;
    }

    .progress-step .step-text {
        flex: 1;
        min-width: 0;
        color: var(--text);
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .progress-step .tool-label {
        color: var(--brand);
        font-weight: 500;
    }

    .progress-step .meta {
        color: var(--muted);
        font-size: 0.75rem;
    }

    .progress-step.current {
        background: var(--brand-soft);
    }

    .progress-step.current .step-text {
        font-weight: 500;
    }

    .progress-step.done {
        background: transparent;
        opacity: 0.7;
    }

    .progress-step.done .step-text {
        color: var(--muted);
    }

    /* Progress step detail styles */
    .progress-step-detail {
        margin-top: 0.75rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--border);
        border-radius: 0 0 6px 6px;
        background: var(--muted);
        animation: slideDown 0.2s ease-out;
    }

    @keyframes slideDown {
        from { opacity: 0; max-height: 0; }
        to { opacity: 1; max-height: 500px; }
    }

    .progress-step-detail[open] {
        max-height: 500px;
    }

    .step-detail-summary {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0.75rem;
        cursor: pointer;
        user-select: none;
        font-weight: 500;
        color: var(--brand);
        border-radius: 4px;
        transition: background-color 0.15s ease;
    }

    .step-detail-summary:hover {
        background: var(--brand-soft);
    }

    .step-detail-summary:focus-visible {
        outline: 2px solid var(--brand);
        outline-offset: -2px;
    }

    .detail-toggle-icon {
        font-size: 0.75rem;
        transition: transform 0.2s ease;
    }

    .progress-step-detail[open] .detail-toggle-icon {
        transform: rotate(90deg);
    }

    .step-detail-content {
        padding: 0.75rem;
    }

    .detail-section {
        margin-bottom: 1rem;
    }

    .detail-section:last-child {
        margin-bottom: 0;
    }

    .detail-section-title {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--muted);
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 0.5rem;
    }

    .detail-json,
    .detail-text {
        margin: 0;
        padding: 0.6rem 0.75rem;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 4px;
        font-size: 0.7rem;
        line-height: 1.6;
        overflow-x: auto;
        max-height: 200px;
        overflow-y: auto;
        color: var(--text);
        font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
        overflow-wrap: anywhere;
        word-break: break-word;
        white-space: pre-wrap;
    }

    .detail-text {
        white-space: pre-wrap;
        word-wrap: break-word;
        overflow-wrap: anywhere;
    }

    /* Request/Response detail styles */
    .progress-detail {
        margin-bottom: 0.5rem;
        border: 1px solid var(--border);
        border-radius: 6px;
        overflow: hidden;
        background: var(--surface);
        min-width: 0;
    }

    .progress-detail:last-of-type {
        margin-bottom: 0.25rem;
    }

    .detail-summary {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0.75rem;
        cursor: pointer;
        user-select: none;
        background: var(--widget-bg);
        border-bottom: 1px solid var(--border);
        transition: background-color 0.15s ease;
    }

    .detail-summary:hover {
        background: var(--muted);
    }

    .detail-summary:focus-visible {
        outline: 2px solid var(--brand);
        outline-offset: -2px;
    }

    .detail-icon {
        font-size: 1rem;
        flex-shrink: 0;
    }

    .detail-title {
        flex: 1;
        min-width: 0;
        font-weight: 600;
        color: var(--text);
        overflow-wrap: anywhere;
    }

    .detail-badge {
        flex-shrink: 0;
        font-size: 0.7rem;
        padding: 0.15rem 0.5rem;
        background: var(--brand-soft);
        color: var(--brand);
        border-radius: 999px;
        font-weight: 600;
    }

    .detail-content {
        padding: 0.75rem;
        overflow-wrap: anywhere;
    }

    .detail-row {
        margin-bottom: 0.35rem;
        font-size: 0.8rem;
        line-height: 1.6;
        color: var(--text);
        overflow-wrap: anywhere;
    }

    .detail-row code {
        font-size: 0.75rem;
        background: var(--muted);
        padding: 0.15rem 0.35rem;
        border-radius: 3px;
        font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
        overflow-wrap: anywhere;
    }

    .detail-json {
        margin: 0;
        font-size: 0.7rem;
        line-height: 1.6;
        max-height: 200px;
    }

    /* Screening result widget */
    .msg .bubble.widget .screening-widget {
        border: 1px solid var(--widget-border);
        border-radius: 8px;
        overflow: hidden;
        background: var(--surface);
    }
    .msg .bubble.widget .screening-header {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        padding: 0.75rem 1rem;
        background: var(--widget-bg);
        border-bottom: 1px solid var(--widget-border);
    }
    .msg .bubble.widget .screening-name {
        font-weight: 600;
        color: var(--text);
        font-size: 1rem;
    }
    .msg .bubble.widget .screening-scores {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .msg .bubble.widget .screening-scores .score {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.5rem;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 4px;
        font-size: 0.8rem;
        color: var(--text);
    }
    .msg .bubble.widget .screening-scores .score.technical { border-color: var(--sima-screening-technical, #3b82f6); color: var(--sima-screening-technical, #3b82f6); }
    .msg .bubble.widget .screening-scores .score.cultural { border-color: var(--sima-screening-cultural, #8b5cf6); color: var(--sima-screening-cultural, #8b5cf6); }
    .msg .bubble.widget .screening-scores .score.overall { border-color: var(--sima-screening-overall, #10b981); color: var(--sima-screening-overall, #10b981); font-weight: 600; }
    .msg .bubble.widget .screening-scores .score.shortlisted { border-color: var(--sima-screening-shortlisted, #f59e0b); color: var(--sima-screening-shortlisted, #f59e0b); }
    .msg .bubble.widget .screening-reasoning-wrapper {
        padding: 1rem;
    }
    .msg .bubble.widget .screening-reasoning {
        margin: 0;
        padding-inline-end: 1.5rem;
        font-size: 0.875rem;
        color: var(--text);
    }
    .msg .bubble.widget .screening-reasoning li {
        margin-bottom: 0.25rem;
        line-height: 1.5;
    }
    .msg .bubble.widget .screening-no-reasoning {
        margin: 0;
        color: var(--muted);
        font-style: italic;
        font-size: 0.875rem;
    }
    .msg.assistant .copy-btn:hover { background: var(--brand-soft); border-color: var(--brand); }
    .msg.assistant .copy-btn svg { width: 14px; height: 14px; }
    .typing span {
        width: 7px; height: 7px; border-radius: 50%;
        background: var(--muted);
        animation: blink 1.2s infinite;
    }
    .typing span:nth-child(2) { animation-delay: .2s; }
    .typing span:nth-child(3) { animation-delay: .4s; }

    @keyframes blink { 0%, 80%, 100% { opacity: .25; } 40% { opacity: 1; } }

    footer {
        flex-shrink: 0;
        border-top: 1px solid var(--border);
        background: var(--surface);
        padding: 1rem 1.5rem;
    }

    .chat-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .75rem; }
    .chat-actions button {
        background: var(--brand-soft);
        border: 1px solid var(--border);
        border-radius: 999px;
        padding: .35rem .75rem;
        color: var(--brand);
        font: inherit;
        font-size: .82rem;
        cursor: pointer;
    }
    .chat-actions button:hover { border-color: var(--brand); }
    .chat-actions button:disabled { opacity: .55; cursor: not-allowed; }

    .topic-picker {
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .6rem 1.5rem;
        background: var(--surface);
        border-bottom: 1px solid var(--border);
    }
    .topic-picker label {
        font-size: .85rem;
        color: var(--muted);
        font-weight: 500;
        white-space: nowrap;
    }
    .topic-picker select {
        padding-block: .35rem;
        padding-inline-start: .6rem;
        padding-inline-end: 2rem;
        border: 1px solid var(--border);
        border-radius: 8px;
        background: var(--bg) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E") no-repeat right .6rem center;
        background-size: 12px 12px;
        color: var(--text);
        font: inherit;
        font-size: .85rem;
        min-width: 180px;
        cursor: pointer;
        appearance: none;
        -webkit-appearance: none;
    }
    .topic-picker select:focus {
        outline: 2px solid var(--brand-soft);
        border-color: var(--brand);
    }

    .stat-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 999px;
        padding: .35rem .75rem;
        font-size: .82rem;
        color: var(--text);
        white-space: nowrap;
    }
    .stat-chip .stat-value { font-weight: 700; color: var(--brand); }
    .stat-chip .stat-label { opacity: .8; }
    .stat-chip.is-stale { border-color: var(--sima-warning, #d97706); }
    .stat-chip.is-stale .stat-label::after { content: ' •'; color: var(--sima-warning, #d97706); }
    .sync-button { border-color: var(--brand) !important; font-weight: 600; }

    .composer { display: flex; gap: .75rem; align-items: flex-end; }

    textarea {
        flex: 1;
        resize: none;
        min-height: 48px;
        max-height: 180px;
        padding: .7rem .9rem;
        border: 1px solid var(--border);
        border-radius: 14px;
        font: inherit;
        background: var(--bg);
        color: var(--text);
    }

    textarea:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }

    .send {
        background: var(--brand);
        color: #fff;
        border: none;
        border-radius: 14px;
        padding: 0 1.4rem;
        height: 48px;
        font: inherit;
        font-weight: 600;
        cursor: pointer;
    }

    .send:disabled { opacity: .5; cursor: not-allowed; }

    .hint { margin: .5rem 0 0; font-size: .75rem; color: var(--muted); }

    .auth-shell {
        position: fixed;
        inset: 0;
        z-index: 1000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(2px);
    }

    .auth-card {
        max-width: 420px;
        width: 100%;
        background: var(--widget-bg);
        border: 1px solid var(--widget-border);
        border-radius: 16px;
        padding: 2rem;
        box-shadow: var(--widget-shadow);
        text-align: center;
    }

    .auth-header { margin-bottom: 1.5rem; }
    .auth-header h1 { font-size: 1.15rem; margin: 0 0 .25rem; }
    .auth-header p { color: var(--muted); font-size: .85rem; margin: 0; }

    .auth-step { text-align: start; }
    .auth-step label { display: block; font-size: .8rem; color: var(--muted); margin-bottom: .35rem; }

    .auth-step input {
        width: 100%;
        padding: .7rem .9rem;
        border: 1px solid var(--border);
        border-radius: 12px;
        font: inherit;
        background: var(--bg);
        color: var(--text);
    }

    .auth-step input:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }

    .auth-hint { font-size: .75rem; color: var(--muted); margin: .5rem 0 0; }
    .auth-error { font-size: .8rem; color: var(--error-text); margin: .5rem 0 0; }
    .text-error { color: var(--error-text); }
    .btn-block { width: 100%; justify-content: center; margin-top: 1rem; }
    .btn-outline { background: transparent; }
    .auth-footer { margin-top: 1.5rem; font-size: .75rem; color: var(--muted); }

    .toast {
        position: fixed;
        top: 1rem;
        inset-inline-start: 1rem;
        z-index: 1200;
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .75rem 1rem;
        background: color-mix(in srgb, var(--sima-success, #22c55e) 8%, transparent);
        color: var(--sima-success, #22c55e);
        border: 1px solid color-mix(in srgb, var(--sima-success, #22c55e) 25%, transparent);
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(15,23,42,.12);
        font-size: .9rem;
        opacity: 0;
        transform: translateY(-8px);
        pointer-events: none;
        transition: opacity .2s, transform .2s;
    }
    .toast.show { opacity: 1; transform: translateY(0); pointer-events: auto; }

    .hidden { display: none !important; }

    /* Markdown tables inside answers: readable, scrollable on narrow screens */
    .msg .bubble table { width: 100%; border-collapse: collapse; font-size: 13px; margin: .4rem 0; }
    .msg .bubble th, .msg .bubble td { border: 1px solid var(--sima-border); padding: 6px 8px; text-align: right; vertical-align: top; }
    .msg .bubble th { background: var(--sima-brand-soft); color: var(--sima-muted); font-weight: 700; }

    /* Mobile: keep the chat area readable and the composer compact */
    @media (max-width: 640px) {
        header {
            padding: .6rem .85rem;
            gap: .5rem;
        }
        .logo { width: 32px; height: 32px; flex: 0 0 32px; border-radius: 10px; }
        .brand-word { font-size: 1.05rem; }
        .btn { padding: .4rem .6rem; font-size: .8rem; }

        #messages { padding: .75rem .85rem; gap: .6rem; }
        .msg { max-width: 92%; }
        .bubble { padding: .6rem .8rem; border-radius: 14px; }

        /* Progress widget: compact header when collapsed */
        .msg .bubble.widget { padding: .5rem; }
        .msg .bubble.widget .widget-header { padding: .55rem .7rem; }
        .msg .bubble.widget .widget-title { font-size: .82rem; }
        .msg .bubble.widget .widget-summary {
            font-size: .76rem;
            max-width: 100%;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }
        .msg .bubble.widget .widget-content { max-height: 16rem; padding: .5rem; }
        .progress-step { font-size: .8rem; padding: .35rem .4rem; }

        /* Tables: horizontal scroll instead of squishing columns */
        .msg .bubble table { display: block; overflow-x: auto; -webkit-overflow-scrolling: touch; white-space: nowrap; }
        .msg .bubble th, .msg .bubble td { white-space: nowrap; padding: 5px 7px; font-size: 12px; }

        footer { padding: .6rem .85rem; }
        .chat-actions { margin-bottom: .5rem; }
        .chat-actions button { padding: .3rem .6rem; font-size: .78rem; }
        .stat-chip { padding: .3rem .6rem; font-size: .78rem; }

        .composer { gap: .5rem; padding-block: .5rem; padding-inline: .75rem; }
        textarea { min-height: 42px; padding: .55rem .7rem; font-size: .9rem; }
        .send { height: 42px; padding: 0 1rem; font-size: .9rem; }
        .hint { display: none; }
    }
</style>
@endpush

@section('content')
<div class="shell">
    <div id="toast" class="toast" role="status" aria-live="polite"></div>
    <div id="auth-screen" class="auth-shell hidden">
        <div class="auth-card">
            <div class="auth-header">
                <img class="logo" src="/images/brand/logo-icon.png" alt="">
                <h1>ورود به دستیار ســـیــمـا</h1>
                <p>با شماره موبایل وارد شوید</p>
            </div>

            <div id="auth-step-phone" class="auth-step active">
                <div class="form-group">
                    <label>شماره موبایل</label>
                    <input type="text" id="phone-input" placeholder="09123456789" maxlength="15">
                </div>
                <button class="btn btn-primary btn-block" id="send-otp-btn">ارسال کد تایید</button>
                <p class="auth-hint" id="otp-timer"></p>
                @if (app()->environment('local', 'development') && config('auth.mobile_otp.dev_mode'))
                    <p class="auth-hint">کد آزمایشی ورود: {{ config('auth.mobile_otp.dev_code') }}</p>
                @endif
            </div>

            <div id="auth-step-otp" class="auth-step hidden">
                <div class="form-group">
                    <label>کد تایید ۶ رقمی</label>
                    <input type="text" id="otp-input" placeholder="۱۲۳۴۵۶" maxlength="6" inputmode="numeric">
                </div>
                <button class="btn btn-primary btn-block" id="verify-otp-btn">تایید و ورود</button>
                <button class="btn btn-text btn-block" id="back-to-phone-btn">بازگشت به شماره موبایل</button>
            </div>
            <p class="auth-error text-error" id="auth-error" style="display: none;"></p>

            <div class="auth-footer">
                <span id="auth-status"></span>
            </div>
        </div>
    </div>

    <div id="jobvision-token-screen" class="auth-shell hidden">
        <div class="auth-card">
            <div class="auth-header">
                <img class="logo" src="/images/brand/logo-icon.png" alt="">
                <h1>تنظیم توکن JobVision</h1>
                <p>توکنBearer جدید کارفرما JobVision را وارد کنید.</p>
            </div>

            <div class="auth-step active">
                <div class="form-group">
                    <label>توکن JobVision</label>
                    <input type="text" id="jobvision-token-input" placeholder="Bearer token را اینجا بچسبانید...">
                </div>
                <div class="auth-error" id="jobvision-token-error" style="display:none;"></div>
                <button class="btn btn-primary btn-block" id="jobvision-token-save-btn">ذخیره و ادامه دریافت داده‌ها</button>
                <button class="btn btn-outline btn-block" id="jobvision-token-cancel-btn" style="margin-top:.5rem;">لغو</button>
            </div>
        </div>
    </div>

    <header>
        <div class="brand" title="دستیار هوش مصنوعی ســـیــمـا — پاسخ‌گویی بر پایه داده‌های آگهی‌های شغلی JobVision">
                <img class="logo" src="/images/brand/logo-icon.png" alt="ســـیــمـا">
            <span class="brand-word">ســـیــمـا</span>
        </div>
        <div class="header-actions">
            <button class="btn" id="clear" type="button">ورود</button>
            <span id="topMenuWrap" class="hidden">@include('partials.top-menu')</span>
        </div>
    </header>

    <div class="topic-picker" id="topic-picker">
        <label for="topic-select">موضوع:</label>
        <select id="topic-select">
            @foreach($topics ?? config('topics.topics', []) as $slug => $topic)
                <option value="{{ $slug }}">{{ $topic['label'] }}</option>
            @endforeach
        </select>
    </div>

    <main id="messages" aria-live="polite">
        <div class="empty" id="empty">
            <h2>چطور می‌توانم کمک کنم؟</h2>
            <p>پرسش خود را درباره آگهی‌های شغلی، مهارت‌های موردنیاز یا وضعیت استخدام بنویسید.</p>
            <div class="examples" id="examples">
                @foreach((($topics ?? []) ? (array_values($topics)[0]['examples'] ?? []) : []) as $example)
                    <button type="button">{{ $example }}</button>
                @endforeach
            </div>
            <button type="button" class="examples-fade" id="examples-fade" aria-expanded="false" aria-controls="examples">نمایش بیشتر</button>
        </div>
    </main>

    <footer>
        <div class="chat-actions" id="chat-actions">
            <button type="button" class="chat-actions-toggle" id="chat-actions-toggle" aria-expanded="false" aria-controls="chat-actions-panel" title="تنظیمات و آمار">
                <span class="chat-actions-ellipsis" aria-hidden="true">⋯</span>
                <span class="chat-actions-toggle-label">تنظیمات</span>
            </button>
            <div class="chat-actions-panel" id="chat-actions-panel" hidden>
                <span class="stat-chip" id="stat-candidates" title="تعداد کارجوها در جدولی که دستیار از آن پاسخ می‌دهد">
                    <span class="stat-value" id="stat-candidates-value">—</span>
                    <span class="stat-label">کارجو</span>
                </span>
                <span class="stat-chip" id="stat-hr" title="کارمندان و دپارتمان‌های همگام‌شده در جداول HR">
                    <span class="stat-value" id="stat-hr-value">—</span>
                    <span class="stat-label">کارمند / <span id="stat-hr-departments-value">—</span> دپارتمان</span>
                </span>
                <button type="button" data-action="collect-jobvision">دریافت داده و رزومه‌های جدید از JobVision</button>
                <button type="button" id="sync-button" class="sync-button" title="اگر اختلافی دیدید، داده‌ها را دوباره همگام کنید">همگام‌سازی (Sync)</button>
                <button type="button" id="jobvision-token-chip" style="display:none;">تنظیم توکن JobVision</button>
            </div>
        </div>
        <span class="sima-version-badge-slot" id="simaVersionBadgeSlot"></span>
        <form class="composer" id="composer">
            <textarea id="input" rows="1" placeholder="پیام خود را بنویسید..." autocomplete="off"></textarea>
            <button class="send" id="send" type="submit">ارسال</button>
        </form>
        <p class="hint">Enter برای ارسال، Shift+Enter برای خط جدید</p>
    </footer>
</div>
@endsection

@push('scripts')
<script src="/js/vendor/marked.min.js"></script>
<script src="/js/vendor/purify.min.js"></script>
<script>
    const ENDPOINT = '/api/v2/chat/completions';
    const topicSelect = document.getElementById('topic-select');
    if (topicSelect) {
        topicSelect.addEventListener('change', () => {
            const slug = topicSelect.value;
            const exs = (TOPIC_EXAMPLES[slug] || []);
            const label = TOPIC_LABELS[slug] || slug;
            const description = TOPIC_DESCRIPTIONS[slug] || '';

            const examplesEl = document.getElementById('examples');
            if (examplesEl) {
                examplesEl.innerHTML = exs.map(e => `<button type="button">${e}</button>`).join('');
                wireExamples();
            }

            // Re-render empty-state title/subtitle for the selected topic.
            const empty = document.getElementById('empty');
            if (empty) {
                const h2 = empty.querySelector('h2');
                const p = empty.querySelector('p');
                if (h2) h2.textContent = label ? 'چطور می‌توانم در مورد ' + escapeHtml(label) + ' کمک کنم؟' : 'چطور می‌توانم کمک کنم؟';
                if (p) p.textContent = description || 'پرسش خود را درباره این موضوع بنویسید.';
            }
        });
    }
    const TOPIC_COLLECTIONS = @json(collect($topics ?? [])->mapWithKeys(fn($t,$slug)=>[$slug=>$t['default_collection'] ?? null]));
    const TOPIC_EXAMPLES = @json(collect($topics ?? [])->mapWithKeys(fn($t,$slug)=>[$slug=>$t['examples'] ?? []]));
    const TOPIC_LABELS = @json(collect($topics ?? [])->mapWithKeys(fn($t,$slug)=>[$slug=>$t['label'] ?? $slug]));
    const TOPIC_DESCRIPTIONS = @json(collect($topics ?? [])->mapWithKeys(fn($t,$slug)=>[$slug=>$t['description'] ?? '']));
    const COLLECTION_ENDPOINT = '/api/v1/chat/collect';
    const COLLECT_STATUS_ENDPOINT = '/api/v1/chat/collect/status';
    const STATS_ENDPOINT = '/api/v1/chat/stats';
    const JOBVISION_TOKEN_ENDPOINT = '/api/v1/chat/jobvision/token';
    const MODEL = 'youse';
    const CHAT_DEBUG_VERBOSE = {{ config('chat.debug.verbose', false) ? 'true' : 'false' }};
    const CHAT_GENERATIVE_UI_ENABLED = {{ config('chat.generative_ui.enabled', false) ? 'true' : 'false' }};
    const SESSION_EXPIRED_MESSAGE = @json(__('chat.errors.session_expired', [], 'fa'));

    const OTP_ENDPOINT = '/api/mobile-auth/send-otp';
    const VERIFY_ENDPOINT = '/api/mobile-auth/verify-otp';
    const TOKEN_KEY = 'sima_chat_token';

    const CHAT_ID_STORAGE_PREFIX = 'sima_chat_';
    const CHAT_PATH_PREFIX = '/chat/';
    const CHAT_CREATE_ENDPOINT = '/api/v1/chat/conversations';
    // GET /api/v1/chat/conversations/{id} returns the persisted messages of a
    // single conversation (used to hydrate a thread on a fresh browser).
    const chatConversationEndpoint = (id) => '/api/v1/chat/conversations/' + encodeURIComponent(id);
    const GUEST_UUID_STORAGE_KEY = 'sima_chat_guest_uuid';
    const INITIAL_CHAT_ID = @json($chatId ?? null);

    const messagesEl = document.getElementById('messages');
    let emptyEl = document.getElementById('empty');
    const form = document.getElementById('composer');
    const inputEl = document.getElementById('input');
    const sendEl = document.getElementById('send');
    const authScreen = document.getElementById('auth-screen');
    const logoutBtn = document.getElementById('logout-btn');
    const jobVisionTokenScreen = document.getElementById('jobvision-token-screen');
    const jobVisionTokenInput = document.getElementById('jobvision-token-input');
    const jobVisionTokenSaveBtn = document.getElementById('jobvision-token-save-btn');
    const jobVisionTokenCancelBtn = document.getElementById('jobvision-token-cancel-btn');
    const jobVisionTokenError = document.getElementById('jobvision-token-error');
    const jobVisionTokenChip = document.getElementById('jobvision-token-chip');
    const statCandidatesChip = document.getElementById('stat-candidates');
    const statCandidatesValue = document.getElementById('stat-candidates-value');
    const statHrChip = document.getElementById('stat-hr');
    const statHrValue = document.getElementById('stat-hr-value');
    const statHrDepartmentsValue = document.getElementById('stat-hr-departments-value');
    const syncButton = document.getElementById('sync-button');

    let history = [];
    let sending = false;
    let authToken = localStorage.getItem(TOKEN_KEY);
    let currentChatId = INITIAL_CHAT_ID || null;
    let currentConversationDbId = null;
    let guestUuid = localStorage.getItem(GUEST_UUID_STORAGE_KEY) || null;
    let currentMessageUuid = null;
    let lastRequestPayload = null;
    let lastUserMessageText = '';
    let lastChatId = null;
    const responseRenderers = new Map();
    let toastTimer = null;
    let chatCreatePromise = null;

    // --- Chat URL / persistence ---
    // NOTE: the message list variable is named `history`, so the History API
    // must always be reached through `window.history`.
    function chatStorageKey(id) {
        return CHAT_ID_STORAGE_PREFIX + id;
    }

    function chatIdFromPath(pathname) {
        const match = /^\/chat\/([^/?#]+)\/?$/.exec(pathname || '');
        if (!match) return null;
        try {
            return decodeURIComponent(match[1]);
        } catch (e) {
            return match[1];
        }
    }

    function persistCurrentChat() {
        if (!currentChatId) return;
        try {
            localStorage.setItem(chatStorageKey(currentChatId), JSON.stringify(history));
        } catch (e) {
            // Storage unavailable or full: keep the conversation in memory only.
        }
    }

    function loadChatMessages(id) {
        if (!id) return [];
        try {
            const raw = localStorage.getItem(chatStorageKey(id));
            if (!raw) return [];
            const parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) return [];
            return parsed
                .filter((m) => m && (m.role === 'user' || m.role === 'assistant') && typeof m.content === 'string')
                .map((m) => ({ role: m.role, content: m.content, format: m.format || 'markdown' }));
        } catch (e) {
            return [];
        }
    }

    /**
     * Ensure a stable UUID identity for this guest session, persisted in
     * localStorage so it survives reloads. Generated lazily on first use.
     * Returns the guest UUID (synchronous; no network required).
     */
    function ensureGuestUuid() {
        if (guestUuid) return guestUuid;
        const id = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID()
            : 'g-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
        guestUuid = id;
        try {
            localStorage.setItem(GUEST_UUID_STORAGE_KEY, id);
        } catch (e) {
            // Storage unavailable: keep the guest UUID in memory only.
        }
        return id;
    }

    /**
     * Async chat id resolver with fallback.
     *
     * Prefers a server-backed conversation (slug_id) created via
     * `POST chat/conversations`, linked to the guest session when the caller
     * is unauthenticated. On any failure, falls back to a client-generated UUID
     * so chat never blocks. The in-flight promise is cached to avoid duplicate
     * calls from concurrent triggers.
     *
     * @returns {Promise<string>} the conversation id (slug_id or client UUID)
     */
    async function ensureChatId() {
        if (currentChatId) return currentChatId;

        ensureGuestUuid();

        if (chatCreatePromise) {
            return chatCreatePromise;
        }

        chatCreatePromise = (async () => {
            try {
                const r = await fetch(CHAT_CREATE_ENDPOINT, {
                    method: 'POST',
                    headers: getAuthHeaders(),
                    body: JSON.stringify({ guest_uuid: guestUuid }),
                });
                if (!r.ok) {
                    throw new Error('create failed: ' + r.status);
                }
                const j = await r.json();
                const slug = j?.data?.slug_id;
                const dbId = j?.data?.id;
                const returnedGuestUuid = j?.data?.guest_uuid ?? null;
                if (!slug) {
                    throw new Error('missing slug_id');
                }

                currentChatId = slug;
                currentConversationDbId = dbId ?? null;
                if (returnedGuestUuid) {
                    guestUuid = returnedGuestUuid;
                    try {
                        localStorage.setItem(GUEST_UUID_STORAGE_KEY, returnedGuestUuid);
                    } catch (e) {}
                }
                const target = CHAT_PATH_PREFIX + encodeURIComponent(slug);
                if (window.location.pathname !== target) {
                    window.history.pushState({ chatId: slug }, '', target);
                }
                try {
                    localStorage.setItem(chatStorageKey(slug), '[]');
                } catch (e) {
                    // Storage unavailable or full: keep the conversation in memory only.
                }
                return slug;
            } catch (e) {
                // Fall back to a client-side UUID so chat never blocks.
                return ensureChatIdSync();
            } finally {
                chatCreatePromise = null;
            }
        })();

        return chatCreatePromise;
    }

    /**
     * Synchronous client-only UUID fallback (no network). Used when the
     * server-backed conversation cannot be created.
     */
    function ensureChatIdSync() {
        if (currentChatId) return currentChatId;
        const id = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID()
            : 'c-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
        currentChatId = id;
        const target = CHAT_PATH_PREFIX + encodeURIComponent(id);
        if (window.location.pathname !== target) {
            window.history.pushState({ chatId: id }, '', target);
        }
        return id;
    }

    function messagesFromHistory() {
        return history.map((m) => ({ role: m.role, content: m.content }));
    }

    // Persist a turn into a chat the user may already have navigated away from.
    function appendToChatHistory(chatId, entry) {
        if (!chatId) return;
        try {
            const existing = loadChatMessages(chatId);
            existing.push(entry);
            localStorage.setItem(chatStorageKey(chatId), JSON.stringify(existing));
        } catch (e) {
            // Ignore: the in-memory conversation is still intact.
        }
    }

    function showToast(message) {
        const toast = document.getElementById('toast');
        if (!toast) return;
        toast.textContent = message;
        toast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('show'), 3500);
    }

    function openAuthModal() {
        authScreen.classList.remove('hidden');
        sendEl.disabled = true;
        inputEl.disabled = true;
        inputEl.placeholder = 'ابتدا وارد حساب کاربری شوید...';
        setAuthStatus('');
        const phoneVisible = !document.getElementById('auth-step-phone').classList.contains('hidden');
        const focusEl = phoneVisible ? document.getElementById('phone-input') : document.getElementById('otp-input');
        if (focusEl) focusEl.focus();
    }

    function closeAuthModal() {
        authScreen.classList.add('hidden');
    }

    function openJobVisionTokenModal() {
        jobVisionTokenScreen.classList.remove('hidden');
        jobVisionTokenInput.value = '';
        jobVisionTokenError.style.display = 'none';
        jobVisionTokenInput.focus();
    }

    function closeJobVisionTokenModal() {
        jobVisionTokenScreen.classList.add('hidden');
        jobVisionTokenError.style.display = 'none';
    }

    function showJobVisionTokenChip() {
        if (jobVisionTokenChip) jobVisionTokenChip.style.display = 'inline-flex';
    }

    async function saveJobVisionToken() {
        const token = jobVisionTokenInput.value.trim();
        if (!token) {
            jobVisionTokenError.textContent = 'توکن را وارد کنید.';
            jobVisionTokenError.style.display = 'block';
            return;
        }

        jobVisionTokenSaveBtn.disabled = true;
        try {
            const r = await fetch(JOBVISION_TOKEN_ENDPOINT, {
                method: 'POST',
                headers: {
                    ...getAuthHeaders(),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ token }),
            });
            const j = await r.json().catch(() => null);

            if (!r.ok) {
                jobVisionTokenError.textContent = j?.message || 'ذخیره توکن ناموفق بود.';
                jobVisionTokenError.style.display = 'block';
                return;
            }

            closeJobVisionTokenModal();
            if (jobVisionTokenChip) jobVisionTokenChip.style.display = 'none';
            showToast('توکن ذخیره شد. دریافت داده‌ها دوباره شروع می‌شود...');
            await collectJobVisionData('دریافت داده و رزومه‌های جدید از JobVision');
        } catch (e) {
            jobVisionTokenError.textContent = 'خطا در ارتباط با سرور.';
            jobVisionTokenError.style.display = 'block';
        } finally {
            jobVisionTokenSaveBtn.disabled = false;
        }
    }

    // --- Auth helpers ---
    function getAuthHeaders() {
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (authToken) {
            headers['Authorization'] = 'Bearer ' + authToken;
        }
        return headers;
    }

    function toPersianDigits(value) {
        const digits = '۰۱۲۳۴۵۶۷۸۹';
        return String(value).replace(/[0-9]/g, (d) => digits[Number(d)]);
    }

    function formatRelativeSync(iso) {
        if (!iso) return null;
        const then = new Date(iso).getTime();
        if (Number.isNaN(then)) return null;
        const diffSec = Math.max(0, Math.floor((Date.now() - then) / 1000));
        if (diffSec < 60) return 'همین حالا';
        if (diffSec < 3600) return `${toPersianDigits(Math.floor(diffSec / 60))} دقیقه پیش`;
        if (diffSec < 86400) return `${toPersianDigits(Math.floor(diffSec / 3600))} ساعت پیش`;
        return `${toPersianDigits(Math.floor(diffSec / 86400))} روز پیش`;
    }

    // --- Deterministic stats chips (no LLM) ---
    async function loadStats() {
        if (!authToken) return;
        try {
            const r = await fetch(STATS_ENDPOINT, { headers: getAuthHeaders(), method: 'GET' });
            if (!r.ok) return;
            const j = await r.json().catch(() => null);
            const d = j?.data;
            if (!d) return;

            if (statCandidatesValue) {
                statCandidatesValue.textContent = toPersianDigits(d.candidates?.total ?? 0);
                statCandidatesChip.title = `در حال بررسی: ${toPersianDigits(d.candidates?.applied ?? 0)} — لیست‌شده: ${toPersianDigits(d.candidates?.shortlisted ?? 0)} — استخدام‌شده: ${toPersianDigits(d.candidates?.hired ?? 0)}`;
            }
            if (statHrValue) {
                statHrValue.textContent = toPersianDigits(d.hr?.employees_total ?? 0);
            }
            if (statHrDepartmentsValue) {
                statHrDepartmentsValue.textContent = toPersianDigits(d.hr?.departments ?? 0);
            }

            const rel = formatRelativeSync(d.last_sync_at);
            if (rel) {
                const base = `آخرین همگام‌سازی: ${rel}`;
                if (statCandidatesChip) statCandidatesChip.title = `${statCandidatesChip.title} — ${base}`;
                if (statHrChip) statHrChip.title = `کارمندان فعال: ${toPersianDigits(d.hr?.employees_active ?? 0)} — ${base}`;
            }
        } catch (e) {
            // Silent: chips are a convenience, not critical.
        }
    }

    function setAuthStatus(text) {
        document.getElementById('auth-status').textContent = text || '';
    }

    function toAsciiDigits(value) {
        return value
            .replace(/[۰-۹]/g, digit => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)))
            .replace(/[٠-٩]/g, digit => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)));
    }

    function normalizeIranianPhone(value) {
        const phone = toAsciiDigits(value).replace(/[\s()-]/g, '');

        if (/^09\d{9}$/.test(phone)) {
            return '+98' + phone.slice(1);
        }
        if (/^9\d{9}$/.test(phone)) {
            return '+98' + phone;
        }
        if (/^98(9\d{9})$/.test(phone)) {
            return '+' + phone;
        }
        if (/^\+98(9\d{9})$/.test(phone)) {
            return phone;
        }

        return null;
    }

    async function checkAuth() {
        authToken = localStorage.getItem(TOKEN_KEY);
        const clearBtn = document.getElementById('clear');
        const menuWrap = document.getElementById('topMenuWrap');
        if (authToken) {
            closeAuthModal();
            setAuthStatus('');
            sendEl.disabled = false;
            inputEl.disabled = false;
            inputEl.placeholder = 'پیام خود را بنویسید...';
            if (clearBtn) clearBtn.classList.add('hidden');
            if (menuWrap) menuWrap.classList.remove('hidden');
            loadStats();
        } else {
            // Allow chat without auth (v2 endpoint doesn't require it)
            sendEl.disabled = false;
            inputEl.disabled = false;
            inputEl.placeholder = 'پیام خود را بنویسید... (اختیاری: برای آمارها و همگام‌سازی، وارد شوید)';
            setAuthStatus('');
            if (clearBtn) { clearBtn.textContent = 'ورود'; clearBtn.dataset.mode = 'login'; clearBtn.classList.remove('hidden'); }
            if (menuWrap) menuWrap.classList.add('hidden');
        }
    }

    // --- OTP login flow ---
    document.getElementById('phone-input').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            document.getElementById('send-otp-btn').click();
        }
    });

    document.getElementById('otp-input').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            document.getElementById('verify-otp-btn').click();
        }
    });

    document.getElementById('send-otp-btn').addEventListener('click', async () => {
        const phoneInput = document.getElementById('phone-input');
        const phone = normalizeIranianPhone(phoneInput.value.trim());
        const err = document.getElementById('auth-error');
        err.textContent = '';
        err.style.display = 'none';
        setAuthStatus('');

        if (!phone) {
            err.textContent = 'شماره موبایل نامعتبر است.';
            err.style.display = 'block';
            return;
        }

        const btn = document.getElementById('send-otp-btn');
        btn.disabled = true;
        btn.textContent = 'ارسال...';

        try {
            const res = await fetch(OTP_ENDPOINT, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ phone })
            });
            const data = await res.json();

            if (!res.ok) {
                throw new Error(data.message || 'خطا در ارسال کد');
            }

            // Show OTP input step
            document.getElementById('auth-step-phone').classList.add('hidden');
            document.getElementById('auth-step-otp').classList.remove('hidden');
            document.getElementById('otp-input').focus();

            // Start countdown timer
            startOtpTimer();
        } catch (e) {
            const err = document.getElementById('auth-error');
            err.textContent = e.message;
            err.style.display = 'block';
        } finally {
            btn.disabled = false;
            btn.textContent = 'ارسال کد تایید';
        }
    });

    document.getElementById('verify-otp-btn').addEventListener('click', async () => {
        const phone = normalizeIranianPhone(document.getElementById('phone-input').value.trim());
        const code = toAsciiDigits(document.getElementById('otp-input').value.trim());
        const err = document.getElementById('auth-error');
        err.textContent = '';
        err.style.display = 'none';
        setAuthStatus('');

        if (!phone) {
            err.textContent = 'شماره موبایل نامعتبر است.';
            err.style.display = 'block';
            return;
        }

        if (!code) {
            err.textContent = 'کد تایید وارد کنید.';
            err.style.display = 'block';
            return;
        }

        const btn = document.getElementById('verify-otp-btn');
        btn.disabled = true;

        try {
            const res = await fetch(VERIFY_ENDPOINT, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ phone, code })
            });
            const data = await res.json();

            if (!res.ok) {
                throw new Error(data.message || 'کد تایید اشتباه است.');
            }

            // Store token
            authToken = data.token;
            localStorage.setItem(TOKEN_KEY, authToken);

            // Hide auth screen and update UI
            await checkAuth();
            showToast('ورود با موفقیت انجام شد.');

            // Redirect all users (including admin) to dashboard after login
            window.location.href = '/hr/dashboard';

            // Welcome message
            addMessage('assistant', 'سلام! به دستیار هوش مصنوعی ســـیــمـا خوش آمدید. چطور می‌توانم کمکتان کنم؟');
        } catch (e) {
            const err = document.getElementById('auth-error');
            err.textContent = e.message;
            err.style.display = 'block';
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('back-to-phone-btn').addEventListener('click', () => {
        document.getElementById('auth-step-otp').classList.add('hidden');
        document.getElementById('auth-step-phone').classList.remove('hidden');
        document.getElementById('auth-error').style.display = 'none';
    });

    function startOtpTimer() {
        let secondsLeft = 60;
        const timerEl = document.getElementById('otp-timer');
        timerEl.textContent = 'کد بین ۶۰ ثانیه دیگر منقضی می‌شود...';
        timerEl.style.color = 'var(--brand)';

        const interval = setInterval(() => {
            secondsLeft--;
            timerEl.textContent = `${secondsLeft} ثانیه دیگر کد منقضی می‌شود`;
            if (secondsLeft <= 0) {
                clearInterval(interval);
                timerEl.textContent = 'کد منقضی شد. لطفاً دوباره ارسال کنید.';
                timerEl.style.color = 'var(--error-text)';
            }
        }, 1000);
    }

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            localStorage.removeItem(TOKEN_KEY);
            authToken = null;
            checkAuth();
        });
    }

    // Auto-open login modal when linked with ?auth=1
    if (new URLSearchParams(window.location.search).get('auth') === '1' && !localStorage.getItem(TOKEN_KEY)) {
        openAuthModal();
        window.history.replaceState(null, '', window.location.pathname);
    }

    // --- Messaging ---
    function scrollToEnd() {
        messagesEl.scrollTop = messagesEl.scrollHeight;
    }

    function showEmptyState() {
        messagesEl.innerHTML = '';
        emptyEl = document.createElement('div');
        emptyEl.id = 'empty';
        emptyEl.className = 'empty';
        const exs = (TOPIC_EXAMPLES[topicSelect?.value] || []).map(e => `<button type="button">${e}</button>`).join('');
        emptyEl.innerHTML = `<h2>چطور می‌توانم کمک کنم؟</h2><p>پرسش خود را درباره موضوع انتخاب‌شده بپرسید.</p><div class="examples" id="examples">${exs}</div><button type="button" class="examples-fade" id="examples-fade" aria-expanded="false" aria-controls="examples">نمایش بیشتر</button>`;
        messagesEl.appendChild(emptyEl);
        wireExamples();
    }

    function renderMessages(messages) {
        messagesEl.innerHTML = '';
        emptyEl = null;
        messages.forEach((m) => addMessage(m.role, m.content, m.format || 'markdown'));
        if (!messages.length) {
            showEmptyState();
        } else {
            scrollToEnd();
        }
    }

    // Load a chat into both the DOM and the `history` message array.
    function restoreChat(id) {
        currentChatId = id || null;
        const restored = loadChatMessages(id);
        history = restored;
        renderMessages(restored);

        // If this browser has no local copy of the conversation, pull the
        // persisted messages from the server. This makes shared links, a fresh
        // browser, or cleared localStorage still render the saved thread
        // instead of an empty screen.
        if (id && restored.length === 0) {
            fetchConversationMessages(id);
        }
    }

    // Fetch the persisted messages of a conversation from the API, render them,
    // and cache them in localStorage. No-op if the user navigated elsewhere
    // while the request was in flight.
    async function fetchConversationMessages(id) {
        if (!id) return;
        try {
            // Guests must present their guest_uuid so the server can authorize
            // reading a guest-owned thread (see conversationMessages access
            // control). Authenticated callers are authorized by their token.
            ensureGuestUuid();
            const base = chatConversationEndpoint(id);
            const url = guestUuid ? base + '?guest_uuid=' + encodeURIComponent(guestUuid) : base;

            const res = await fetch(url, {
                headers: getAuthHeaders(),
                method: 'GET',
            });
            if (!res.ok) return;

            const payload = await res.json();
            if (!payload || payload.status !== 'success' || !Array.isArray(payload.data)) {
                return;
            }

            // The user may have switched to another chat while we waited.
            if (currentChatId !== id) return;

            const mapped = payload.data
                .filter((m) => m && (m.role === 'user' || m.role === 'assistant') && typeof m.content === 'string')
                .map((m) => ({ role: m.role, content: m.content, format: m.format || 'markdown' }));

            if (!mapped.length) return;

            history = mapped;
            try {
                localStorage.setItem(chatStorageKey(id), JSON.stringify(mapped));
            } catch (e) {
                // Storage unavailable or full: keep the conversation in memory only.
            }
            renderMessages(mapped);
        } catch (e) {
            // Network/parse failure: leave the current (empty) view untouched.
        }
    }

    function addMessage(role, content, format = 'markdown') {
        if (emptyEl) {
            emptyEl.remove();
            emptyEl = null;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'msg ' + role;

        const avatar = document.createElement('div');
        avatar.className = 'avatar';
        avatar.textContent = role === 'user' ? 'U' : 'A';

        const msgBody = document.createElement('div');
        msgBody.className = 'msg-body';

        const label = document.createElement('div');
        label.className = 'role';
        label.textContent = role === 'user' ? 'شما' : 'دستیار';

        const bubble = document.createElement('div');
        bubble.className = role === 'assistant' ? 'bubble widget' : 'bubble';

        if (role === 'assistant') {
            const renderedContent = renderResponseContent(content || '', format);

            // Detect if content is a widget (structured content with lists, buttons, etc.)
            const isWidget = /<(ol|ul|li|button|table|details)/i.test(renderedContent);

            if (isWidget) {
                // Wrap widget content in collapsible accordion
                const summary = extractWidgetSummary(renderedContent);
                bubble.innerHTML = `
                    <div class="widget-collapsible" data-collapsed="true">
                        <div class="widget-header" tabindex="0" role="button" aria-expanded="false" aria-controls="widget-content-${Date.now()}">
                            <div>
                                <div class="widget-title">${summary.title}</div>
                                <div class="widget-summary">${summary.description}</div>
                            </div>
                            <button class="widget-toggle" aria-label="باز و بسته کردن">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                            </button>
                        </div>
                        <div id="widget-content-${Date.now()}" class="widget-content" role="region" aria-hidden="true">
                            ${processLinks(renderedContent)}
                        </div>
                    </div>
                `;

                // Add click handler for collapsible
                const collapsible = bubble.querySelector('.widget-collapsible');
                const header = collapsible.querySelector('.widget-header');
                const content = collapsible.querySelector('.widget-content');
                const toggleBtn = collapsible.querySelector('.widget-toggle');

                const toggle = () => {
                    const isCollapsed = collapsible.classList.toggle('collapsed');
                    header.setAttribute('aria-expanded', !isCollapsed);
                    content.setAttribute('aria-hidden', isCollapsed);
                };

                header.addEventListener('click', toggle);
                header.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        toggle();
                    }
                });
            } else {
                bubble.innerHTML = processLinks(renderedContent);
            }
        } else {
            bubble.textContent = content;
        }

        // Add copy button for assistant messages
        if (role === 'assistant') {
            const copyBtn = document.createElement('button');
            copyBtn.className = 'copy-btn';
            copyBtn.title = 'Copy to clipboard';
            copyBtn.setAttribute('aria-label', 'Copy assistant response to clipboard');
            copyBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>';
            copyBtn.addEventListener('click', () => copyToClipboard(content, copyBtn));
            bubble.appendChild(copyBtn);
        }

        msgBody.appendChild(label);
        msgBody.appendChild(bubble);
        wrapper.appendChild(avatar);
        wrapper.appendChild(msgBody);
        messagesEl.appendChild(wrapper);
        scrollToEnd();

        return wrapper;
    }

    function copyToClipboard(text, btn) {
        const fallback = () => {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'absolute';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
        };

        const originalTitle = btn.getAttribute('title');
        const originalLabel = btn.getAttribute('aria-label');

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(() => {
                showCopyFeedback(btn, 'Copied!');
            }).catch(() => {
                fallback();
                showCopyFeedback(btn, 'Copied!');
            });
        } else {
            fallback();
            showCopyFeedback(btn, 'Copied!');
        }
    }

    function showCopyFeedback(btn, message) {
        const originalTitle = btn.getAttribute('title');
        const originalLabel = btn.getAttribute('aria-label');
        btn.setAttribute('title', message);
        btn.setAttribute('aria-label', message);
        setTimeout(() => {
            btn.setAttribute('title', originalTitle);
            btn.setAttribute('aria-label', originalLabel);
        }, 2000);
    }

    // Markdown rendering function (uses marked.js + DOMPurify)
    function renderMarkdown(content) {
        const text = typeof content === 'string' ? content : JSON.stringify(content);
        if (!text) return '';
        // Defensive: tolerate marked.js version drift (v4 vs v5+ API surface).
        // Some builds expose `marked()` as a function and others expose `marked.parse()`.
        const markedLib = window.marked || {};
        const parseFn = typeof markedLib.parse === 'function'
            ? markedLib.parse
            : (typeof markedLib === 'function' ? markedLib : null);
        if (typeof parseFn !== 'function') {
            // Last-resort fallback: escape and render as plain text so the
            // assistant message is still visible instead of blank/broken.
            return String(text || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        try {
            return DOMPurify.sanitize(parseFn.call(markedLib, String(text)));
        } catch (e) {
            return String(text || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
    }

    function registerResponseRenderer(format, renderer) {
        if (typeof format !== 'string' || !format || typeof renderer !== 'function') {
            throw new TypeError('Response renderers require a format name and renderer function.');
        }

        responseRenderers.set(format, renderer);
    }

    function renderResponseContent(content, format = 'markdown') {
        const renderer = responseRenderers.get(format) || responseRenderers.get('plain_text');
        return renderer(content ?? '');
    }

    /**
     * Extract a brief summary from widget content for the collapsible header.
     * @param {string} html - Rendered HTML content.
     * @returns {title: string, description: string} - Object with title and description
     */
    function extractWidgetSummary(html) {
        const temp = document.createElement('div');
        temp.innerHTML = html;

        // Try to find a meaningful title
        let title = 'جزئیات درخواست';
        const h1 = temp.querySelector('h1, h2, h3, h4, strong, b');
        if (h1 && h1.textContent.trim()) {
            title = h1.textContent.trim().slice(0, 60);
        }

        // Try to find a description from first paragraph or list item
        let description = 'برای مشاهده جزئیات باز کنید';
        const firstP = temp.querySelector('p, li, td');
        if (firstP && firstP.textContent.trim()) {
            description = firstP.textContent.trim().slice(0, 120);
        }

        return { title, description };
    }

    /**
     * Rewrite anchor tags in rendered HTML so internal links trigger generative
     * UI navigation and external links open in a new tab with a security
     * warning attribute.
     * @param {string} html - Rendered HTML content.
     * @returns {string} - HTML with processed anchors.
     */
    function processLinks(html) {
        const temp = document.createElement('div');
        temp.innerHTML = html;

        const anchors = temp.querySelectorAll('a');
        anchors.forEach(a => {
            const href = a.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:')) {
                return;
            }

            const isExternal = /^https?:\/\//i.test(href)
                && new URL(href).origin !== window.location.origin;

            if (isExternal) {
                a.setAttribute('target', '_blank');
                a.setAttribute('rel', 'noopener noreferrer');
                a.setAttribute('aria-label', 'باز شدن در tabs جدید: ' + (a.textContent || href));
                const warning = document.createElement('span');
                warning.className = 'link-warning';
                warning.textContent = ' (این پیوند به سایت خارجی می‌رود و در تب جدید باز می‌شود)';
                a.appendChild(warning);
            } else {
                // Internal link: generative UI navigation via pushState.
                if (a.getAttribute('data-internal-link') === 'true') {
                    return;
                }
                a.setAttribute('data-internal-link', 'true');
                a.addEventListener('click', (e) => {
                    e.preventDefault();
                    const target = href.startsWith('/') ? href : '/' + href;
                    if (window.location.pathname !== target) {
                        window.history.pushState({ path: target }, '', target);
                        window.dispatchEvent(new CustomEvent('chat:navigate', { detail: { path: target } }));
                    }
                });
            }
        });

        return temp.innerHTML;
    }

    registerResponseRenderer('markdown', renderMarkdown);
    registerResponseRenderer('plain_text', content => {
        const text = typeof content === 'string' ? content : JSON.stringify(content);
        return text.replace(/[&<>"']/g, character => ({
            '&': '&',
            '<': '<',
            '>': '>',
            '"': '"',
            "'": '\''
        }[character]));
    });
    // Screening widget renderer - passes through pre-rendered HTML
    registerResponseRenderer('screening', content => content);

    function addTypingIndicator(message) {
        const wrapper = document.createElement('div');
        wrapper.className = 'msg progress';
        wrapper.id = 'typing';

        const avatar = document.createElement('div');
        avatar.className = 'avatar';
        avatar.textContent = 'A';

        const msgBody = document.createElement('div');
        msgBody.className = 'msg-body';

        const label = document.createElement('div');
        label.className = 'role';
        label.textContent = 'وضعیت بررسی';

        const bubble = document.createElement('div');
        bubble.className = 'bubble progress-card';
        bubble.setAttribute('role', 'status');
        bubble.setAttribute('aria-live', 'polite');
        const indicator = document.createElement('span');
        indicator.className = 'progress-indicator';
        indicator.setAttribute('aria-hidden', 'true');
        const status = document.createElement('span');
        status.className = 'progress-message';
        status.textContent = message;
        bubble.append(indicator, status);

        msgBody.appendChild(label);
        msgBody.appendChild(bubble);
        wrapper.appendChild(avatar);
        wrapper.appendChild(msgBody);
        messagesEl.appendChild(wrapper);
        scrollToEnd();

        return wrapper;
    }

    function updateProgressIndicator(wrapper, message) {
        const status = wrapper.querySelector('.progress-message');
        if (status && message) {
            status.textContent = message;
        }
    }

    /**
     * Create a persistent progress accordion widget.
     * @param {string} initialMessage - Initial message to show.
     * @param {Object} options - Optional config: endpoint, model, requestPayload.
     * @returns {Object} Progress widget elements { wrapper, content, requestEl, responseEl }.
     */
    function addProgressWidget(initialMessage, options = {}) {
        const wrapper = document.createElement('div');
        wrapper.className = 'msg progress';
        wrapper.id = 'progress-widget-' + Date.now();

        const avatar = document.createElement('div');
        avatar.className = 'avatar';
        avatar.textContent = 'A';

        const msgBody = document.createElement('div');
        msgBody.className = 'msg-body';

        const label = document.createElement('div');
        label.className = 'role';
        label.textContent = 'وضعیت بررسی';

        const bubble = document.createElement('div');
        bubble.className = 'bubble widget';

        // Build request/response detail sections
        const endpoint = options.endpoint || ENDPOINT;
        const model = options.model || MODEL;
        const requestPayload = options.requestPayload || null;

        const requestDetailsHtml = requestPayload ? `
            <details class="progress-detail request-detail">
                <summary class="detail-summary">
                    <span class="detail-icon">📤</span>
                    <span class="detail-title">درخواست ارسال شده به مدل</span>
                    <span class="detail-badge">${model}</span>
                </summary>
                <div class="detail-content">
                    <div class="detail-row"><strong>Endpoint:</strong> <code>${escapeHtml(endpoint)}</code></div>
                    <div class="detail-row"><strong>Model:</strong> <code>${escapeHtml(model)}</code></div>
                    <div class="detail-row"><strong>Payload:</strong></div>
                    <pre class="detail-json">${escapeHtml(JSON.stringify(requestPayload, null, 2))}</pre>
                </div>
            </details>
        ` : '';

        // Accordion structure with steps container
        bubble.innerHTML = `
            <div class="widget-collapsible progress-accordion collapsed" data-collapsed="true">
                <div class="widget-header" tabindex="0" role="button" aria-expanded="false">
                    <div>
                        <div class="widget-title">مراحل پردازش</div>
                        <div class="widget-summary">${initialMessage}</div>
                    </div>
                    <button class="widget-toggle" aria-label="باز و بسته کردن">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>
                </div>
                <div class="widget-content progress-steps" role="region" aria-hidden="true">
                    ${requestDetailsHtml}
                    <div class="progress-step current">
                        <span class="step-icon">⟳</span>
                        <span class="step-text">${initialMessage}</span>
                    </div>
                </div>
            </div>
        `;

        // Add click handler for collapsible
        const collapsible = bubble.querySelector('.widget-collapsible');
        const header = collapsible.querySelector('.widget-header');
        const content = collapsible.querySelector('.widget-content');

        const toggle = () => {
            const isCollapsed = collapsible.classList.toggle('collapsed');
            header.setAttribute('aria-expanded', !isCollapsed);
            content.setAttribute('aria-hidden', isCollapsed);
        };

        header.addEventListener('click', toggle);
        header.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggle();
            }
        });

        // Add click handlers for nested detail summaries
        content.addEventListener('click', (e) => {
            const summary = e.target.closest('.detail-summary');
            if (summary) {
                const details = summary.parentElement;
                details.toggleAttribute('open');
            }
        });

        msgBody.appendChild(label);
        msgBody.appendChild(bubble);
        wrapper.appendChild(avatar);
        wrapper.appendChild(msgBody);
        messagesEl.appendChild(wrapper);
        scrollToEnd();

        return {
            wrapper,
            content: collapsible.querySelector('.progress-steps'),
            requestEl: collapsible.querySelector('.request-detail .detail-content'),
            responseEl: null // Will be set when response arrives
        };
    }

    /**
     * Escape HTML for safe display.
     */
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Add a step to the progress accordion with optional collapsible details.
     * @param {Object} progressContent - The progress-steps container.
     * @param {string} step - Step identifier (reviewing, retrieving_context, etc.).
     * @param {string} message - Human-readable message.
     * @param {Object} metadata - Optional metadata (tool, tool_label, chunks, toolInput, toolOutput, rawResponse, searchStats, etc.).
     */
    function addStepToProgressWidget(progressContent, step, message, metadata = {}) {
        const stepEl = document.createElement('div');
        stepEl.className = 'progress-step';
        stepEl.dataset.step = step;

        const iconMap = {
            'reviewing': '🔍',
            'retrieving_context': '📚',
            'context_ready': '✅',
            'tool_running': '⚙️',
            'tool_done': '✅',
            'synthesizing': '🧠',
            'finalizing': '✍️',
        };

        const icon = metadata.tool ? '🔧' : (iconMap[step] || '•');
        const toolLabel = metadata.tool_label ? ` <span class="tool-label">(${metadata.tool_label})</span>` : '';
        const metaInfo = metadata.chunks != null ? ` <span class="meta">(${metadata.chunks} chunks)</span>` : '';

        // Build collapsible detail section if metadata has details
        let detailHtml = '';
        if (metadata.toolInput || metadata.toolOutput || metadata.rawResponse || metadata.searchStats) {
            const detailId = 'detail-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
            let detailContent = '';

            if (metadata.toolInput) {
                detailContent += `
                    <div class="detail-section">
                        <div class="detail-section-title">ورودی ابزار (Tool Input)</div>
                        <pre class="detail-json">${escapeHtml(JSON.stringify(metadata.toolInput, null, 2))}</pre>
                    </div>
                `;
            }
            if (metadata.toolOutput) {
                detailContent += `
                    <div class="detail-section">
                        <div class="detail-section-title">خروجی ابزار (Tool Output)</div>
                        <pre class="detail-json">${escapeHtml(JSON.stringify(metadata.toolOutput, null, 2))}</pre>
                    </div>
                `;
            }
            if (metadata.searchStats) {
                detailContent += `
                    <div class="detail-section">
                        <div class="detail-section-title">آمار جستجو</div>
                        <pre class="detail-json">${escapeHtml(JSON.stringify(metadata.searchStats, null, 2))}</pre>
                    </div>
                `;
            }
            if (metadata.rawResponse) {
                detailContent += `
                    <div class="detail-section">
                        <div class="detail-section-title">پاسخ خام مدل (Raw Response)</div>
                        <pre class="detail-json">${escapeHtml(typeof metadata.rawResponse === 'string' ? metadata.rawResponse : JSON.stringify(metadata.rawResponse, null, 2))}</pre>
                    </div>
                `;
            }

            if (detailContent) {
                detailHtml = `
                    <details class="progress-step-detail" id="${detailId}">
                        <summary class="step-detail-summary">
                            <span class="detail-toggle-icon">▸</span>
                            <span>جزییات مرحله</span>
                        </summary>
                        <div class="step-detail-content">
                            ${detailContent}
                        </div>
                    </details>
                `;
            }
        }

        stepEl.innerHTML = `
            <span class="step-icon">${icon}</span>
            <span class="step-text">${message}${toolLabel}${metaInfo}</span>
            ${detailHtml}
        `;

        // Add click handler for step detail summary
        if (detailHtml) {
            const summary = stepEl.querySelector('.step-detail-summary');
            const details = stepEl.querySelector('.progress-step-detail');
            summary.addEventListener('click', (e) => {
                e.stopPropagation();
                details.toggleAttribute('open');
                summary.querySelector('.detail-toggle-icon').textContent = details.open ? '▾' : '▸';
            });
        }

        // Mark previous step as done
        const prevCurrent = progressContent.querySelector('.progress-step.current');
        if (prevCurrent) {
            prevCurrent.classList.remove('current');
            prevCurrent.classList.add('done');
            prevCurrent.querySelector('.step-icon').textContent = '✓';
        }

        stepEl.classList.add('current');
        progressContent.appendChild(stepEl);
        scrollToEnd();
    }

    /**
     * Finalize the progress widget - mark all steps complete and collapse.
     * @param {Object} progressContent - The progress-steps container.
     * @param {string} finalMessage - Final completion message.
     */
    function finalizeProgressWidget(progressContent, finalMessage = 'بررسی کامل شد') {
        const currentStep = progressContent.querySelector('.progress-step.current');
        if (currentStep) {
            currentStep.classList.remove('current');
            currentStep.classList.add('done');
            currentStep.querySelector('.step-icon').textContent = '✓';
        }

        // Add final completion step
        const finalStep = document.createElement('div');
        finalStep.className = 'progress-step done';
        finalStep.innerHTML = `<span class="step-icon">✓</span><span class="step-text">${finalMessage}</span>`;
        progressContent.appendChild(finalStep);

        // Update header summary and collapse so the chat is visible by default
        const collapsible = progressContent.closest('.widget-collapsible');
        const summary = collapsible.querySelector('.widget-summary');
        if (summary) summary.textContent = finalMessage;

        if (collapsible) {
            collapsible.classList.add('collapsed');
            collapsible.setAttribute('data-collapsed', 'true');
            const header = collapsible.querySelector('.widget-header');
            if (header) header.setAttribute('aria-expanded', 'false');
            progressContent.setAttribute('aria-hidden', 'true');
        }

        scrollToEnd();
    }

    /**
     * Render screening result as a collapsible widget.
     * @param {Object} result - Screening result from screen_candidate tool.
     * @returns {string|null} HTML string or null if result is invalid.
     */
    function renderScreeningWidget(result) {
        if (!result || !result.success) {
            return null;
        }

        const name = result.full_name || 'نامشخص';
        const technicalScore = result.technical_score ?? 0;
        const culturalScore = result.cultural_score ?? 0;
        const overallScore = result.overall_score ?? 0;
        const shortlisted = result.shortlisted ? '✓' : '✗';
        const reasoning = Array.isArray(result.reasoning) ? result.reasoning : [];

        const reasoningHtml = reasoning.length > 0
            ? '<ul class="screening-reasoning">' + reasoning.map(r => `<li>${r}</li>`).join('') + '</ul>'
            : '<p class="screening-no-reasoning">دلیل‌سازی موجود نیست</p>';

        return `
            <div class="screening-widget">
                <div class="screening-header">
                    <div class="screening-name">${name}</div>
                    <div class="screening-scores">
                        <span class="score technical">فنی: ${technicalScore}</span>
                        <span class="score cultural">فرهنگی: ${culturalScore}</span>
                        <span class="score overall">کلی: ${overallScore}</span>
                        <span class="score shortlisted">لیست کوتاه: ${shortlisted}</span>
                    </div>
                </div>
                <div class="screening-reasoning-wrapper">
                    ${reasoningHtml}
                </div>
            </div>
        `;
    }

    /**
     * Render a render_dynamic_ui payload ({component,title,fields,data,action})
     * into a self-contained HTML widget block.
     * @param {Object} payload - The tool result payload.
     * @returns {string|null} - HTML string or null if payload is invalid.
     */
    function renderDynamicUiWidget(payload) {
        if (!payload || !payload.component || !payload.title) {
            return null;
        }
        const { component, title, fields = [], data = [], action } = payload;
        const esc = escapeHtml;
        let body = '';
        switch (component) {
            case 'table': {
                const cols = fields.length ? fields : (data.length && typeof data[0] === 'object' ? Object.keys(data[0]) : []);
                const header = cols.map(c => `<th style="padding:8px 10px;border-bottom:1px solid var(--sima-border);color:var(--sima-muted);font-size:11.5px;font-weight:700;background:var(--sima-brand-soft);text-transform:uppercase;letter-spacing:.03em;text-align:right;">${esc(String(c))}</th>`).join('');
                const rows = data.map(row => {
                    const cells = cols.map(c => {
                        const v = row && typeof row === 'object' && row[c] !== undefined ? row[c] : '';
                        return `<td style="padding:8px 10px;border-bottom:1px solid color-mix(in srgb, var(--sima-border), transparent 40%);color:var(--sima-text);vertical-align:top;">${esc(String(v))}</td>`;
                    }).join('');
                    return `<tr>${cells}</tr>`;
                }).join('');
                body = `<table style="width:100%;border-collapse:collapse;font-size:13px;direction:rtl;"><thead><tr>${header}</tr></thead><tbody>${rows}</tbody></table>`;
                break;
            }
            case 'card': {
                const rowsHtml = fields.map(f => {
                    const label = typeof f === 'string' ? f : (f.label || '');
                    const value = typeof f === 'string' ? '' : (f.value ?? '');
                    return `<div style="padding:6px 0;border-bottom:1px solid color-mix(in srgb, var(--sima-border), transparent 60%);"><strong style="color:var(--sima-text);font-size:13px;">${esc(String(label))}</strong>: <span style="color:var(--sima-muted);font-size:13px;">${esc(String(value))}</span></div>`;
                }).join('');
                body = `<div style="padding:12px 14px;">${rowsHtml}</div>`;
                break;
            }
            case 'form': {
                const inputsHtml = fields.map(f => {
                    const label = typeof f === 'string' ? f : (f.label || '');
                    const value = typeof f === 'string' ? '' : (f.value ?? '');
                    return `<div style="margin-bottom:10px;"><div style="font-size:13px;color:var(--sima-text);font-weight:600;margin-bottom:3px;">${esc(String(label))}</div><div style="font-size:13px;color:var(--sima-muted);background:var(--sima-surface);border:1px solid var(--sima-border);border-radius:6px;padding:6px 10px;">${esc(String(value))}</div></div>`;
                }).join('');
                body = `<div style="padding:12px 14px;">${inputsHtml}</div>`;
                break;
            }
            case 'chart': {
                body = `<div style="padding:12px 14px;font-size:13px;color:var(--sima-muted);">نمودار: ${esc(String(title))}</div>`;
                break;
            }
            case 'summary': {
                const summaryText = typeof payload.summary === 'string' ? payload.summary : esc(String(payload.data || ''));
                body = `<div style="padding:12px 14px;"><div style="font-size:13px;color:var(--sima-text);line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;">${esc(String(summaryText))}</div></div>`;
                break;
            }
            case 'sections': {
                const sections = Array.isArray(payload.sections) ? payload.sections : [];
                const sectionsHtml = sections.map(sec => {
                    const sTitle = typeof sec === 'string' ? sec : (sec.title || '');
                    const sBody = typeof sec === 'string' ? '' : (sec.body ?? '');
                    return `<div style="margin-bottom:12px;padding:10px 12px;background:var(--sima-brand-soft);border-radius:8px;border:1px solid color-mix(in srgb, var(--sima-brand), transparent 60%);"><div style="font-size:13px;font-weight:600;color:var(--sima-brand);margin-bottom:4px;">${esc(String(sTitle))}</div><div style="font-size:13px;color:var(--sima-text);line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;">${esc(String(sBody))}</div></div>`;
                }).join('');
                body = `<div style="padding:12px 14px;">${sectionsHtml}</div>`;
                break;
            }
            default: {
                body = `<div style="padding:12px 14px;font-size:13px;color:var(--sima-muted);">${esc(String(payload.data || ''))}</div>`;
            }
        }
        const actionHtml = action ? `<div style="margin-top:8px;padding-top:8px;border-top:1px solid color-mix(in srgb, var(--sima-border), transparent 60%);font-size:12px;color:var(--sima-muted);"><strong>عمل:</strong> <code style="color:var(--sima-brand);background:var(--sima-brand-soft);padding:1px 6px;border-radius:4px;">${esc(String(action))}</code></div>` : '';
        return `
            <div class="widget-collapsible" data-collapsed="true" style="border:1px solid var(--sima-border);border-radius:8px;overflow:hidden;background:var(--sima-surface);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">
                <div class="widget-header" tabindex="0" role="button" aria-expanded="false" style="display:flex;align-items:center;justify-content:space-between;padding:0.75rem 1rem;background:var(--sima-brand-soft);border-bottom:1px solid var(--sima-border);cursor:pointer;user-select:none;transition:background-color 0.15s ease;">
                    <div>
                        <div class="widget-title" style="font-weight:600;color:var(--sima-text);display:flex;align-items:center;gap:0.5rem;">${esc(String(title))}</div>
                    </div>
                    <button class="widget-toggle" aria-label="باز و بسته کردن" style="display:flex;align-items:center;justify-content:center;width:28px;height:28px;border:1px solid var(--sima-border);border-radius:6px;background:var(--sima-surface);color:var(--sima-text);transition:transform 0.2s ease,background-color 0.15s ease;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </button>
                </div>
                <div class="widget-content" style="padding:0.75rem;max-height:22rem;overflow-y:auto;overflow-x:hidden;transition:max-height 0.3s ease-out,opacity 0.2s ease,padding 0.3s ease;">${body}${actionHtml}</div>
            </div>
        `;
    }

    /**
     * Render structured {url, internal, label} links from final_answer.links.
     * Internal links become pushState navigation when generative UI is on;
     * otherwise links render as plain text (backward-compatible text-only mode).
     * @param {Array} links - Array of {url, internal, label}.
     * @returns {string} - HTML block (empty when no links).
     */
    function renderLinksBlock(links) {
        if (!links || !links.length) {
            return '';
        }
        const esc = escapeHtml;
        const items = links.map(link => {
            const label = esc(String(link.label || link.url));
            const url = esc(String(link.url));
            if (CHAT_GENERATIVE_UI_ENABLED) {
                return `<a href="${url}">${label}</a>`;
            }
            return `<span>${label}</span>`;
        }).join(' ');
        return `<div class="detail-section"><div class="detail-section-title">پیوندها</div><div class="detail-text">${items}</div></div>`;
    }

    async function readChatStream(response, typing) {
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        let answer = '';
        let answerFormat = 'markdown';
        let rawResponseData = null; // Store full assistant_message event data
        let thinkingContent = ''; // Model thinking, only populated when CHAT_DEBUG_VERBOSE is on

        const handleFrame = (frame) => {
            const lines = frame.split(/\r?\n/);
            const event = lines.find(line => line.startsWith('event:'))?.slice(6).trim();
            const dataText = lines
                .filter(line => line.startsWith('data:'))
                .map(line => line.slice(5).trimStart())
                .join('\n');

            if (!event || !dataText) {
                return;
            }

            let data;
            try {
                data = JSON.parse(dataText);
            } catch (error) {
                throw new Error('پاسخ جریانی سرور قابل‌خواندن نیست.');
            }

            if (event === 'status') {
                // Canonical, server-defined progress steps. Labels derive only
                // from known pipeline phases and allowlisted metadata; the
                // server `message` is used verbatim when present. No model
                // reasoning/thought text is ever rendered here.
                const steps = {
                    'reviewing': 'در حال بررسی درخواست...',
                    'retrieving_context': 'در حال جستجو در منابع مرتبط...',
                    'context_ready': (data.chunks != null ? data.chunks + ' قطعه یافت شد' : 'اطلاعات مرتبط آماده شد'),
                    'tool_running': 'در حال انجام: ' + (data.tool_label || data.tool || 'مرحله'),
                    'tool_done': 'مرحله تکمیل شد' + (data.tool_label ? ' (' + data.tool_label + ')' : ''),
                    'synthesizing': 'در حال آماده‌سازی پاسخ...',
                    'finalizing': 'در حال نوشتن پاسخ...',
                };
                // Hard guard: never render any reasoning-like field even if a
                // malicious or buggy upstream payload carries one.
                const reasoningKeys = ['reasoning', 'reasoning_content', 'reasoning_details', 'thought', 'thoughts', 'internal_thought', 'analysis', 'chain_of_thought', 'cot'];
                for (const rk of reasoningKeys) {
                    if (data.hasOwnProperty(rk)) {
                        console.warn('Refusing to render reasoning field in status event:', rk);
                        return;
                    }
                }
                const stepFn = steps[data.step];
                const message = typeof stepFn === 'function' ? stepFn(data) : (stepFn || data.message || 'در حال پردازش...');
                addStepToProgressWidget(typing, data.step, message, data);
            } else if (event === 'tool_execution_start') {
                const messages = {
                    candidates: 'در حال جست‌وجوی پروفایل‌های ذخیره‌شده...',
                    screen_candidate: 'در حال ارزیابی شواهد پروفایل‌ها با معیارهای شغل...',
                    retrieve_context: 'در حال بازیابی اطلاعات مرتبط...'
                };
                addStepToProgressWidget(typing, 'tool_running', messages[data.tool] || 'در حال اجرای مرحلهٔ بعدی بررسی...', {
                    tool: data.tool,
                    tool_label: data.tool_label,
                });
            } else if (event === 'tool_execution_end') {
                if (data.tool === 'candidates' && data.result?.search_stats) {
                    const stats = data.result.search_stats;
                    const sources = Object.entries(stats.source_breakdown || {})
                        .map(([source, count]) => `${source}: ${count}`)
                        .join('، ');
                    const sourcePart = sources ? ` (${sources})` : '';
                    addStepToProgressWidget(
                        typing,
                        'tool_done',
                        `${stats.searched_profiles} پروفایل از پایگاه ذخیره‌شده بررسی شد${sourcePart}؛ ${stats.matched_profiles} مورد نشانهٔ اولیه دارند. در حال بررسی شواهد...`,
                        { tool: data.tool, tool_label: data.tool_label, toolOutput: data.result, searchStats: stats }
                    );
                } else if (data.tool === 'candidates' && data.result?.matched_count !== undefined) {
                    addStepToProgressWidget(typing, 'tool_done', `${data.result.matched_count} مورد دارای نشانهٔ اولیه است؛ در حال بررسی شواهد...`, { tool: data.tool, tool_label: data.tool_label, toolOutput: data.result });
                } else if (data.tool === 'screen_candidate' && data.result) {
                    // Render screening result as a widget
                    const screeningWidget = renderScreeningWidget(data.result);
                    if (screeningWidget) {
                        addMessage('assistant', screeningWidget, 'screening');
                    }
                    addStepToProgressWidget(typing, 'tool_done', 'ارزیابی کاندید تکمیل شد', { tool: data.tool, tool_label: data.tool_label, toolOutput: data.result });
                } else if (data.tool === 'render_dynamic_ui' && CHAT_GENERATIVE_UI_ENABLED && data.result) {
                    // Render generative UI widget (table/card/form/chart) from the tool payload.
                    const widgetHtml = renderDynamicUiWidget(data.result);
                    if (widgetHtml) {
                        addMessage('assistant', widgetHtml, 'screening');
                    }
                    addStepToProgressWidget(typing, 'tool_done', 'نمای کاربردی ایجاد شد', { tool: data.tool, tool_label: data.tool_label, toolOutput: data.result });
                }
            } else if (event === 'assistant_message') {
                // Guard: assistant_message must never carry reasoning-like fields.
                const reasoningKeys = ['reasoning', 'reasoning_content', 'reasoning_details', 'thought', 'thoughts', 'internal_thought', 'analysis', 'chain_of_thought', 'cot'];
                for (const rk of reasoningKeys) {
                    if (data.hasOwnProperty(rk)) {
                        throw new Error('پاسخ حاوی اطلاعات داخلی غیرمجاز است.');
                    }
                }
                answer = data.content || '';
                // Render internal links from final_answer.links as in-app navigation
                // (gated behind the generative UI flag; text-only mode keeps them as plain text).
                if (data.links && data.links.length) {
                    answer += '\n\n' + renderLinksBlock(data.links);
                }
                answerFormat = data.content_format || 'markdown';
                rawResponseData = data; // Store full response data for detail view
                rawResponseData.trace = data.trace || null; // Store trace if present
            } else if (event === 'error') {
                throw new Error(data.message || 'در پردازش درخواست خطایی رخ داد.');
            } else if (event === 'thinking') {
                // Model thinking (CoT) surfaced only when CHAT_DEBUG_VERBOSE is on.
                // Stored separately so the client can render it in a debug panel,
                // never mixed into the assistant answer content.
                thinkingContent = data.content || '';
            }
        };

        try {
            while (true) {
                const { value, done } = await reader.read();
                buffer += decoder.decode(value || new Uint8Array(), { stream: !done });

                let boundary;
                while ((boundary = buffer.search(/\r?\n\r?\n/)) !== -1) {
                    const frame = buffer.slice(0, boundary);
                    const separator = buffer.slice(boundary).match(/^\r?\n\r?\n/)[0];
                    buffer = buffer.slice(boundary + separator.length);
                    handleFrame(frame);
                }

                if (done) {
                    break;
                }
            }

            if (buffer.trim()) {
                handleFrame(buffer);
            }
        } finally {
            reader.releaseLock();
        }

        return { content: answer, format: answerFormat, rawResponse: rawResponseData, thinking: thinkingContent };
    }

    /**
     * Add response detail section to progress widget.
     * @param {Object} progressWidget - The progress widget object returned by addProgressWidget.
     * @param {Object} responseData - The final assistant_message event data.
     */
    function addResponseDetail(progressWidget, responseData, thinkingContent = '') {
        if (!progressWidget || !progressWidget.wrapper) return;

        const stepsContainer = progressWidget.wrapper.querySelector('.progress-steps');
        if (!stepsContainer) return;

        // Remove existing response detail if any
        const existing = stepsContainer.querySelector('.response-detail');
        if (existing) existing.remove();

        const detailId = 'response-detail-' + Date.now();
        const rawResponse = responseData.raw_response || responseData.rawResponse || responseData;

        const detailHtml = `
            <details class="progress-detail response-detail" id="${detailId}">
                <summary class="detail-summary">
                    <span class="detail-icon">📥</span>
                    <span class="detail-title">پاسخ مدل (Model Response)</span>
                    <span class="detail-badge">${responseData.content_format || 'markdown'}</span>
                </summary>
                <div class="detail-content">
                    <div class="detail-row"><strong>Content Length:</strong> ${(responseData.content || '').length} کاراکتر</div>
                    <div class="detail-row"><strong>Format:</strong> <code>${responseData.content_format || 'markdown'}</code></div>
                    <div class="detail-row"><strong>پاسخ کامل:</strong></div>
                    <pre class="detail-text">${escapeHtml(responseData.content || '(خالی)')}</pre>
                    <div class="detail-row"><strong>پاسخ خام (Raw):</strong></div>
                    <pre class="detail-json">${escapeHtml(typeof rawResponse === 'string' ? rawResponse : JSON.stringify(rawResponse, null, 2))}</pre>
                </div>
            </details>
        `;

        // Thinking detail section (only shown when CHAT_DEBUG_VERBOSE is on and
        // the server provided a thinking field).
        if (CHAT_DEBUG_VERBOSE && thinkingContent) {
            const thinkingId = 'thinking-detail-' + Date.now();
            const thinkingHtml = `
                <details class="progress-detail thinking-detail" id="${thinkingId}">
                    <summary class="detail-summary">
                        <span class="detail-icon">🧠</span>
                        <span class="detail-title">مدل استدلال (Thinking)</span>
                        <span class="detail-badge">verbose</span>
                    </summary>
                    <div class="detail-content">
                        <div class="detail-row"><strong>محتوای استدلال:</strong></div>
                        <pre class="detail-text">${escapeHtml(thinkingContent)}</pre>
                    </div>
                </details>
            `;

            const firstStep = stepsContainer.querySelector('.progress-step');
            if (firstStep) {
                firstStep.insertAdjacentHTML('beforebegin', thinkingHtml);
            } else {
                stepsContainer.insertAdjacentHTML('afterbegin', thinkingHtml);
            }

            const newDetail = stepsContainer.querySelector(`#${thinkingId}`);
            if (newDetail) {
                const summary = newDetail.querySelector('.detail-summary');
                summary.addEventListener('click', () => {
                    newDetail.toggleAttribute('open');
                });
            }
        }

        // Insert before the first progress step (after request detail)
        const firstStep = stepsContainer.querySelector('.progress-step');
        if (firstStep) {
            firstStep.insertAdjacentHTML('beforebegin', detailHtml);
        } else {
            stepsContainer.insertAdjacentHTML('afterbegin', detailHtml);
        }

        // Add click handler
        const newDetail = stepsContainer.querySelector(`#${detailId}`);
        if (newDetail) {
            const summary = newDetail.querySelector('.detail-summary');
            summary.addEventListener('click', () => {
                newDetail.toggleAttribute('open');
            });
        }
    }

    /**
     * Add trace detail section to progress widget.
     * @param {Object} progressWidget - The progress widget object.
     * @param {Object} rawResponse - The raw assistant_message event data (may contain .trace).
     */
    function addTraceDetail(progressWidget, rawResponse) {
        if (!progressWidget || !progressWidget.wrapper) return;
        if (!rawResponse || !rawResponse.trace) return;

        const stepsContainer = progressWidget.wrapper.querySelector('.progress-steps');
        if (!stepsContainer) return;

        // Remove existing trace detail if any
        const existing = stepsContainer.querySelector('.trace-detail');
        if (existing) existing.remove();

        const trace = rawResponse.trace;
        const detailId = 'trace-detail-' + Date.now();

        const toolsHtml = (trace.tools || []).map(t => `
            <div class="detail-row"><strong>ابزار:</strong> ${escapeHtml(t.name || '')}</div>
            <div class="detail-row"><strong>تاخیر:</strong> ${t.latency_ms || 0} ms</div>
            <div class="detail-row"><strong>آرگومان‌ها:</strong> <pre class="detail-json">${escapeHtml(typeof t.arguments === 'string' ? t.arguments : JSON.stringify(t.arguments, null, 2))}</pre></div>
            <div class="detail-row"><strong>چانک‌ها:</strong> ${t.result_chunks || 0}</div>
            ${t.error ? `<div class="detail-row" style="color: var(--danger);"><strong>خطا:</strong> ${escapeHtml(t.error)}</div>` : ''}
        `).join('');

        const detailHtml = `
            <details class="progress-detail trace-detail" id="${detailId}">
                <summary class="detail-summary">
                    <span class="detail-icon">🔍</span>
                    <span class="detail-title">دیباگ تمیز (Trace Detail)</span>
                    <span class="detail-badge">${trace.enabled ? 'فعال' : 'غیرفعال'}</span>
                </summary>
                <div class="detail-content">
                    <div class="detail-row"><strong>پوینت پایانی:</strong> ${escapeHtml(trace.request.endpoint || '')}</div>
                    <div class="detail-row"><strong>مدل:</strong> ${escapeHtml(trace.request.model || '')}</div>
                    <div class="detail-row"><strong>کلیه colección:</strong> ${escapeHtml(trace.request.context_collection || '—')}</div>
                    <div class="detail-row"><strong>تعداد پیام‌ها:</strong> ${trace.request.message_count || 0}</div>
                    <div class="detail-row"><strong>پیام کاربر:</strong> <pre class="detail-text">${escapeHtml(trace.request.user_message || '')}</pre></div>

                    <div class="detail-row"><strong>کلیه بازیابی:</strong> ${escapeHtml(trace.retrieval.collection || '—')}</div>
                    <div class="detail-row"><strong>چانک‌های یافت شده:</strong> ${trace.retrieval.chunks_found || 0}</div>
                    <div class="detail-row"><strong>چانک‌های استفاده شده:</strong> ${trace.retrieval.chunks_used || 0}</div>

                    ${toolsHtml ? `<div class="detail-row"><strong>اجراهای ابزار:</strong></div>${toolsHtml}` : ''}

                    ${trace.response ? `
                    <div class="detail-row"><strong>طول پاسخ:</strong> ${trace.response.content_length || 0} کاراکتر</div>
                    <div class="detail-row"><strong>منابع:</strong> <pre class="detail-json">${escapeHtml(JSON.stringify(trace.response.sources || {}, null, 2))}</pre></div>
                    ` : ''}
                </div>
            </details>
        `;

        // Insert before the first progress step
        const firstStep = stepsContainer.querySelector('.progress-step');
        if (firstStep) {
            firstStep.insertAdjacentHTML('beforebegin', detailHtml);
        } else {
            stepsContainer.insertAdjacentHTML('afterbegin', detailHtml);
        }

        const newDetail = stepsContainer.querySelector(`#${detailId}`);
        if (newDetail) {
            const summary = newDetail.querySelector('.detail-summary');
            summary.addEventListener('click', () => {
                newDetail.toggleAttribute('open');
            });
        }
    }

    function appendReloadBtn(errorWrapper, userText, requestPayload, chatId) {
        const existing = errorWrapper.querySelector('.reload-btn');
        if (existing) existing.remove();

        const btn = document.createElement('button');
        btn.className = 'reload-btn';
        btn.type = 'button';
        btn.setAttribute('aria-label', 'تکرار درخواست');
        btn.title = 'تکرار درخواست';
        btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 4v6h6"/><path d="M23 20v-6h-6"/><path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"/></svg>';

        const bubble = errorWrapper.querySelector('.bubble');
        if (bubble) bubble.style.position = 'relative';
        errorWrapper.appendChild(btn);

        let armed = true;
        btn.addEventListener('click', async () => {
            if (!armed || sending) return;
            armed = false;
            btn.disabled = true;
            try {
                await retryLastRequest(userText, requestPayload, chatId);
            } finally {
                armed = true;
                btn.disabled = false;
            }
        });
    }

    async function retryLastRequest(userText, requestPayload, chatId) {
        if (sending || !requestPayload) return;
        sending = true;
        sendEl.disabled = true;
        inputEl.disabled = true;

        const progress = addProgressWidget('در حال تکرار درخواست...', {
            endpoint: ENDPOINT,
            model: MODEL,
            requestPayload,
        });

        try {
            const response = await fetch(ENDPOINT, {
                method: 'POST',
                headers: getAuthHeaders(),
                body: JSON.stringify(requestPayload),
            });

            if (!response.ok) {
                const payload = await response.json().catch(() => null);
                const detail = payload?.messages
                    ? Object.values(payload.messages).flat().join(' ')
                    : (payload?.message || payload?.error || ('خطای ' + response.status));
                throw new Error(detail);
            }

            const answer = await readChatStream(response, progress.content);
            if (!answer.content) {
                throw new Error('پاسخی از سرور دریافت نشد.');
            }

            addResponseDetail(progress, answer, answer.thinking);
            addTraceDetail(progress, answer.rawResponse);
            finalizeProgressWidget(progress.content);

            const entry = { role: 'assistant', content: answer.content, format: answer.format || 'markdown' };
            if (currentChatId === chatId) {
                const assistantWrapper = addMessage('assistant', answer.content, answer.format);
                // Render summary/sections as widget collapsibles below the main answer.
                if (answer.rawResponse?.summary || answer.rawResponse?.sections) {
                    const summaryHtml = [];
                    if (answer.rawResponse.summary) {
                        summaryHtml.push(
                            `<div style="margin-top:12px;padding:12px 14px;background:var(--sima-brand-soft);border-radius:8px;border:1px solid color-mix(in srgb, var(--sima-brand), transparent 60%);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">` +
                            `<div style="font-size:13px;font-weight:600;color:var(--sima-brand);margin-bottom:6px;">خلاصه پاسخ</div>` +
                            `<div style="font-size:13px;color:var(--sima-text);line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;">${escapeHtml(String(answer.rawResponse.summary))}</div>` +
                            `</div>`
                        );
                    }
                    if (answer.rawResponse.sections && Array.isArray(answer.rawResponse.sections)) {
                        answer.rawResponse.sections.forEach(sec => {
                            summaryHtml.push(
                                `<div style="margin-top:8px;padding:10px 12px;background:var(--sima-surface);border-radius:8px;border:1px solid var(--sima-border);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">` +
                                `<div style="font-size:13px;font-weight:600;color:var(--sima-brand);margin-bottom:4px;">${escapeHtml(String(sec.title || ''))}</div>` +
                                `<div style="font-size:13px;color:var(--sima-text);line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;">${escapeHtml(String(sec.body || ''))}</div>` +
                                `</div>`
                            );
                        });
                    }
                    if (summaryHtml.length) {
                        assistantWrapper.insertAdjacentHTML('beforeend', summaryHtml.join(''));
                    }
                }
                history.push(entry);
                persistCurrentChat();
                appendReloadBtn(assistantWrapper, userText, requestPayload, chatId);
            } else {
                appendToChatHistory(chatId, entry);
            }
        } catch (error) {
            finalizeProgressWidget(progress.content, 'خطا: ' + error.message);
            if (currentChatId === chatId) {
                const errorWrapper = addMessage('error', 'خطا در ارتباط با دستیار: ' + error.message);
                appendReloadBtn(errorWrapper, userText, requestPayload, chatId);
            }
        } finally {
            sending = false;
            sendEl.disabled = false;
            inputEl.disabled = false;
        }
    }

    async function sendMessage(text) {
        if (sending || !text.trim()) {
            return;
        }

        if (/^(?:get\s+data|start\s+collection|دریافت\s+(?:دیتا|داده(?:ها)?|رزومه(?:ها)?)(?:\s+و\s+رزومه(?:های)?\s+جدید)?(?:\s+از\s+jobvision)?|داده(?:ها)?\s+را\s+دریافت\s+کن)$/iu.test(text.trim())) {
            await collectJobVisionData(text.trim());
            return;
        }

        sending = true;
        sendEl.disabled = true;
        inputEl.disabled = true;

        await ensureChatId();
        const chatIdAtSend = currentChatId;

        currentMessageUuid = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID()
            : (function () {
                const buf = new Uint8Array(16);
                (window.crypto || window.msCrypto).getRandomValues(buf);
                buf[6] = (buf[6] & 0x0f) | 0x40;
                buf[8] = (buf[8] & 0x3f) | 0x80;
                const hex = Array.from(buf).map(b => b.toString(16).padStart(2, '0'));
                return hex.slice(0,4).join('') + '-' + hex.slice(4,6).join('') + '-' + hex.slice(6,8).join('') + '-' + hex.slice(8,10).join('') + '-' + hex.slice(10,16).join('');
            })();
        history.push({ role: 'user', content: text, uuid: currentMessageUuid });
        addMessage('user', text);
        persistCurrentChat();
        const isCandidateSearch = /کارجو|کاندید|candidate|رزومه|غربال|screen|hpht|مهندس مکانیک/iu.test(text);
        const requestPayload = {
            model: MODEL,
            messages: messagesFromHistory(),
            temperature: 0.3,
            max_tokens: 1000,
            stream: true,
            tool_choice: isCandidateSearch ? 'required' : 'auto',
            context_collection: TOPIC_COLLECTIONS[topicSelect?.value] || undefined,
            topic_slug: topicSelect?.value || undefined,
            conversation_uuid: chatIdAtSend,
            guest_uuid: guestUuid
        };
        requestPayload.message_uuid = currentMessageUuid;
        if (currentConversationDbId) {
            requestPayload.conversation_id = currentConversationDbId;
        }
        const progress = addProgressWidget(isCandidateSearch
            ? 'شرح شغل را به معیارهای ارزیابی تبدیل می‌کنم، پروفایل‌های کارجویان را جست‌وجو می‌کنم و شواهد هر معیار را بررسی می‌کنم...'
            : 'در حال بررسی اطلاعات مرتبط و آماده‌سازی پاسخ...',
            { endpoint: ENDPOINT, model: MODEL, requestPayload }
        );

        lastRequestPayload = requestPayload;
        lastUserMessageText = text;
        lastChatId = chatIdAtSend;

        try {
            const response = await fetch(ENDPOINT, {
                method: 'POST',
                headers: getAuthHeaders(),
                body: JSON.stringify(requestPayload)
            });

            if (!response.ok) {
                const payload = await response.json().catch(() => null);
                if (response.status === 401) {
                    localStorage.removeItem(TOKEN_KEY);
                    authToken = null;
                    lastRequestPayload = null;
                    checkAuth();
                    throw new Error(SESSION_EXPIRED_MESSAGE);
                }
                const detail = payload?.messages
                    ? Object.values(payload.messages).flat().join(' ')
                    : (payload?.message || payload?.error || ('خطای ' + response.status));

                throw new Error(detail);
            }

            const answer = await readChatStream(response, progress.content);

            if (!answer.content) {
                throw new Error('پاسخی از سرور دریافت نشد.');
            }

            // Add response detail to progress widget
            addResponseDetail(progress, answer, answer.thinking);
            addTraceDetail(progress, answer.rawResponse);

            finalizeProgressWidget(progress.content);

            const entry = { role: 'assistant', content: answer.content, format: answer.format || 'markdown' };
            if (currentChatId === chatIdAtSend) {
                const assistantWrapper = addMessage('assistant', answer.content, answer.format);
                // Render summary/sections as widget collapsibles below the main answer.
                if (answer.rawResponse?.summary || answer.rawResponse?.sections) {
                    const summaryHtml = [];
                    if (answer.rawResponse.summary) {
                        summaryHtml.push(
                            `<div style="margin-top:12px;padding:12px 14px;background:var(--sima-brand-soft);border-radius:8px;border:1px solid color-mix(in srgb, var(--sima-brand), transparent 60%);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">` +
                            `<div style="font-size:13px;font-weight:600;color:var(--sima-brand);margin-bottom:6px;">خلاصه پاسخ</div>` +
                            `<div style="font-size:13px;color:var(--sima-text);line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;">${escapeHtml(String(answer.rawResponse.summary))}</div>` +
                            `</div>`
                        );
                    }
                    if (answer.rawResponse.sections && Array.isArray(answer.rawResponse.sections)) {
                        answer.rawResponse.sections.forEach(sec => {
                            summaryHtml.push(
                                `<div style="margin-top:8px;padding:10px 12px;background:var(--sima-surface);border-radius:8px;border:1px solid var(--sima-border);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">` +
                                `<div style="font-size:13px;font-weight:600;color:var(--sima-brand);margin-bottom:4px;">${escapeHtml(String(sec.title || ''))}</div>` +
                                `<div style="font-size:13px;color:var(--sima-text);line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;">${escapeHtml(String(sec.body || ''))}</div>` +
                                `</div>`
                            );
                        });
                    }
                    if (summaryHtml.length) {
                        assistantWrapper.insertAdjacentHTML('beforeend', summaryHtml.join(''));
                    }
                }
                history.push(entry);
                persistCurrentChat();
                appendReloadBtn(assistantWrapper, text, requestPayload, chatIdAtSend);
            } else {
                // The user navigated to another chat while this request was in
                // flight; store the answer under the chat it belongs to.
                appendToChatHistory(chatIdAtSend, entry);
            }
        } catch (error) {
            finalizeProgressWidget(progress.content, 'خطا: ' + error.message);
            if (currentChatId === chatIdAtSend && lastRequestPayload) {
                const errorWrapper = addMessage('error', 'خطا در ارتباط با دستیار: ' + error.message);
                appendReloadBtn(errorWrapper, text, lastRequestPayload, lastChatId);
            }
        } finally {
            sending = false;
            sendEl.disabled = false;
            inputEl.disabled = false;
            inputEl.focus();
        }
    }

    async function collectJobVisionData(text) {
        if (sending) {
            return;
        }

        sending = true;
        sendEl.disabled = true;
        inputEl.disabled = true;
        addMessage('user', text);

        const progress = addProgressWidget('در حال دریافت آگهی‌ها و رزومه‌های JobVision؛ لطفاً تا پایان عملیات منتظر بمانید...');

        const formatAnswer = (result) => [
            result.message,
            result.job_posts ? `آگهی‌ها: ${result.job_posts.count} مورد در ${result.job_posts.page_count} صفحه` : '',
            result.applications ? `رزومه‌ها: ${result.applications.stored} مورد ذخیره شد؛ ${result.applications.failed} مورد ناموفق بود.` : '',
            (result.complete === false) ? 'وضعیت: دریافت کامل نیست؛ نتیجه را بررسی کنید.' : ''
        ].filter(Boolean).join('\n');

        const updateProgress = (d) => {
            if (!d) return;
            let msg = 'در حال دریافت آگهی‌ها و رزومه‌های JobVision';
            if (d.current || d.total || d.remaining) {
                msg += `... ${d.current || 0} مورد`;
                if (d.total > 0) msg += ` / ${d.total}`;
                if (d.remaining > 0) msg += ` - ${d.remaining} باقی‌مانده`;
            } else if (d.running) {
                msg += '...';
            }
            addStepToProgressWidget(progress.content, 'tool_running', msg);
        };

        let finishedSnapshot = null;
        let pollId = null;

        const fetchStatus = async () => {
            try {
                const r = await fetch(COLLECT_STATUS_ENDPOINT, { headers: getAuthHeaders(), method: 'GET' });
                if (!r.ok) return null;
                const j = await r.json().catch(() => null);
                return j?.data || null;
            } catch {
                return null;
            }
        };

        const isTerminal = (d) => d && (d.last_result || d.last_error || (d.finished_at && !d.running));

        const waitForTerminal = (initial) => new Promise((resolve) => {
            let latest = initial || null;
            const check = (d) => {
                if (d) {
                    latest = d;
                    updateProgress(d);
                    if (isTerminal(d)) {
                        if (pollId) clearInterval(pollId);
                        resolve(d);
                        return true;
                    }
                }
                return false;
            };
            if (check(latest)) return;
            pollId = setInterval(async () => {
                const d = await fetchStatus();
                check(d);
            }, 1500);
        });

        // Start polling immediately for live progress updates.
        pollId = setInterval(async () => {
            const d = await fetchStatus();
            if (d) {
                updateProgress(d);
                if (isTerminal(d)) {
                    clearInterval(pollId);
                    waitForTerminal(d).then((final) => {
                        if (final?.last_result) {
                            finalizeProgressWidget(progress.content);
                            addMessage('assistant', formatAnswer(final.last_result));
                        } else if (final?.last_error) {
                            finalizeProgressWidget(progress.content, 'خطا در دریافت داده');
                            addMessage('error', 'خطا در دریافت داده: ' + final.last_error);
                        }
                    });
                }
            }
        }, 1500);

        try {
            const r = await fetch(COLLECTION_ENDPOINT, {
                method: 'POST',
                headers: getAuthHeaders(),
                body: JSON.stringify({ trigger: text })
            });
            const j = await r.json().catch(() => null);
            if (!r.ok) {
                throw new Error(j?.message || 'خطا در شروع جمع‌آوری داده');
            }
            // Polling will handle the rest
        } catch (error) {
            clearInterval(pollId);
            progress.remove();
            addMessage('error', 'خطا در ارتباط با سرور: ' + error.message);
        }
    }

    // Event listeners
    form?.addEventListener('submit', (e) => {
        e.preventDefault();
        const text = inputEl.value.trim();
        if (text) {
            inputEl.value = '';
            sendMessage(text);
        }
    });

    document.getElementById('clear')?.addEventListener('click', async () => {
        const btn = document.getElementById('clear');
        if (btn.dataset.mode === 'login') {
            openAuthModal();
        } else {
            if (confirm('آیا از پاک کردن تاریخچه مطمئن هستید؟')) {
                history = [];
                currentChatId = null;
                currentConversationDbId = null;
                chatCreatePromise = null;
                // Create a DB-backed conversation so the fresh chat is
                // addressable and persisted; falls back to client UUID on error.
                await ensureChatId();
                showEmptyState();
            }
        }
    });

    // Browser back/forward: swap the visible conversation without a reload.
    window.addEventListener('popstate', () => {
        restoreChat(chatIdFromPath(window.location.pathname));
        inputEl.focus();
    });

    // Internal-link navigation dispatched by processLinks (pushState): swap view.
    window.addEventListener('chat:navigate', () => {
        restoreChat(chatIdFromPath(window.location.pathname));
        inputEl.focus();
    });

    function wireExamples() {
        document.querySelectorAll('.examples button').forEach(btn => {
            btn.addEventListener('click', () => {
                inputEl.value = btn.textContent;
                form.dispatchEvent(new Event('submit'));
            });
        });
        const examples = document.getElementById('examples');
        const fadeBtn = document.getElementById('examples-fade');
        if (examples && fadeBtn) {
            const setExpanded = (expanded) => {
                examples.classList.toggle('expanded', expanded);
                fadeBtn.setAttribute('aria-expanded', String(expanded));
                fadeBtn.textContent = expanded ? 'بستن' : 'نمایش بیشتر';
            };
            fadeBtn.addEventListener('click', () => {
                setExpanded(!examples.classList.contains('expanded'));
            });
        }
    }
    wireExamples();

    // JobVision token chip
    jobVisionTokenChip?.addEventListener('click', openJobVisionTokenModal);
    jobVisionTokenSaveBtn?.addEventListener('click', saveJobVisionToken);
    jobVisionTokenCancelBtn?.addEventListener('click', closeJobVisionTokenModal);

    // Chat actions toggle (⋯): collapse by default, expand on click.
    const chatActionsToggle = document.getElementById('chat-actions-toggle');
    const chatActionsPanel = document.getElementById('chat-actions-panel');
    chatActionsToggle?.addEventListener('click', () => {
        const expanded = chatActionsToggle.getAttribute('aria-expanded') === 'true';
        const next = !expanded;
        chatActionsToggle.setAttribute('aria-expanded', String(next));
        if (chatActionsPanel) chatActionsPanel.hidden = !next;
    });

    // Chat action buttons
    syncButton?.addEventListener('click', () => {
        showToast('در حال همگام‌سازی داده‌ها...');
        syncButton.disabled = true;
        fetch('/api/v1/chat/sync', { method: 'POST', headers: getAuthHeaders() })
            .catch(() => showToast('خطا در همگام‌سازی.'))
            .finally(() => { syncButton.disabled = false; });
    });
    document.querySelectorAll('[data-action="collect-jobvision"]').forEach(btn => {
        btn.addEventListener('click', () => collectJobVisionData('دریافت داده و رزومه‌های جدید از JobVision'));
    });

    // Restore UI state based on stored token on page load.
    checkAuth();

    // Assign a unique URL to every new chat session immediately.
    // If the user lands on /chat without a chat ID, generate one so the
    // conversation is addressable and supports browser back/forward navigation.
    (async function initChatId() {
        if (!chatIdFromPath(window.location.pathname) && !INITIAL_CHAT_ID) {
            await ensureChatId();
        }
    })();

    // Restore the conversation referenced by the URL (/chat/{id}), if any.
    const initialChatId = chatIdFromPath(window.location.pathname) || INITIAL_CHAT_ID;
    if (initialChatId) {
        restoreChat(initialChatId);
    }
</script>
@endpush