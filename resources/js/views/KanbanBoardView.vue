<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import WidgetRenderer from '@/components/WidgetRenderer.vue'

/* --- Canonical column keys (used to front-load the first columns even when
 * the selected job has no candidates in them yet). The board columns are
 * ultimately the distinct `board_status` values for the selected job; this
 * list only controls ordering. */
const CANONICAL_BOARD_STATUSES = [
    { key: 'applied', label: 'درخواست داده', color: '#3b82f6' },
    { key: 'reviewed', label: 'بررسی شده', color: '#6366f1' },
    { key: 'shortlisted', label: 'شورت‌لیست', color: '#16a34a' },
    { key: 'rejected', label: 'رد شده', color: '#dc2626' },
    { key: 'hired', label: 'پذیرفته شده', color: '#d97706' },
]

/* --- Board state --- */
const candidates = ref([])
const grouped = ref({})
const total = ref(0)
const loading = ref(false)
const error = ref('')
const searchQuery = ref('')
const source = ref('sql')
const degraded = ref(false)

const sqlPage = ref(1)
const sqlLastPage = ref(1)
const esOffset = ref(0)
const hasMore = ref(false)
const SQL_PAGE_SIZE = 100
const ES_PAGE_SIZE = 20

/* --- Job scoping (per-job board) --- */
const jobs = ref([])
const selectedJobId = ref(null)
const initialJobId = ref(null)
const jobStatus = ref('active')
const jobsLoading = ref(false)
const jobsError = ref('')
let didApplyInitialJob = false

const noJobs = computed(() => !jobsLoading.value && jobs.value.length === 0)

const totalLabel = computed(() => (searchQuery.value.trim() ? 'نتایج جستجو' : 'مجموع کاندیدها'))
const emptyState = computed(() => !loading.value && !error.value && total.value === 0)

function readInitialJobId() {
    if (typeof window === 'undefined') return null
    const fromWindow = window.__KANBAN_INITIAL_JOB_ID__
    if (fromWindow !== null && fromWindow !== undefined && fromWindow !== '') {
        const n = Number(fromWindow)
        if (Number.isFinite(n) && n > 0) return n
    }
    const meta = document.querySelector('meta[name="kanban-initial-job-id"]')
    const fromMeta = meta?.getAttribute('content')
    if (fromMeta) {
        const n = Number(fromMeta)
        if (Number.isFinite(n) && n > 0) return n
    }
    const root = document.getElementById('app')
    const fromAttr = root?.getAttribute('data-initial-job-id')
    if (fromAttr) {
        const n = Number(fromAttr)
        if (Number.isFinite(n) && n > 0) return n
    }
    const m = window.location.pathname.match(/\/hr\/kanban\/job\/(\d+)/)
    if (m) {
        const n = Number(m[1])
        if (Number.isFinite(n) && n > 0) return n
    }
    return null
}

function syncJobUrl(id, mode = 'replace') {
    if (typeof window === 'undefined' || !window.history) return
    const desired = id ? `/hr/kanban/job/${id}` : '/hr/kanban'
    if (window.location.pathname === desired) return
    try {
        if (mode === 'push') window.history.pushState({ jobId: id }, '', desired)
        else window.history.replaceState({ jobId: id }, '', desired)
    } catch (e) {
        // ignore history errors in non-browser/test contexts
    }
}

/**
 * Build the ordered list of kanban columns for the selected job.
 *
 * Columns are the distinct `board_status` values returned by the jobs
 * endpoint (`candidates_by_board_status`), ordered with the canonical 5
 * first (when present) and the remainder by descending count so the most
 * populous statuses lead the board.
 */
const columns = computed(() => {
    const job = jobs.value.find((j) => j.id === selectedJobId.value)
    const counts = (job?.candidates_by_board_status && Object.keys(job.candidates_by_board_status).length > 0)
        ? job.candidates_by_board_status
        : (job?.candidates_by_status ?? {})

    const canonical = CANONICAL_BOARD_STATUSES
        .filter((c) => counts[c.key] !== undefined)
        .map((c) => ({ key: c.key, label: c.label, color: c.color, count: counts[c.key] }))

    const extras = Object.entries(counts)
        .filter(([key]) => !CANONICAL_BOARD_STATUSES.some((c) => c.key === key))
        .map(([key, count]) => ({ key, label: key, color: undefined, count }))
        .sort((a, b) => b.count - a.count)

    return [...canonical, ...extras]
})

