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

const columns = computed(() => {
    const cols = props.schema.props?.columns
    return Array.isArray(cols) && cols.length ? cols : ['name', 'skills', 'experience', 'location']
})

const label = computed(() => props.schema.props?.label || 'جدول کاندیدها')

function cell(row, col) {
    switch (col) {
        case 'name':
            return row.full_name || 'بدون نام'
        case 'skills':
            return (row.skills || []).join(', ') || '—'
        case 'experience':
            return row.experience_years ? row.experience_years + ' سال' : '—'
        case 'education':
            return row.education_level || '—'
        case 'location':
            return row.location || '—'
        case 'employment_type':
            return row.employment_type || '—'
        case 'relevance_score':
        case 'match_score':
            return (row.match_score !== undefined && row.match_score !== null) ? row.match_score : '—'
        default:
            return row[col] !== undefined && row[col] !== null ? row[col] : '—'
    }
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
            <table v-else class="gui-table" role="grid" :aria-label="label">
                <thead>
                    <tr>
                        <th v-for="col in columns" :key="col" scope="col">{{ col }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id" style="cursor:pointer" @click="openCandidate(row.id)">
                        <td
                            v-for="col in columns"
                            :key="row.id + '-' + col"
                            :class="{ 'gui-cell-name': col === 'name' }"
                        >{{ cell(row, col) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<style scoped>
.gui-widget {
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 12px;
    overflow: hidden;
    background: var(--surface, #ffffff);
}
.gui-widget-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 10px 14px;
    border-bottom: 1px solid var(--border, #e2e8f0);
    background: #f8fafc;
}
.gui-widget-title {
    font-weight: 700;
    font-size: 13px;
    color: var(--text, #0f172a);
    letter-spacing: .3px;
}
.gui-badge {
    font-size: 10px;
    padding: 1px 7px;
    border-radius: 999px;
    background: var(--brand-soft, #eef2ff);
    color: var(--brand, #4f46e5);
    font-weight: 700;
    border: 1px solid var(--brand, #4f46e5);
}
.gui-widget-body { padding: 12px 14px; }
.gui-empty {
    text-align: center;
    color: var(--muted, #64748b);
    font-size: 13px;
    padding: 24px 8px;
}
.gui-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.gui-table th {
    text-align: right;
    padding: 8px 10px;
    border-bottom: 1px solid var(--border, #e2e8f0);
    color: var(--muted, #64748b);
    font-size: 11.5px;
    font-weight: 700;
    background: #f8fafc;
    text-transform: uppercase;
    letter-spacing: .03em;
}
.gui-table td {
    padding: 8px 10px;
    border-bottom: 1px solid #f1f5f9;
    color: var(--text, #0f172a);
    vertical-align: top;
}
.gui-table tr:last-child td { border-bottom: none; }
.gui-table tr:hover { background: #f8fafc; }
.gui-cell-name { font-weight: 600; color: var(--text, #0f172a); }
</style>