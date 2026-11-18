@extends('layouts.app')

@section('title', 'داشبورد HR - تابلو کاندیدها (کانبان)')

@section('content')
    {{-- Vue mount point. The kanban board (search, scroll pagination, columns,
         chat and generative-UI widgets) is rendered client-side by the Vue app
         defined in resources/js/main.js + resources/js/views/KanbanBoardView.vue.
         Auth is enforced server-side by the `ensureOtp` middleware on this
         route; the Vue app consumes the same session via same-origin fetches. --}}
    <div id="app">
        <div style="display:flex;align-items:center;justify-content:center;min-height:60vh;color:#64748b;font-family:system-ui,sans-serif;">
            در حال بارگذاری تابلو کاندیدها…
        </div>
    </div>
@endsection