function emptyGrouped() {
    const g = {}
    columns.value.forEach((c) => { g[c.key] = [] })
    return g
}

function effectiveBoardStatus(c) {
    const board = c?.board_status
    if (typeof board === 'string' && board.trim() !== '') return board.trim()
    const status = c?.status
    if (typeof status === 'string' && status.trim() !== '') return status.trim()
    return 'applied'
}

function group() {
    const g = emptyGrouped()
    candidates.value.forEach((c) => {
        const status = effectiveBoardStatus(c)
        if (!g[status]) g[status] = []
        g[status].push(c)
    })
    grouped.value = g
}

/* --- API helper --- */
async function apiGet(url) {
    const headers = { Accept: 'application/json' }
    const token = localStorage.getItem('sima_chat_token')
    if (token) headers.Authorization = 'Bearer ' + token
    const resp = await fetch(url, { headers, credentials: 'same-origin' })
    if (!resp.ok) throw new Error('HTTP ' + resp.status)
    return resp.json()
}

/* --- SQL load (full board, page-based) --- */
async function loadSql(reset = false) {
    if (selectedJobId.value === null) {
        candidates.value = []
        total.value = 0
        hasMore.value = false
        group()
        return
    }
    if (reset) {
        sqlPage.value = 1
        candidates.value = []
    }
    loading.value = true
    error.value = ''
    try {
        const params = new URLSearchParams()
        params.set('page', sqlPage.value)
        params.set('per_page', SQL_PAGE_SIZE)
        params.set('include_rejected', '1')
        params.set('job_post_id', selectedJobId.value)
        const data = await apiGet('/api/v1/hr/candidates?' + params.toString())
        const items = Array.isArray(data.data) ? data.data : []
        candidates.value = reset ? items : candidates.value.concat(items)
        total.value = (data.meta && data.meta.total) || candidates.value.length
        sqlLastPage.value = (data.meta && data.meta.last_page) || 1
        hasMore.value = sqlPage.value < sqlLastPage.value
        source.value = 'sql'
        degraded.value = false
        group()
    } catch (e) {
        console.error('Kanban load error:', e)
        error.value = 'خطا در دریافت کاندیدها. اتصال یا دسترسی خود را بررسی کنید.'
        candidates.value = []
        group()
    } finally {
        loading.value = false
    }
}

/* --- Elasticsearch search (limit/offset based) --- */
async function runSearch(reset = true) {
    if (selectedJobId.value === null) {
        candidates.value = []
        total.value = 0
        hasMore.value = false
        group()
        return
    }
    const q = searchQuery.value.trim()
    if (!q) {
        await loadSql(true)
        return
    }
    if (reset) {
        esOffset.value = 0
        candidates.value = []
    }
    loading.value = true
    error.value = ''
    try {
        const params = new URLSearchParams()
        params.set('q', q)
        params.set('limit', ES_PAGE_SIZE)
        params.set('offset', esOffset.value)
        params.set('job_post_id', selectedJobId.value)
        const data = await apiGet('/api/v1/hr/candidates/search?' + params.toString())
        const results = Array.isArray(data.results) ? data.results : []
        candidates.value = reset ? results : candidates.value.concat(results)
        total.value = data.total || candidates.value.length
        hasMore.value = results.length >= ES_PAGE_SIZE
        source.value = data.source || 'elasticsearch'
        degraded.value = Boolean(data.degraded)
        group()
    } catch (e) {
        console.error('Kanban search error:', e)
        error.value = 'خطا در جستجوی کاندیدها. اتصال خود را بررسی کنید.'
        candidates.value = []
        group()
    } finally {
        loading.value = false
    }
}

/* --- Infinite scroll / load more --- */
async function loadMore() {
    if (loading.value || !hasMore.value) return
    if (searchQuery.value.trim()) {
        esOffset.value += ES_PAGE_SIZE
        await runSearch(false)
    } else {
        sqlPage.value += 1
        await loadSql(false)
    }
}

let searchTimer = null
function onSearchInput() {
    if (searchTimer) clearTimeout(searchTimer)
    searchTimer = setTimeout(() => { runSearch(true) }, 400)
}

function clearSearch() {
    searchQuery.value = ''
    if (searchTimer) clearTimeout(searchTimer)
    runSearch(true)
}

