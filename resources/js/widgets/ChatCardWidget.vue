<script setup>
import { computed } from 'vue'
import { openCandidate } from '@/utils/openCandidate.js'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const rows = computed(() => {
    const list = props.data.candidates
    return Array.isArray(list) ? list : []
})

const label = computed(() => props.schema.props?.label || 'کارت‌های کاندیدها')

function cardSub(row) {
    const parts = []
    if (row.skills && row.skills.length) parts.push(row.skills.slice(0, 3).join(', '))
    if (row.experience_years) parts.push(row.experience_years + ' سال تجربه')
    return parts.join(' · ') || 'بدون توضیحات'
}
</script>

<template>
    <div class="gui-widget" role="region" :aria-label="label">
        <div class="gui-widget-header">
            <span class="gui-widget-title">{{ label }}</span>
            <span class="gui-badge">{{ rows.length }} نتیجه</span>
        </div>
        <div class="gui-widget-body">
            <div v-if="rows.length === 0" class="gui-empty">کاندیدی با این تفکیک یافت نشد.</div>
            <div v-else class="gui-cards">
                <article
                    v-for="row in rows"
                    :key="row.id"
                    class="gui-card"
                    style="cursor:pointer"
                    @click="openCandidate(row.id)"
                >
                    <div class="gui-card-name">{{ row.full_name || 'بدون نام' }}</div>
                    <div class="gui-card-sub">{{ cardSub(row) }}</div>
                    <div class="gui-card-meta">
                        <span v-if="row.experience_years">{{ row.experience_years }} سال</span>
                        <span v-if="row.location">• {{ row.location }}</span>
                        <span v-if="row.match_score !== undefined && row.match_score !== null">مطابقت: {{ row.match_score }}</span>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>

<style scoped>
.gui-widget {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    border: 1px solid var(--sima-border);
    border-radius: 12px;
    overflow: hidden;
    background: var(--sima-surface);
}
.gui-widget-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 10px 14px;
    border-bottom: 1px solid var(--sima-border);
    background: var(--sima-brand-soft);
}
.gui-widget-title {
    font-weight: 700;
    font-size: 13px;
    color: var(--sima-text);
    letter-spacing: .3px;
}
.gui-badge {
    font-size: 10px;
    padding: 1px 7px;
    border-radius: 999px;
    background: var(--sima-brand-soft);
    color: var(--sima-brand);
    font-weight: 700;
    border: 1px solid var(--sima-brand);
}
.gui-widget-body { padding: 12px 14px; }
.gui-empty {
    text-align: center;
    color: var(--sima-muted);
    font-size: 13px;
    padding: 24px 8px;
}
.gui-cards { display: flex; flex-wrap: wrap; gap: 10px; }
.gui-card {
    background: var(--sima-surface);
    border: 1px solid var(--sima-border);
    border-radius: 10px;
    padding: 11px;
    width: calc(50% - 5px);
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
}
.gui-card-name {
    font-weight: 700;
    font-size: 14px;
    color: var(--sima-text);
    margin-bottom: 5px;
}
.gui-card-sub {
    font-size: 12px;
    color: var(--sima-muted);
    margin-bottom: 7px;
    word-break: break-word;
    flex-shrink: 0;
}
.gui-card-meta {
    margin-top: auto;
    border-top: 1px dashed var(--sima-border);
    padding-top: 7px;
    display: flex;
    gap: 8px;
    font-size: 11px;
    color: var(--sima-muted);
    flex-wrap: wrap;
}
@media (max-width: 640px) {
    .gui-card { width: 100%; }
}
</style>