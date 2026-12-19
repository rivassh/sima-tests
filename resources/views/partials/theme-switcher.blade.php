<div class="sima-theme-switcher" role="region" aria-label="انتخاب تم">
    <button class="sima-theme-toggle" type="button" id="simaThemeToggle" aria-haspopup="true" aria-expanded="false" aria-label="تنظیمات تم">
        <span class="sima-theme-icon" aria-hidden="true">☀</span>
        <span class="sima-theme-label">تم</span>
    </button>
    <div class="sima-theme-panel" id="simaThemePanel" hidden>
        <div class="sima-theme-section">
            <span class="sima-theme-section-title">حالت نمایش</span>
            <div class="sima-theme-modes" role="radiogroup" aria-label="حالت نمایش">
                <button type="button" class="sima-theme-mode sima-theme-mode-active" data-theme="light" role="radio" aria-checked="true">روشن</button>
                <button type="button" class="sima-theme-mode" data-theme="dark" role="radio" aria-checked="false">تاریک</button>
                <button type="button" class="sima-theme-mode" data-theme="mid" role="radio" aria-checked="false">میانی</button>
                <button type="button" class="sima-theme-mode" data-theme="system" role="radio" aria-checked="false">سیستم</button>
            </div>
        </div>
        <div class="sima-theme-section">
            <span class="sima-theme-section-title">رنگನمای تزئینی</span>
            <div class="sima-theme-accents" role="radiogroup" aria-label="رنگنمای تزئینی">
                <button type="button" class="sima-theme-accent sima-theme-accent-active" data-accent="sage" role="radio" aria-checked="true" style="--accent-tint:#E8EDDF;--accent-dark:#596948;"></button>
                <button type="button" class="sima-theme-accent" data-accent="sand" role="radio" aria-checked="false" style="--accent-tint:#F2E9DF;--accent-dark:#8A6240;"></button>
                <button type="button" class="sima-theme-accent" data-accent="blue" role="radio" aria-checked="false" style="--accent-tint:#E5EAF5;--accent-dark:#526590;"></button>
                <button type="button" class="sima-theme-accent" data-accent="lavender" role="radio" aria-checked="false" style="--accent-tint:#EDE6F4;--accent-dark:#7B5A91;"></button>
                <button type="button" class="sima-theme-accent" data-accent="teal" role="radio" aria-checked="false" style="--accent-tint:#E4EFEC;--accent-dark:#426E64;"></button>
                <button type="button" class="sima-theme-accent" data-accent="rose" role="radio" aria-checked="false" style="--accent-tint:#F3E7E9;--accent-dark:#945766;"></button>
            </div>
        </div>
    </div>
</div>

<style>
    .sima-theme-switcher { display: inline-flex; align-items: center; gap: .5rem; font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif; font-size: .85rem; }
    .sima-theme-toggle { display: inline-flex; align-items: center; gap: .4rem; padding: .45rem .8rem; border: 1px solid var(--sima-border); border-radius: 10px; background: var(--sima-surface); color: var(--sima-text); cursor: pointer; font: inherit; }
    .sima-theme-toggle:hover { border-color: var(--sima-brand); background: var(--sima-brand-soft); color: var(--sima-brand); }
    .sima-theme-toggle:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
    .sima-theme-icon { font-size: 1rem; }
    .sima-theme-panel { position: absolute; right: 0; top: calc(100% + 6px); min-width: 260px; background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; box-shadow: 0 8px 24px color-mix(in srgb, var(--sima-text), transparent 88%); padding: .75rem; z-index: 200; font-size: .85rem; direction: rtl; }
    .sima-theme-section { margin-bottom: .75rem; padding-bottom: .6rem; border-bottom: 1px solid var(--sima-border); }
    .sima-theme-section:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
    .sima-theme-section-title { display: block; color: var(--sima-muted); font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; margin-bottom: .5rem; }
    .sima-theme-modes { display: flex; flex-wrap: wrap; gap: .4rem; }
    .sima-theme-mode { flex: 1 1 calc(50% - .2rem); padding: .45rem .6rem; border: 1px solid var(--sima-border); border-radius: 8px; background: var(--sima-surface); color: var(--sima-text); cursor: pointer; font: inherit; font-size: .8rem; text-align: start; }
    .sima-theme-mode:hover { border-color: var(--sima-brand); background: var(--sima-brand-soft); color: var(--sima-brand); }
    .sima-theme-mode.sima-theme-mode-active { border-color: var(--sima-brand); background: var(--sima-brand-soft); color: var(--sima-brand); }
    .sima-theme-mode:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
    .sima-theme-accents { display: flex; flex-wrap: wrap; gap: .4rem; }
    .sima-theme-accent { width: 28px; height: 28px; border-radius: 50%; border: 2px solid var(--sima-border); cursor: pointer; box-shadow: 0 1px 3px color-mix(in srgb, var(--sima-text), transparent 80%); }
    .sima-theme-accent:hover { transform: scale(1.15); border-color: var(--sima-brand); }
    .sima-theme-accent.sima-theme-accent-active { border-color: var(--sima-brand); box-shadow: 0 0 0 3px color-mix(in srgb, var(--sima-brand), transparent 70%); }
    .sima-theme-accent:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
</style>

<script>
    (function () {
        var root = document.documentElement;
        var toggle = document.getElementById('simaThemeToggle');
        var panel = document.getElementById('simaThemePanel');
        if (!toggle || !panel) return;

        function setAttr(name, value) { root.setAttribute(name, value); try { localStorage.setItem(name, value); } catch (e) {} }

        function syncUI() {
            var theme = root.getAttribute('data-sima-theme') || 'light';
            var accent = root.getAttribute('data-sima-accent') || 'sage';
            panel.querySelectorAll('[data-theme]').forEach(function (b) {
                b.setAttribute('aria-checked', b.dataset.theme === theme);
                b.classList.toggle('sima-theme-mode-active', b.dataset.theme === theme);
            });
            panel.querySelectorAll('[data-accent]').forEach(function (b) {
                b.setAttribute('aria-checked', b.dataset.accent === accent);
                b.classList.toggle('sima-theme-accent-active', b.dataset.accent === accent);
            });
        }

        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = panel.hasAttribute('hidden');
            panel.toggleAttribute('hidden', !open);
            toggle.setAttribute('aria-expanded', open);
        });

        panel.querySelectorAll('[data-theme]').forEach(function (b) {
            b.addEventListener('click', function () {
                setAttr('data-sima-theme', b.dataset.theme);
                syncUI();
                panel.toggleAttribute('hidden', true);
                toggle.setAttribute('aria-expanded', 'false');
            });
        });
        panel.querySelectorAll('[data-accent]').forEach(function (b) {
            b.addEventListener('click', function () {
                setAttr('data-sima-accent', b.dataset.accent);
                syncUI();
                panel.toggleAttribute('hidden', true);
                toggle.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('click', function (e) {
            if (!panel.contains(e.target) && e.target !== toggle) {
                panel.setAttribute('hidden', 'true');
                toggle.setAttribute('aria-expanded', 'false');
            }
        });

        syncUI();
    })();
</script>