function refresh() {
    if (searchQuery.value.trim()) runSearch(true)
    else loadSql(true)
}

/* --- Job scoping: load jobs, filter by status, select one --- */
async function loadJobs() {
    jobsLoading.value = true
    jobsError.value = ''
    try {
        const data = await apiGet('/api/v1/hr/jobs?status=' + encodeURIComponent(jobStatus.value))
        jobs.value = Array.isArray(data.data) ? data.data : []
        const availableIds = new Set(jobs.value.map((j) => j.id))

        if (!didApplyInitialJob) {
            const wanted = initialJobId.value
            if (wanted !== null && availableIds.has(wanted)) {
                selectedJobId.value = wanted
                didApplyInitialJob = true
            } else if (wanted !== null && jobStatus.value !== 'all') {
                // Initial job may be inactive/closed; retry once with all jobs.
                jobStatus.value = 'all'
                jobsLoading.value = false
                await loadJobs()
                return
            } else {
                didApplyInitialJob = true
            }
        }

        const stillPresent = availableIds.has(selectedJobId.value)
        if (!stillPresent) {
            selectedJobId.value = jobs.value.length ? jobs.value[0].id : null
            if (selectedJobId.value !== null) syncJobUrl(selectedJobId.value, 'replace')
        }
    } catch (e) {
        console.error('Jobs load error:', e)
        jobs.value = []
        selectedJobId.value = null
        jobsError.value = 'خطا در دریافت فرصت‌های شغلی.'
    } finally {
        jobsLoading.value = false
    }
}

function setJobStatus(status) {
    if (status === jobStatus.value) return
    jobStatus.value = status
    didApplyInitialJob = true
    loadJobs()
}

// Candidate reloading for a new selection is handled by the watcher below.
function onSelectJob() {
    sqlPage.value = 1
    esOffset.value = 0
    syncJobUrl(selectedJobId.value, 'replace')
}

watch(selectedJobId, (id) => {
    candidates.value = []
    sqlPage.value = 1
    esOffset.value = 0
    if (id !== null) {
        syncJobUrl(id, 'replace')
        loadSql(true)
    } else {
        total.value = 0
        hasMore.value = false
        group()
    }
})

function onPopState() {
    const id = readInitialJobId()
    if (id !== null && jobs.value.some((j) => j.id === id)) {
        selectedJobId.value = id
    } else if (jobs.value.length) {
        selectedJobId.value = jobs.value[0].id
    }
}

function onScroll() {
    const nearBottom = (window.innerHeight + window.scrollY) >= (document.body.offsetHeight - 240)
    if (nearBottom) loadMore()
}

/* --- Chat widget state --- */
const chatOpen = ref(false)
const chatMessages = ref([])
const chatInput = ref('')
const chatSending = ref(false)
const chatError = ref('')
const chatMsgId = ref(0)
const chatMessagesEl = ref(null)

/* --- Generative UI widget state --- */
const guiOpen = ref(false)
const guiType = ref('chat_table')
const guiColumns = ref(['name', 'skills', 'experience', 'location', 'relevance_score'])
const guiCandidates = ref([])
const guiSchema = computed(() => ({
    type: guiType.value,
    id: 'gui-' + guiType.value,
    props: {
        label: guiType.value === 'chat_card' ? 'کارت‌های کاندیدها' : 'جدول کاندیدها',
        columns: guiColumns.value,
    },
    data: { candidates: guiCandidates.value },
}))

function toggleChat() { chatOpen.value = !chatOpen.value }
function closeChat() { chatOpen.value = false; chatError.value = '' }

function scrollChatToBottom() {
    const el = chatMessagesEl.value
    if (el) el.scrollTop = el.scrollHeight
}

async function apiHeaders(accept) {
    const headers = { Accept: accept || 'application/json', 'Content-Type': 'application/json' }
    const token = localStorage.getItem('sima_chat_token')
    if (token) headers.Authorization = 'Bearer ' + token
    return headers
}

