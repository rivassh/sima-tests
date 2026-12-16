@extends('layouts.app')

@section('title', 'داشبورد HR - تقویم مصاحبه‌ها')

@section('content')
    {{-- Interview calendar view. The full calendar is rendered client-side by
         the Vue app, consuming the interviews API endpoints defined for
         task-wbs-028/029/030/031. Auth is enforced server-side. --}}
    <div id="app"
         data-interviews-api="{{ route('hr.interviews.index') }}"
         data-interview-ics-api="{{ route('hr.interviews.ics', ['id' => '__ID__']) }}">
        <div style="display:flex;align-items:center;justify-content:center;min-height:60vh;color:#64748b;font-family:system-ui,sans-serif;">
            در حال بارگذاری تقویم مصاحبه‌ها…
        </div>
    </div>
    <script>
        window.__INTERVIEW_CALENDAR_API__ = '{{ route('hr.interviews.index') }}';
    </script>
@endsection
