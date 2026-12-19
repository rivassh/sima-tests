{{--
    Shared admin header + navigation (layered, i18n, permission-aware).

    Included by every admin page so the "داشبورد" target, labels, and
    role/permission gating live in one place. Menu items carry an optional
    spatie permission; items without a permission are always shown.
--}}
@php
    $navItems = [
        ['label' => __('menu.dashboard', [], 'fa'), 'url' => route('hr.dashboard'), 'perm' => null, 'active' => 'hr.dashboard'],
        ['label' => __('menu.chat', [], 'fa'), 'url' => route('chat.show'), 'perm' => null, 'active' => 'chat.show'],
        ['label' => __('menu.fargostar_cases', [], 'fa'), 'url' => route('hr.fargostar.cases', 'drafts'), 'perm' => 'hr.view', 'active' => 'hr.fargostar.cases'],
        ['label' => __('menu.admin_guardrails', [], 'fa'), 'url' => route('admin.guardrails.index'), 'perm' => 'admin.access', 'active' => 'admin.guardrails.index'],
        ['label' => __('menu.admin_topics', [], 'fa'), 'url' => route('admin.chat.topics.index'), 'perm' => 'admin.access', 'active' => 'admin.chat.topics.index'],
    ];
@endphp
<style>
    .nav a.active { background: var(--brand-soft); color: var(--brand); }
</style>
<div class="header">
    <div class="logo">
        <img src="/images/brand/logo-icon.png" alt="">
        <span>{{ $title ?? '' }}</span>
    </div>
    <nav class="nav">
        @foreach ($navItems as $item)
            @if (! $item['perm'] || (auth()->check() && auth()->user()->can($item['perm'])))
                <a href="{{ $item['url'] }}"@if (request()->routeIs($item['active'])) class="active"@endif>{{ $item['label'] }}</a>
            @endif
        @endforeach
    </nav>
</div>