async function streamChat(text) {
    const headers = await apiHeaders('text/event-stream')
    const messages = chatMessages.value
        .map((m) => ({ role: m.role, content: m.content }))
        .filter((m) => String(m.content || '').trim() !== '')
    const resp = await fetch('/api/v1/chat/completions?stream=true', {
        method: 'POST', headers, credentials: 'same-origin',
        body: JSON.stringify({ model: 'youse', stream: true, messages }),
    })
    if (!resp.ok) {
        const txt = await resp.text().catch(() => '')
        throw new Error('HTTP ' + resp.status + (txt ? ' ' + txt.slice(0, 120) : ''))
    }
    const reader = resp.body.getReader()
    const decoder = new TextDecoder()
    let buf = ''
    let lastIdx = chatMessages.value.length - 1
    try {
        while (true) {
            const { done, value } = await reader.read()
            if (done) break
            buf += decoder.decode(value, { stream: true })
            const events = buf.split('\n\n')
            buf = events.pop()
            for (const ev of events) handleSSEEvent(ev, lastIdx)
            scrollChatToBottom()
        }
        if (buf.trim()) handleSSEEvent(buf, lastIdx)
    } finally {
        reader.releaseLock()
    }
}

function handleSSEEvent(part, lastIdx) {
    const lines = part.split('\n')
    let event = 'message'
    let data = ''
    for (const line of lines) {
        if (line.startsWith('event: ')) event = line.slice(7)
        else if (line.startsWith('data: ')) data = line.slice(6)
    }
    if (!data.trim()) return
    try {
        const payload = JSON.parse(data)
        if (event === 'assistant_message' && payload.content !== undefined) {
            chatMessages.value[lastIdx].content += payload.content
            chatMessages.value[lastIdx].streaming = false
        } else if (event === 'done') {
            chatMessages.value[lastIdx].streaming = false
        } else if (event === 'error') {
            chatError.value = payload.message || 'خطای سمت سرور'
            chatMessages.value[lastIdx].content = chatError.value
            chatMessages.value[lastIdx].streaming = false
        }
    } catch (e) {
        // ignore malformed SSE frames
    }
}

function isCandidateSearch(text) {
    const t = (text || '').toLowerCase()
    return /کاندید|کارجو|رزومه|مهندس|shortlist|شورت‌لیست|candidate| skill|تجربه/.test(t)
}

async function sendChatMessage() {
    const text = (chatInput.value || '').trim()
    if (!text || chatSending.value) return
    chatError.value = ''
    chatMessages.value.push({ id: ++chatMsgId.value, role: 'user', content: text, streaming: false })
    // Placeholder assistant bubble that the SSE stream writes into.
    chatMessages.value.push({ id: ++chatMsgId.value, role: 'assistant', content: '', streaming: true })
    chatInput.value = ''
    chatSending.value = true
    scrollChatToBottom()
    try {
        await streamChat(text)
    } catch (e) {
        console.error('Chat error:', e)
        chatError.value = 'خطا در ارتباط با دستیار.'
        const last = chatMessages.value[chatMessages.value.length - 1]
        if (last && last.role === 'assistant') {
            last.content = chatError.value
            last.streaming = false
        }
    } finally {
        chatSending.value = false
        const last = chatMessages.value[chatMessages.value.length - 1]
        if (last && last.role === 'assistant') last.streaming = false
        scrollChatToBottom()
    }
    if (isCandidateSearch(text)) {
        await renderCandidateWidget(text)
    }
}

async function renderCandidateWidget(query) {
    // Best-effort: let the server pick the widget type/columns if available.
    try {
        const headers = await apiHeaders('application/json')
        const schemaResp = await fetch('/api/v1/generative-ui/dashboard-schema', {
            method: 'POST', headers, credentials: 'same-origin',
            body: JSON.stringify({ widgets: ['chat_table', 'chat_card'], layout: 'grid', filters: [] }),
        })
        if (schemaResp.ok) {
            const sj = await schemaResp.json()
            const w = (sj.schema && sj.schema.widgets && sj.schema.widgets[0]) || {}
            if (w.type) guiType.value = w.type
            if (w.config && w.config.columns) guiColumns.value = w.config.columns
        }
    } catch (e) {
        console.debug('Generative UI schema unavailable:', e)
    }

    // Filter the currently-loaded board by query keywords (client-side).
    const terms = (query || '').toLowerCase().split(/\s+/).filter(Boolean)
    const faStops = ['را', 'ها', 'ان', 'در', 'به', 'از', 'با', 'و', 'یا', 'کسی', 'نشان', 'بده', 'بدهید', 'کند', 'می‌توانم', 'کمک', 'دوستان']
    const keywords = terms.filter((t) => t.length > 1 && !faStops.includes(t))
    const match = (c) => {
        const haystack = [
            c.full_name, c.email, c.phone, c.location, c.source, c.employment_type,
            c.education_level, (c.skills || []).join(' '),
        ].join(' ').toLowerCase()
        if (keywords.length === 0) return true
        return keywords.some((k) => haystack.includes(k))
    }

    guiCandidates.value = (candidates.value || []).filter(match)
    guiOpen.value = true
}

