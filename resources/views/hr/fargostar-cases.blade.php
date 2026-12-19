@extends('layouts.app')

@section('title', 'فراگستر - ' . $bucket)

@section('content')
<div class="p-6">
    <h1 class="text-xl font-bold mb-4">پرونده‌های فراگستر</h1>
    <div class="mb-3 space-x-2">
        <a href="{{ route('hr.fargostar.cases', 'drafts') }}">پیش‌نویس</a>
        <a href="{{ route('hr.fargostar.cases', 'sent') }}">ارسال‌شده</a>
        <a href="{{ route('hr.fargostar.cases', 'inbox') }}">دریافتی</a>
    </div>
    <table class="w-full border">
        <thead><tr><th>شماره</th><th>فرآیند</th><th>فعالیت</th><th>وضعیت</th></tr></thead>
        <tbody id="cases-body"><tr><td colspan="4">در حال بارگذاری...</td></tr></tbody>
    </table>
</div>
<script>
fetch('/api/v1/hr/fargostar/cases/{{ $bucket }}', { credentials: 'same-origin' })
    .then(r => r.json())
    .then(payload => {
        const rows = (payload.data || []).map(item => `<tr><td>${item.CaseNumber ?? ''}</td><td>${item.Process ?? ''}</td><td>${item.Activity ?? ''}</td><td>${item.TaskState ?? ''}</td></tr>`).join('');
        document.getElementById('cases-body').innerHTML = rows || '<tr><td colspan="4">موردی یافت نشد</td></tr>';
    })
    .catch(() => {
        document.getElementById('cases-body').innerHTML = '<tr><td colspan="4">خطا در بارگذاری</td></tr>';
    });
</script>
@endsection