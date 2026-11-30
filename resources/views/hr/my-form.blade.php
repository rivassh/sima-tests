@extends('layouts.app')

@section('title', 'ســـیــمـا — تکمیل فرم')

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
        --success: var(--sima-success, #2E7D5C);
        --warning: var(--sima-warning, #C08A3C);
        --danger: var(--sima-error, #B91C1C);
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        background: var(--bg);
        color: var(--sima-text);
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
        font-size: 15px;
        line-height: 1.7;
    }

    .header {
        background: var(--sima-surface);
        border-bottom: 1px solid var(--sima-border);
        padding: 16px 24px;
        position: sticky;
        top: 0;
        z-index: 10;
    }

    .header-inner { max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
    .header-nav { display: flex; gap: 8px; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--sima-muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--sima-brand-soft); color: var(--sima-brand); }

    .container { max-width: 800px; margin: 0 auto; padding: 24px; }

    .back-link { display: inline-block; margin-bottom: 16px; color: var(--sima-muted); text-decoration: none; font-size: 14px; }
    .back-link:hover { color: var(--sima-brand); }

    .form-card { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; padding: 24px; }
    .form-title { font-size: 20px; font-weight: 600; margin-bottom: 8px; }
    .form-desc { color: var(--sima-muted); margin-bottom: 20px; line-height: 1.6; }

    .form-group { margin-bottom: 16px; }
    .form-label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; color: var(--sima-text); }
    .form-label.required::after { content: ' *'; color: var(--sima-danger); }

    .form-control { width: 100%; padding: 10px 14px; border: 1px solid var(--sima-border); border-radius: 8px; font-size: 14px; background: var(--sima-surface); }
    .form-control:focus { outline: none; border-color: var(--sima-brand); box-shadow: 0 0 0 3px var(--sima-brand-soft); }
    .form-control.textarea { min-height: 120px; resize: vertical; }

    .checklist-item { display: flex; align-items: flex-start; gap: 10px; padding: 12px; border: 1px solid var(--sima-border); border-radius: 8px; margin-bottom: 10px; background: var(--sima-surface); }
    .checklist-item input[type="checkbox"] { margin-top: 3px; width: 18px; height: 18px; flex-shrink: 0; }
    .checklist-item label { cursor: pointer; font-size: 14px; }
    .checklist-item label.required { color: var(--sima-text); font-weight: 600; }
    .checklist-item .required-mark { color: var(--sima-danger); margin-left: 4px; }

    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 20px; border-radius: 8px; border: 1px solid var(--sima-border); background: var(--sima-surface); color: var(--sima-text); font-size: 14px; cursor: pointer; text-decoration: none; font-weight: 500; }
    .btn:hover { border-color: var(--sima-brand); color: var(--sima-brand); }
    .btn-primary { background: var(--sima-brand); color: #ffffff; border-color: var(--sima-brand); }
    .btn-primary:hover { background: color-mix(in srgb, var(--sima-brand), transparent 20%); }
    .btn:disabled { opacity: 0.6; cursor: not-allowed; }

    .empty, .error { padding: 24px; text-align: center; color: var(--sima-muted); }
    .error { color: var(--sima-error); }

    .badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .badge-draft { background: color-mix(in srgb, var(--sima-muted), transparent 88%); color: var(--sima-muted); }
    .badge-submitted { background: color-mix(in srgb, var(--sima-brand), transparent 88%); color: var(--sima-brand); }
    .badge-reviewed { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .badge-approved { background: color-mix(in srgb, var(--sima-success), transparent 74%); color: var(--sima-success); }
    .badge-rejected { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }

    .file-upload { border: 2px dashed var(--sima-border); border-radius: 8px; padding: 20px; text-align: center; margin-top: 8px; cursor: pointer; }
    .file-upload:hover { border-color: var(--sima-brand); background: var(--sima-brand-soft); }
    .file-upload input { display: none; }

    @media (max-width: 768px) { .container { padding: 16px; } }

    @media (prefers-reduced-motion: reduce) {
        * { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; }
    }

    a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%);
        outline-offset: 2px;
    }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><span>ســـیــمـا — تکمیل فرم</span></h1>
        <nav class="header-nav" aria-label="Navigation">
            <a href="/hr/dashboard">داشبورد</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <a class="back-link" href="/hr/dashboard">→ بازگشت به داشبورد</a>

    <div class="form-card">
        <div id="form-loading" style="text-align:center; color:var(--sima-muted);">در حال بارگذاری فرم…</div>

        <div id="form-error" style="display:none; color:var(--sima-error); padding:12px; background:color-mix(in srgb, var(--sima-error), transparent 88%); border-radius:8px; margin-bottom:16px;"></div>

        <div id="phoneVerify" style="display:none; padding:24px; text-align:center;">
            <div class="form-title">تایید شماره تلفن</div>
            <div class="form-desc">برای دسترسی به این فرم، شماره تلفن خود را وارد کنید.</div>
            <div id="phoneError" style="display:none; color:var(--sima-danger); padding:12px; background:color-mix(in srgb, var(--sima-error), transparent 88%); border-radius:8px; margin-bottom:16px;"></div>
            <div class="form-group" style="display:inline-block; text-align:left; max-width:320px; width:100%;">
                <label class="form-label required">شماره تلفن</label>
                <input type="tel" id="phoneInput" class="form-control" placeholder="۰۹۱۲۳۴۵۶۷۸۹" maxlength="16">
                <div style="font-size:12px; color:var(--sima-muted); margin-top:4px;">مثلاً ۰۹۱۲۳۴۵۶۷۸۹</div>
            </div>
            <button id="verifyPhoneBtn" class="btn btn-primary" style="margin-top:12px;">تایید و ورود به فرم</button>
        </div>

        <div id="form-content" style="display:none;">
            <div class="form-title" id="formTitle"></div>
            <div class="form-desc" id="formDesc"></div>

            <div class="badge" id="formStatus" class="badge-draft"></div>

            <form id="formSubmission" novalidate>
                <div id="checklistContainer"></div>

                <div style="margin-top: 24px; display: flex; gap: 12px; justify-content: flex-end;">
                    <button type="button" id="saveDraftBtn" class="btn">ذخیره پیش‌نویس</button>
                    <button type="submit" id="submitBtn" class="btn btn-primary">ارسال نهایی</button>
                </div>
            </form>

            <div id="submitResult" style="margin-top: 16px; padding: 12px; border-radius: 8px; display:none;"></div>
        </div>
    </div>