/* --- Lifecycle --- */
onMounted(() => {
    initialJobId.value = readInitialJobId()
    // Load jobs first; selecting one triggers the candidate load via watcher.
    loadJobs()
    window.addEventListener('scroll', onScroll, { passive: true })
    window.addEventListener('popstate', onPopState)
})

onUnmounted(() => {
    window.removeEventListener('scroll', onScroll)
    window.removeEventListener('popstate', onPopState)
    if (searchTimer) clearTimeout(searchTimer)
})
</script>

<template>
    <div class="kanban-page">
        <header class="header" role="banner">
            <div class="header-inner">
                <h1><img :src="'/images/brand/mark.svg'" alt=""> <span>ســـیــمـا — تابلو کاندیدها</span></h1>
                <nav class="header-nav" aria-label="HR Navigation">
                    <a href="/hr/dashboard">داشبورد</a>
                    <a href="/hr/departments">دپارتمان‌ها</a>
                    <a href="/hr/users">کارمندان</a>
                    <a href="/hr/candidates">کاندیدها</a>
                    <a href="/hr/kanban" class="active">کانبان</a>
                </nav>
            </div>
        </header>

        <main class="container" role="main">
            <!-- Per-job scoping: status filter + job selector -->
            <div class="jobs-bar">
                <div class="job-status-group" role="group" aria-label="فیلتر وضعیت فرصت شغلی">
                    <button type="button" class="job-status-btn" :class="{ active: jobStatus === 'active' }" @click="setJobStatus('active')">فعال</button>
                    <button type="button" class="job-status-btn" :class="{ active: jobStatus === 'inactive' }" @click="setJobStatus('inactive')">غیرفعال</button>
                    <button type="button" class="job-status-btn" :class="{ active: jobStatus === 'all' }" @click="setJobStatus('all')">همه</button>
                </div>
                <div v-if="!jobsLoading && jobs.length" class="job-select-wrap">
                    <select class="job-select" v-model.number="selectedJobId" @change="onSelectJob" aria-label="انتخاب فرصت شغلی">
                        <option v-for="job in jobs" :key="job.id" :value="job.id">{{ job.title }} ({{ job.candidate_count }})</option>
                    </select>
                </div>
                <span v-if="jobsLoading" class="jobs-loading">در حال بارگذاری فرصت‌های شغلی…</span>
            </div>
            <div v-if="jobsError" class="error-box" role="alert">{{ jobsError }}</div>

            <div class="toolbar">
                <div class="search-group">
                    <input
                        v-model="searchQuery"
                        type="search"
                        class="search-input"
                        placeholder="جستجوی کاندید (نام، ایمیل، مهارت، شهر)…"
                        aria-label="جستجوی کاندیدها"
                        @input="onSearchInput"
                    >
                    <button v-if="searchQuery" type="button" class="btn-clear" @click="clearSearch" aria-label="پاک کردن جستجو">×</button>
                </div>
                <div class="toolbar-actions">
                    <div class="summary">
                        <span class="summary-label">{{ totalLabel }}:</span>
                        <strong>{{ total }}</strong>
                        <span v-if="degraded" class="badge-degraded" title="Elasticsearch در دسترس نیست؛ نتایج از پایگاه داده">SQL</span>
                        <span v-else-if="searchQuery" class="badge-es" title="نتایج از Elasticsearch">ES</span>
                    </div>
                    <button type="button" class="btn-primary" :disabled="loading" @click="refresh" aria-label="بازخوانی کاندیدها">بازخوانی</button>
                </div>
            </div>

            <div v-if="error" class="error-box" role="alert">{{ error }}</div>

            <div v-if="loading && candidates.length === 0" class="loading">
                <svg class="spinner" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-dasharray="31.4 31.4" stroke-linecap="round" />
                </svg>
                <p style="margin-top:12px;">در حال بارگذاری کاندیدها...</p>
            </div>

            <div v-show="total > 0" class="board" role="region" aria-label="تابلو کاندیدها">
                <WidgetRenderer
                    v-for="col in columns"
                    :key="col.key"
                    :schema="{
                        type: 'kanban_column',
                        id: 'col-' + col.key,
                        props: { status: col.key, title: col.label, color: col.color },
                    }"
                    :data="{ candidates: grouped[col.key] || [] }"
                />
            </div>

            <div v-if="noJobs" class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.07a2.121 2.121 0 0 1-2.12 2.13H5.87a2.12 2.12 0 0 1-2.13-2.13v-4.07m1.5-7.5h12v-1.5a1.5 1.5 0 0 0-1.5-1.5h-9a1.5 1.5 0 0 0-1.5 1.5v1.5Zm0 0h12m-9 3.75h6" />
                </svg>
                <h3>فرصت شغلی‌ای یافت نشد</h3>
                <p>فیلتر وضعیت فرصت شغلی را تغییر دهید.</p>
            </div>

            <div v-else-if="emptyState && !jobsLoading" class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15.659 14.25a4.002 4.002 0 0 0-3.862-3.75 3.98 3.98 0 0 0-2.52 1.13 4 4 0 0 0-1.116 5.344 3.976 3.976 0 0 0 3.7 1.58 3.98 3.98 0 0 0 1.153-5.313 4.003 4.003 0 0 0 .392-2.996" />
                </svg>
                <h3>کاندیدی در این فرصت شغلی یافت نشد</h3>
                <p>فرصت شغلی دیگری را انتخاب کنید یا عبارت جستجو را تغییر دهید.</p>
            </div>

            <div v-if="hasMore && !loading" class="load-more">
                <button type="button" class="btn-primary" @click="loadMore">بارگذاری بیشتر…</button>
            </div>
            <div v-if="loading && candidates.length > 0" class="load-more-inline">در حال بارگذاری…</div>

            <!-- Generative UI results widget (chat_table / chat_card) -->
            <div class="gui-wrap">
                <div v-if="guiOpen" class="gui-close-row">
                    <button type="button" class="gui-btn-close" @click="guiOpen = false" aria-label="بستن نتایج">× بستن نتایج دستیار</button>
                </div>
                <WidgetRenderer v-if="guiOpen" :schema="guiSchema" :data="{ candidates: guiCandidates }" />
            </div>

            <!-- Floating circular chat widget -->
            <button type="button" class="chat-float chat-btn" @click="toggleChat" :aria-expanded="chatOpen" aria-label="باز کردن پنل چت">💬</button>

            <div class="chat-backdrop" :class="{ open: chatOpen }" @click.self="closeChat" role="region" aria-label="پنل چت دستیار">
                <div class="chat-panel" v-show="chatOpen" role="dialog" aria-modal="true" aria-labelledby="chatPanelTitle">
                    <div class="chat-panel-header">
                        <span id="chatPanelTitle" class="chat-panel-title">دستیار</span>
                        <button type="button" class="chat-btn-close" @click="closeChat" aria-label="بستن چت">×</button>
                    </div>
                    <div ref="chatMessagesEl" class="chat-messages" role="log" aria-live="polite">
                        <div class="chat-msg assistant">
                            <div class="role">دستیار</div>
                            <div class="chat-bubble">سلام! می‌توانم در مورد کاندیدها کمک کنم (مثلاً «مهندسان مکانیک شورت‌لیست را نشان بده»).</div>
                        </div>
                        <div v-for="m in chatMessages" :key="m.id" class="chat-msg" :class="m.role">
                            <div class="role">{{ m.role === 'user' ? 'شما' : 'دستیار' }}</div>
                            <div class="chat-bubble" :class="{ streaming: m.streaming }">{{ m.content || (m.streaming ? '…' : '') }}</div>
                        </div>
                        <div v-if="chatError" class="chat-hint" style="color:var(--danger,#dc2626);">{{ chatError }}</div>
                    </div>
                    <div class="chat-composer">
                        <textarea
                            id="chatInput"
                            v-model="chatInput"
                            placeholder="پیام خود را بنویسید..."
                            aria-label="پیام چت"
                            @keydown.enter.prevent="sendChatMessage"
                        ></textarea>
                        <button type="button" class="chat-send" @click="sendChatMessage" :disabled="chatSending || !chatInput.trim()" title="ارسال">➤</button>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>

