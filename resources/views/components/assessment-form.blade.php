@props(['assessment' => null, 'candidateId' => null, 'action' => null, 'method' => 'POST', 'errors' => []])

@php
    use App\Modules\Assessment\Models\Assessment;

    $a = is_array($assessment) ? $assessment : ($assessment ? $assessment->toArray() : []);
    $candidateIdValue = $candidateId ?? ($a['candidate_id'] ?? '');
    $technicalScore = $a['technical_score'] ?? '';
    $culturalScore = $a['cultural_score'] ?? '';
    $feedback = $a['feedback'] ?? '';
    $interviewNotesRaw = $a['interview_notes'] ?? [];
    $interviewNotes = is_array($interviewNotesRaw) ? $interviewNotesRaw : [];
    $actionUrl = $action ?? route('assessments.store');
    $csrfField = $method !== 'GET' ? csrf_field() : '';
    $methodField = strtoupper($method) !== 'POST' && strtoupper($method) !== 'GET' ? method_field(strtoupper($method)) : '';
@endphp

<form class="assessment-form" action="{{ $actionUrl }}" method="{{ strtoupper($method) }}" novalidate>
    {{ $csrfField }}
    {{ $methodField }}

    <div class="assessment-form__grid">
        <div class="form-field">
            <label class="form-label" for="candidate_id">کاندید</label>
            <input type="hidden" name="candidate_id" id="candidate_id" value="{{ old('candidate_id', $candidateIdValue) }}">
            <span class="form-field-value">{{ old('candidate_id', $candidateIdValue) ?: '—' }}</span>
            @if (isset($errors['candidate_id']))
                <span class="form-error">{{ $errors['candidate_id'] }}</span>
            @endif
        </div>

        <div class="form-field form-field--half">
            <label class="form-label" for="technical_score">امتیاز فنی (۰ تا ۱)</label>
            <input type="number" name="technical_score" id="technical_score" min="0" max="1" step="0.1"
                   value="{{ old('technical_score', $technicalScore) }}" placeholder="۰٫۰">
            @if (isset($errors['technical_score']))
                <span class="form-error">{{ $errors['technical_score'] }}</span>
            @endif
        </div>

        <div class="form-field form-field--half">
            <label class="form-label" for="cultural_score">امتیاز فرهنگی (۰ تا ۱)</label>
            <input type="number" name="cultural_score" id="cultural_score" min="0" max="1" step="0.1"
                   value="{{ old('cultural_score', $culturalScore) }}" placeholder="۰٫۰">
            @if (isset($errors['cultural_score']))
                <span class="form-error">{{ $errors['cultural_score'] }}</span>
            @endif
        </div>

        <div class="form-field">
            <label class="form-label" for="feedback"> بازخورد</label>
            <textarea name="feedback" id="feedback" rows="4" placeholder="بازخورد شما درباره کاندید>{{ old('feedback', $feedback) }}</textarea>
            @if (isset($errors['feedback']))
                <span class="form-error">{{ $errors['feedback'] }}</span>
            @endif
        </div>

        <div class="form-field">
            <label class="form-label" for="interview_notes">یادداشت‌های مصاحبه (هر خط یک یادداشت)</label>
            <textarea name="interview_notes" id="interview_notes" rows="4"
                      placeholder="نکات مثبت، نقاط ضعف و موارد صحیحی>{{ old('interview_notes', implode("\n", $interviewNotes)) }}</textarea>
            @if (isset($errors['interview_notes']))
                <span class="form-error">{{ $errors['interview_notes'] }}</span>
            @endif
            <p class="form-hint">هر خط را به عنوان یک یادداشت مجزا ذخیره می‌کند.</p>
        </div>
    </div>

    <div class="assessment-form__actions">
        <button type="submit" class="btn btn--primary">ذخیره ارزیابی</button>
        <button type="button" class="btn btn--text">لغو</button>
    </div>
</form>

<style>
    .assessment-form {
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: var(--sima-radius, 12px);
        padding: 20px;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .assessment-form__grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 16px;
    }

    .form-field {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .form-field--half {
        min-width: 0;
    }

    .form-label {
        font-size: 13px;
        font-weight: 500;
        color: var(--sima-text);
    }

    .form-field input,
    .form-field textarea {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid var(--sima-border);
        border-radius: 8px;
        font-size: 13px;
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
        color: var(--sima-text);
        background: var(--sima-bg);
        box-sizing: border-box;
    }

    .form-field input:focus,
    .form-field textarea:focus {
        outline: none;
        border-color: var(--sima-brand);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--sima-brand), transparent 80%);
    }

    .form-field textarea {
        resize: vertical;
        min-height: 80px;
    }

    .form-field-value {
        font-size: 13px;
        color: var(--sima-text);
        padding: 10px 12px;
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: 8px;
    }

    .form-error {
        font-size: 12px;
        color: var(--sima-error);
        margin-top: 4px;
    }

    .form-hint {
        font-size: 12px;
        color: var(--sima-muted);
        margin-top: 4px;
    }

    .assessment-form__actions {
        display: flex;
        gap: 10px;
        justify-content: flex-start;
        margin-top: 4px;
    }

    .btn {
        padding: 10px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
        cursor: pointer;
        border: none;
        font-family: inherit;
    }

    .btn--primary {
        background: var(--sima-brand);
        color: #ffffff;
    }

    .btn--primary:hover {
        opacity: 0.9;
    }

    .btn--text {
        background: transparent;
        color: var(--sima-muted);
        border: 1px solid var(--sima-border);
    }

    .btn--text:hover {
        background: var(--sima-brand-soft);
        color: var(--sima-brand);
    }

    @media (max-width: 640px) {
        .assessment-form__grid {
            grid-template-columns: 1fr;
        }
        .assessment-form__actions {
            flex-direction: column;
        }
        .assessment-form__actions .btn {
            width: 100%;
            text-align: center;
        }
    }
</style>
