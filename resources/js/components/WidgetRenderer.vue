<script setup>
import { computed, ref, watch, onMounted, onUnmounted, shallowRef } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
    lazy: { type: Boolean, default: false },
    threshold: { type: Number, default: 200 },
    cacheKey: { type: String, default: null },
})

const widgetType = computed(() => props.schema.type || 'container')

const widgetComponent = computed(() => {
    const typeMap = {
        container: 'ContainerWidget',
        card: 'CardWidget',
        grid: 'GridWidget',
        form: 'FormWidget',
        button: 'ButtonWidget',
        input: 'InputWidget',
        chart: 'ChartWidget',
        tabs: 'TabsWidget',
        accordion: 'AccordionWidget',
        chat_table: 'ChatTableWidget',
        chat_card: 'ChatCardWidget',
        kanban_column: 'KanbanColumnWidget',
        personnel_documents: 'PersonnelDocumentsWidget',
    }
    return typeMap[widgetType.value] || 'ContainerWidget'
})

const rendered = ref(null)
const error = ref(null)
const renderTime = ref(0)

const schemaHash = computed(() => {
    try {
        return JSON.stringify(props.schema)
    } catch {
        return ''
    }
})

const dataHash = computed(() => {
    try {
        return JSON.stringify(props.data)
    } catch {
        return ''
    }
})

const cacheKeyFull = computed(() => {
    if (props.cacheKey) {
        return props.cacheKey
    }
    return `${widgetType.value}:${schemaHash.value}:${dataHash.value}`
})

const widgetKey = computed(() => {
    return props.schema.id || `${widgetType.value}:${Date.now()}:${Math.random().toString(36).slice(2)}`
})

function renderWidget() {
    const startTime = performance.now()
    try {
        rendered.value = {
            type: widgetComponent.value,
            schema: props.schema,
            data: props.data,
            key: widgetKey.value,
        }
        error.value = null
    } catch (e) {
        error.value = e.message
    } finally {
        renderTime.value = performance.now() - startTime
    }
}

let renderTimer = null
watch([schemaHash, dataHash], () => {
    if (props.lazy) {
        if (renderTimer) clearTimeout(renderTimer)
        renderTimer = setTimeout(renderWidget, 100)
    } else {
        renderWidget()
    }
}, { immediate: true })

onUnmounted(() => {
    if (renderTimer) clearTimeout(renderTimer)
})

defineExpose({
    renderWidget,
    renderTime,
    error,
})
</script>

<template>
    <component
        v-if="rendered"
        :is="rendered.type"
        :key="rendered.key"
        :schema="rendered.schema"
        :data="rendered.data"
    />
    <div v-else-if="error" class="widget-error">
        Error rendering widget: {{ error }}
    </div>
    <div v-else class="widget-placeholder">
        Loading widget...
    </div>
</template>

<style scoped>
.widget-error {
    padding: 1rem;
    background: #fee2e2;
    border: 1px solid #fca5a5;
    border-radius: 4px;
    color: #991b1b;
    font-size: 0.875rem;
}
.widget-placeholder {
    padding: 1rem;
    color: #9ca3af;
    font-size: 0.875rem;
}
</style>