<style>
:root {
    --bg: #f8fafc;
    --surface: #ffffff;
    --border: #e2e8f0;
    --text: #0f172a;
    --muted: #64748b;
    --brand: #4f46e5;
    --brand-soft: #eef2ff;
    --success: #059669;
    --warning: #d97706;
    --danger: #dc2626;
}

.kanban-page {
    margin: 0;
    background: var(--bg);
    color: var(--text);
    font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif;
    font-size: 15px;
    line-height: 1.7;
    min-height: 100vh;
}

.header {
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    padding: 16px 24px;
    position: sticky;
    top: 0;
    z-index: 10;
}
.header-inner { max-width: 1320px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.header h1 { margin: 0; font-size: 20px; font-weight: 600; color: var(--text); display: flex; align-items: center; gap: 10px; }
.header h1 img { width: 36px; height: 36px; }
.header-nav { display: flex; gap: 8px; flex-wrap: wrap; }
.header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
.header-nav a:hover, .header-nav a.active { background: var(--brand-soft); color: var(--brand); }

.container { max-width: 1320px; margin: 0 auto; padding: 24px; }

.toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }

.jobs-bar { display: flex; align-items: center; gap: 14px; margin-bottom: 16px; flex-wrap: wrap; }
.job-status-group { display: inline-flex; border: 1px solid var(--border); border-radius: 10px; overflow: hidden; background: var(--surface); }
.job-status-btn { border: none; background: transparent; color: var(--muted); padding: 9px 16px; font: inherit; font-size: 14px; font-weight: 500; cursor: pointer; border-inline-start: 1px solid var(--border); }
.job-status-btn:first-child { border-inline-start: none; }
.job-status-btn:hover { background: #f1f5f9; color: var(--text); }
.job-status-btn.active { background: var(--brand-soft); color: var(--brand); font-weight: 600; }
.job-select-wrap { flex: 1 1 280px; max-width: 520px; }
.job-select { width: 100%; padding: 9px 14px; border: 1px solid var(--border); border-radius: 8px; font: inherit; font-size: 14px; color: var(--text); background: var(--surface); cursor: pointer; }
.job-select:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
.jobs-loading { color: var(--muted); font-size: 13px; }
.search-group { display: flex; align-items: center; gap: 8px; flex: 1 1 360px; }
.search-input {
    flex: 1;
    padding: 9px 14px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font: inherit;
    font-size: 14px;
    color: var(--text);
    background: var(--surface);
}
.search-input:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
.btn-clear { border: 1px solid var(--border); background: var(--surface); color: var(--muted); border-radius: 8px; width: 38px; height: 38px; font-size: 20px; line-height: 1; cursor: pointer; }
.btn-clear:hover { background: #f1f5f9; color: var(--text); }

.toolbar-actions { display: flex; align-items: center; gap: 14px; }
.summary { color: var(--muted); font-size: 14px; display: flex; align-items: center; gap: 6px; }
.summary strong { color: var(--text); }
.badge-es, .badge-degraded { font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 999px; }
.badge-es { background: var(--brand-soft); color: var(--brand); border: 1px solid var(--brand); }
.badge-degraded { background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; }

.btn-primary { padding: 9px 16px; border: none; background: var(--brand); color: #fff; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; transition: opacity .2s; }
.btn-primary:hover { opacity: .9; }
.btn-primary:disabled { opacity: .6; cursor: not-allowed; }

.board {
    display: grid;
    grid-template-columns: repeat(5, minmax(200px, 1fr));
    gap: 16px;
    align-items: start;
    overflow-x: auto;
    padding-bottom: 8px;
}

.loading { text-align: center; padding: 60px 24px; color: var(--muted); }
.spinner { width: 32px; height: 32px; animation: spin 1s linear infinite; color: var(--brand); }
@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

.load-more { text-align: center; padding: 20px 0; }
.load-more-inline { text-align: center; padding: 20px 0; color: var(--muted); font-size: 13px; }

.error-box { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; font-size: 14px; }

.empty-state { text-align: center; padding: 60px 24px; color: var(--muted); }
.empty-state svg { width: 64px; height: 64px; margin-bottom: 16px; opacity: .5; }
.empty-state h3 { margin: 0 0 8px; font-size: 18px; color: var(--text); }
.empty-state p { margin: 0; font-size: 14px; }

/* --- Generative UI wrapper --- */
.gui-wrap { margin-top: 12px; }
.gui-close-row { text-align: left; margin-bottom: 8px; }
.gui-btn-close { border: 1px solid var(--border); background: var(--surface); color: var(--muted); border-radius: 8px; padding: 5px 10px; cursor: pointer; font-size: 13px; }
.gui-btn-close:hover { background: #f1f5f9; color: var(--text); }

/* --- Circular floating chat widget --- */
.chat-float { position: fixed; z-index: 60; right: 24px; bottom: 24px; }
.chat-btn { width: 56px; height: 56px; border-radius: 50%; background: var(--brand); color: #fff; border: none; box-shadow: 0 6px 16px rgba(15,23,42,.2); cursor: pointer; display: grid; place-items: center; font-size: 24px; line-height: 1; transition: transform .2s, opacity .2s, box-shadow .2s; }
.chat-btn:hover { transform: scale(1.08); opacity: .95; box-shadow: 0 8px 24px rgba(15,23,42,.28); }
.chat-backdrop { position: fixed; inset: 0; z-index: 65; background: rgba(15,23,42,.35); display: none; align-items: center; justify-content: center; }
.chat-backdrop.open { display: flex; }
.chat-panel { position: fixed; right: 16px; bottom: 16px; width: 380px; max-height: 78vh; display: flex; flex-direction: column; background: var(--surface); border: 1px solid var(--border); border-radius: 16px; box-shadow: 0 12px 48px rgba(15,23,42,.25); overflow: hidden; }
.chat-panel-header { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 14px; border-bottom: 1px solid var(--border); background: #f8fafc; flex-shrink: 0; }
.chat-panel-title { font-weight: 700; font-size: 14px; color: var(--text); letter-spacing: .4px; }
.chat-btn-close { border: none; background: transparent; color: var(--muted); border-radius: 8px; padding: 6px; cursor: pointer; font-size: 20px; line-height: 1; display: grid; place-items: center; }
.chat-btn-close:hover { background: #e2e8f0; color: var(--text); }
.chat-messages { flex: 1; overflow-y: auto; padding: 12px 14px; display: flex; flex-direction: column; gap: 10px; background: var(--bg); outline: none; }
.chat-msg { display: flex; flex-direction: column; gap: 5px; max-width: 88%; }
.chat-msg.user { align-self: flex-end; }
.chat-msg.assistant { align-self: flex-start; }
.chat-msg .role { font-size: 10.5px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
.chat-bubble { padding: 9px 13px; border-radius: 12px; border: 1px solid var(--border); white-space: pre-wrap; word-break: break-word; font-size: 14px; line-height: 1.55; font-family: inherit; }
.chat-msg.user .chat-bubble { background: var(--brand); color: #fff; border-color: var(--brand); }
.chat-msg.assistant .chat-bubble { background: #f1f5f9; color: var(--text); border-color: var(--border); }
.chat-msg.assistant .chat-bubble.streaming { opacity: .9; }
.chat-composer { display: flex; gap: 8px; padding: 10px 14px; border-top: 1px solid var(--border); background: var(--surface); flex-shrink: 0; }
.chat-composer textarea { flex: 1; min-height: 40px; max-height: 130px; padding: 9px 12px; border: 1px solid var(--border); border-radius: 11px; font: inherit; font-size: 14px; resize: vertical; color: var(--text); background: var(--bg); }
.chat-composer textarea:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
.chat-send { background: var(--brand); color: #fff; border: none; border-radius: 11px; width: 40px; min-width: 40px; height: 40px; cursor: pointer; font-size: 20px; line-height: 1; display: grid; place-items: center; flex-shrink: 0; }
.chat-send:disabled { opacity: .55; cursor: not-allowed; }
.chat-hint { font-size: 12px; color: var(--muted); text-align: center; padding: 6px 12px; border-top: 1px solid var(--border); background: #f8fafc; flex-shrink: 0; }

@media (max-width: 768px) {
    .container { padding: 16px; }
    .header { padding: 12px 16px; }
    .board { grid-template-columns: repeat(5, minmax(220px, 1fr)); }
}
@media (max-width: 640px) {
    .chat-panel { right: 8px; bottom: 8px; left: 8px; width: auto; max-height: 65vh; border-radius: 12px; }
    .chat-msg { max-width: 92%; }
}
</style>