</main>

@push('scripts')
<script>
(() => {
    const assignmentId = '{{ $assignmentId }}';
    const apiBase = `/api/v1/my-forms/${encodeURIComponent(assignmentId)}`;
    const formContent = document.getElementById('form-content');
    const formLoading = document.getElementById('form-loading');
    const formError = document.getElementById('form-error');
    const formTitle = document.getElementById('formTitle');
    const formDesc = document.getElementById('formDesc');
    const formStatus = document.getElementById('formStatus');
    const checklistContainer = document.getElementById('checklistContainer');
    const formSubmission = document.getElementById('formSubmission');
    const saveDraftBtn = document.getElementById('saveDraftBtn');
    const submitBtn = document.getElementById('submitBtn');
    const submitResult = document.getElementById('submitResult');

    const phoneVerify = document.getElementById('phoneVerify');
    const phoneInput = document.getElementById('phoneInput');
    const phoneError = document.getElementById('phoneError');
    const verifyPhoneBtn = document.getElementById('verifyPhoneBtn');

    const required = [
        formContent, formLoading, formError, formTitle, formDesc, formStatus,
        checklistContainer, formSubmission, saveDraftBtn, submitBtn, submitResult,
        phoneVerify, phoneInput, phoneError, verifyPhoneBtn,
    ];
    if (required.some((el) => !el)) {
        console.error('my-form: missing DOM elements:', required.map((el, i) => el ? null : [
            'formContent','formLoading','formError','formTitle','formDesc','formStatus',
            'checklistContainer','formSubmission','saveDraftBtn','submitBtn','submitResult',
            'phoneVerify','phoneInput','phoneError','verifyPhoneBtn',
        ][i]));
        return;
    }

    let formSessionToken = null;

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const statusLabel = (status) => ({
        draft: 'پیش‌نویس',
        submitted: 'ارسال شده',
        reviewed: 'بررسی شده',
        approved: 'تأیید شده',
        rejected: 'رد شده',
    }[status] || status || '—');

    function requestHeaders(extra = {}) {
        const headers = { Accept: 'application/json' };
        if (formSessionToken) {
            headers['X-Form-Session'] = formSessionToken;
        }
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf) {
            headers['X-CSRF-TOKEN'] = csrf;
        }
        return { ...headers, ...extra };
    }

    async function fetchApi(path, options = {}) {
        return fetch(path, {
            credentials: 'same-origin',
            headers: requestHeaders(options.headers),
            ...options,
        });
    }

    function showPhoneUI() {
        formLoading.style.display = 'none';
        formContent.style.display = 'none';
        formError.style.display = 'none';
        phoneError.style.display = 'none';
        phoneVerify.style.display = 'block';

        const hash = window.location.hash;
        const match = hash.match(/[#&]phone=([^&]+)/);
        if (match) {
            phoneInput.value = decodeURIComponent(match[1]);
        }

        phoneInput.focus();
    }

    function showPhoneError(message) {
        phoneError.textContent = message;
        phoneError.style.display = 'block';
    }

    async function verifyPhone() {
        const phone = (phoneInput.value || '').trim();
        if (!phone) {
            showPhoneError('لطفاً شماره تلفن را وارد کنید.');
            return;
        }

        verifyPhoneBtn.disabled = true;
        verifyPhoneBtn.textContent = 'در حال تایید…';
        phoneError.style.display = 'none';

        try {
            const resp = await fetchApi(`${apiBase}/verify-phone`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ phone }),
            });

            if (resp.status === 403 || resp.status === 422) {
                const data = await resp.json().catch(() => ({}));
                showPhoneError(data.message || 'شماره تلفن مجاز برای دسترسی به این فرم نیست.');
                return;
            }

            if (!resp.ok) {
                throw new Error('خطا در تایید شماره تلفن.');
            }

            const data = await resp.json();
            formSessionToken = data.form_session_token;
            if (!formSessionToken) {
                throw new Error('توکن جلسه دریافت نشد.');
            }

            phoneVerify.style.display = 'none';
            await loadForm();
        } catch (error) {
            showPhoneError(error.message || 'خطایی رخ داد. لطفاً دوباره تلاش کنید.');
        } finally {
            verifyPhoneBtn.disabled = false;
            verifyPhoneBtn.textContent = 'تایید و ورود به فرم';
        }
    }

    async function probeSanctum() {
        try {
            const resp = await fetch(apiBase, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            return resp.status === 200;
        } catch {
            return false;
        }
    }

    function renderForm(payload) {
        const assignment = payload.assignment;
        const submission = payload.submission;

        formTitle.textContent = assignment.title || 'بدون عنوان';
        formDesc.textContent = assignment.description || '';
        formStatus.textContent = statusLabel(submission.status);
        formStatus.className = 'badge badge-' + (submission.status || 'draft');

        renderChecklist(assignment, submission);

        formLoading.style.display = 'none';
        formContent.style.display = 'block';
    }

    async function loadForm() {
        try {
            if (!formSessionToken) {
                const sanctumOk = await probeSanctum();
                if (sanctumOk) {
                    const resp = await fetchApi(apiBase);
                    if (resp.status === 401 || resp.status === 403) {
                        showPhoneUI();
                        return;
                    }
                    if (!resp.ok) throw new Error('خطا در دریافت فرم.');
                    const payload = await resp.json();
                    renderForm(payload);
                    return;
                }
                showPhoneUI();
                return;
            }

            const resp = await fetchApi(apiBase);
            if (resp.status === 401 || resp.status === 403) {
                formSessionToken = null;
                showPhoneUI();
                return;
            }
            if (!resp.ok) throw new Error('خطا در دریافت فرم.');
            const payload = await resp.json();
            renderForm(payload);
        } catch (error) {
            formError.textContent = error.message;
            formError.style.display = 'block';
            formLoading.style.display = 'none';
        }
    }

    function renderChecklist(assignment, submission) {
        const items = assignment.checklist_items || [];
        const schema = assignment.form_schema || {};

        if (items.length > 0) {
            checklistContainer.innerHTML = items.map((item, index) => {
                const isRequired = item.required !== false;
                const savedValue = submission.checklist_responses?.[item.key] ?? '';
                const isChecked = savedValue === 'true' || savedValue === true;

                return `
                    <div class="checklist-item">
                        <input type="checkbox" id="item_${index}" name="checklist_${item.key}" value="true" ${isChecked ? 'checked' : ''} ${isRequired ? 'required' : ''}>
                        <label for="item_${index}" class="${isRequired ? 'required' : ''}">
                            ${esc(item.label || item.key)}
                            ${isRequired ? '<span class="required-mark">*</span>' : ''}
                        </label>
                        ${item.description ? `<div style="font-size:12px; color:var(--sima-muted); margin-top:4px;">${esc(item.description)}</div>` : ''}
                    </div>
                `;
            }).join('');
        } else if (schema && typeof schema === 'object') {
            const fields = Object.entries(schema).map(([key, field]) => {
                const isRequired = field.required !== false;
                const fieldType = field.type || 'text';
                const label = field.label || key;
                const savedValue = submission.form_data?.[key] ?? '';

                let inputHtml = '';
                if (fieldType === 'textarea') {
                    inputHtml = `<textarea class="form-control textarea" name="form_data_${key}" ${isRequired ? 'required' : ''}>${esc(savedValue)}</textarea>`;
                } else {
                    inputHtml = `<input type="${fieldType}" class="form-control" name="form_data_${key}" value="${esc(savedValue)}" ${isRequired ? 'required' : ''}>`;
                }

                return `
                    <div class="form-group">
                        <label class="form-label ${isRequired ? 'required' : ''}">${esc(label)}</label>
                        ${inputHtml}
                        ${field.description ? `<div style="font-size:12px; color:var(--sima-muted); margin-top:4px;">${esc(field.description)}</div>` : ''}
                    </div>
                `;
            }).join('');
            checklistContainer.innerHTML = fields;
        } else {
            checklistContainer.innerHTML = '<div class="empty">هیچ فیلد برای این فرم تعریف نشده است.</div>';
        }
    }

    async function saveDraft() {
        const formData = collectFormData();
        try {
            const resp = await fetchApi(`${apiBase}/draft`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(formData),
            });
            if (!resp.ok) throw new Error('خطا در ذخیره پیش‌نویس.');
            showResult('پیش‌نویس ذخیره شد.', 'success');
        } catch (error) {
            showResult(error.message, 'error');
        }
    }

    async function submitForm(e) {
        e.preventDefault();
        const formData = collectFormData();
        submitBtn.disabled = true;
        submitBtn.textContent = 'در حال ارسال…';
        try {
            const resp = await fetchApi(`${apiBase}/submit`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(formData),
            });
            if (!resp.ok) throw new Error('خطا در ارسال فرم.');
            const data = await resp.json();
            showResult('فرم با موفقیت ارسال شد.', 'success');
            formStatus.textContent = 'ارسال شده';
            formStatus.className = 'badge badge-submitted';
        } catch (error) {
            showResult(error.message, 'error');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'ارسال نهایی';
        }
    }

    function collectFormData() {
        const form_data = {};
        const checklist_responses = {};

        document.querySelectorAll('input[name^="checklist_"]').forEach(el => {
            const key = el.name.replace('checklist_', '');
            checklist_responses[key] = el.checked;
        });

        document.querySelectorAll('input[name^="form_data_"], textarea[name^="form_data_"]').forEach(el => {
            const key = el.name.replace('form_data_', '');
            form_data[key] = el.value;
        });

        return { form_data, checklist_responses };
    }

    function showResult(message, type) {
        submitResult.textContent = message;
        submitResult.className = type === 'success'
            ? 'bg-green-100 text-green-800'
            : 'bg-red-100 text-red-800';
        submitResult.style.display = 'block';
        setTimeout(() => { submitResult.style.display = 'none'; }, 5000);
    }

    verifyPhoneBtn.addEventListener('click', verifyPhone);
    saveDraftBtn.addEventListener('click', saveDraft);
    formSubmission.addEventListener('submit', submitForm);

    loadForm();
})();
</script>
@endpush
