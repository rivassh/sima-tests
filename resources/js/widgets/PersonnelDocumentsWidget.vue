<script setup>
import { computed, onMounted, ref } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const loading = ref(true)
const error = ref(null)
const file = ref(null)

const title = computed(() => props.schema.props?.title || 'پرونده پرسنلی من')

async function load() {
    loading.value = true
    error.value = null

    try {
        const response = await fetch('/api/v1/my-personnel-documents', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })

        if (!response.ok) {
            throw new Error(response.status === 401 ? 'برای مشاهده پرونده وارد شوید.' : 'خطا در دریافت پرونده پرسنلی.')
        }

        file.value = await response.json()
    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
}

const summary = computed(() => file.value?.summary || {})
const missing = computed(() => summary.value.required_missing || [])
const categories = computed(() => (file.value?.categories || []).filter((c) => c.required || c.has_file))
const progress = computed(() => {
    const total = summary.value.categories_total || 0
    const done = summary.value.categories_with_files || 0

    return total ? Math.round((done / total) * 100) : 0
})

onMounted(load)

defineExpose({ load })
</script>

<template>
    <section class="personnel-documents-widget">
        <header class="widget-head">
            <h3>{{ title }}</h3>
            <a class="widget-link" href="/hr/users">پرونده کارمندان</a>
        </header>

        <div v-if="loading" class="widget-state">در حال بارگذاری…</div>
        <div v-else-if="error" class="widget-state error">{{ error }}</div>

        <template v-else>
            <div class="widget-stats">
                <div class="stat">
                    <span class="value">{{ summary.documents_total || 0 }}</span>
                    <span class="label">فایل بارگذاری‌شده</span>
                </div>
                <div class="stat">
                    <span class="value">{{ summary.categories_with_files || 0 }} / {{ summary.categories_total || 0 }}</span>
                    <span class="label">دسته تکمیل‌شده</span>
                </div>
                <div class="stat">
                    <span class="value">{{ missing.length }}</span>
                    <span class="label">الزامی ناقص</span>
                </div>
            </div>

            <div class="progress" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" :style="{ width: progress + '%' }"></div>
            </div>

            <ul class="category-list">
                <li v-for="category in categories" :key="category.key" :class="{ done: category.has_file }">
                    <span class="dot" aria-hidden="true"></span>
                    <span class="label">{{ category.label }}</span>
                    <span class="state">{{ category.has_file ? 'تکمیل' : 'ناقص' }}</span>
                </li>
            </ul>

            <p v-if="missing.length" class="missing">
                موارد الزامی ناقص: {{ missing.join('، ') }}
            </p>
        </template>
    </section>
</template>

<style scoped>
.personnel-documents-widget {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    background: var(--sima-surface);
    border: 1px solid var(--sima-border);
    border-radius: 12px;
    padding: 16px;
    direction: rtl;
}
.widget-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}
.widget-head h3 {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
    color: var(--sima-text);
}
.widget-link {
    font-size: 0.8rem;
    color: var(--sima-brand);
    text-decoration: none;
}
.widget-link:hover {
    text-decoration: underline;
}
.widget-state {
    padding: 12px;
    color: var(--sima-muted);
    text-align: center;
    font-size: 0.875rem;
}
.widget-state.error {
    color: var(--sima-error);
}
.widget-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
    margin-bottom: 12px;
}
.stat {
    display: flex;
    flex-direction: column;
    align-items: center;
    background: color-mix(in srgb, var(--sima-surface), transparent 80%);
    border: 1px solid var(--sima-border);
    border-radius: 8px;
    padding: 8px;
}
.stat .value {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--sima-text);
}
.stat .label {
    font-size: 0.7rem;
    color: var(--sima-muted);
}
.progress {
    height: 8px;
    background: color-mix(in srgb, var(--sima-border), transparent 60%);
    border-radius: 999px;
    overflow: hidden;
    margin-bottom: 12px;
}
.progress-bar {
    height: 100%;
    background: var(--sima-brand);
    transition: width 0.3s ease;
}
.category-list {
    list-style: none;
    margin: 0 0 8px;
    padding: 0;
    display: grid;
    gap: 4px;
}
.category-list li {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.8rem;
    color: var(--sima-muted);
}
.category-list li .dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: color-mix(in srgb, var(--sima-error), transparent 50%);
}
.category-list li.done .dot {
    background: var(--sima-success);
}
.category-list li .label {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.category-list li .state {
    color: var(--sima-muted);
    font-size: 0.7rem;
}
.missing {
    margin: 0;
    font-size: 0.75rem;
    color: color-mix(in srgb, var(--sima-warning), transparent 40%);
}
</style>
