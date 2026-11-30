<script setup>
import { computed } from 'vue'
import KanbanCardWidget from '../components/KanbanCardWidget.vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const columnProps = computed(() => props.schema.props || {})

const title = computed(() => columnProps.value.title || columnProps.value.status || '')
const status = computed(() => columnProps.value.status || '')
    const color = computed(() => columnProps.value.color || 'var(--sima-brand)')

const candidates = computed(() => {
    const list = props.data.candidates
    return Array.isArray(list) ? list : []
})

const columnClass = computed(() => ['kanban-column', status ? `column-${status}` : ''].filter(Boolean).join(' '))
</script>

<template>
    <section :class="columnClass" :style="{ borderTopColor: color }">
        <div class="column-head">
            <span class="column-title">
                <span class="dot" :style="{ background: color }" aria-hidden="true"></span>
                <span>{{ title }}</span>
            </span>
            <span class="column-count">{{ candidates.length }}</span>
        </div>

        <div class="column-body">
            <KanbanCardWidget
                v-for="candidate in candidates"
                :key="candidate.id"
                :candidate="candidate"
            />
            <div v-if="candidates.length === 0" class="column-empty">خالی</div>
        </div>
    </section>
</template>

<style scoped>
.kanban-column {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    background: var(--sima-surface);
    border: 1px solid var(--sima-border);
    border-top: 3px solid var(--sima-brand);
    border-radius: 12px;
    padding: 12px;
    min-height: 140px;
    display: flex;
    flex-direction: column;
}
.column-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
}
.column-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 600;
    font-size: 14px;
    color: var(--sima-text);
}
.dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    display: inline-block;
}
.column-count {
    background: var(--sima-surface);
    border: 1px solid var(--sima-border);
    border-radius: 999px;
    padding: 1px 9px;
    font-size: 12px;
    color: var(--sima-muted);
    font-weight: 600;
}
.column-body {
    display: flex;
    flex-direction: column;
    gap: 10px;
    flex: 1 1 auto;
}
.column-empty {
    color: var(--sima-muted);
    font-size: 12px;
    text-align: center;
    padding: 18px 8px;
    opacity: .7;
}
</style>