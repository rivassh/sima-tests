@extends('layouts.app')

@section('title', 'ویرایش کارمند')

@section('content')
<main class="container" role="main">
    <h1>ویرایش کارمند</h1>
    <p class="muted">{{ $user->name }} — {{ $user->email }}</p>
    <form id="user-edit-form">
        <label>شماره تلفن (فرمت بین‌المللی 98...)</label>
        <input type="text" id="phone_number" name="phone_number" dir="ltr" value="{{ $user->phone_number }}">
        <button type="submit" class="btn">ذخیره</button>
        <a class="btn" href="/hr/users">بازگشت</a>
    </form>
    <div id="result"></div>
</main>
@push('scripts')
<script>
(() => {
    const form = document.getElementById('user-edit-form');
    const result = document.getElementById('result');
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const phone = document.getElementById('phone_number').value.trim();
        try {
            const resp = await fetch('/api/v1/hr/users/{{ $user->id }}', {
                method: 'PUT',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ phone_number: phone || null }),
            });
            const data = await resp.json();
            if (!resp.ok) throw new Error(data.message || 'خطا');
            result.textContent = 'ذخیره شد.';
        } catch (err) {
            result.textContent = err.message;
        }
    });
})();
</script>
@endpush
@endsection