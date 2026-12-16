<script setup>
import { computed } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

// Extract chart properties with defaults
const chartProps = computed(() => {
    const defaults = {
        chart_type: 'bar',
        data: [],
        options: {},
        height: 300,
    }
    
    const schemaProps = props.schema.props || {}
    
    return {
        chart_type: schemaProps.chart_type ?? defaults.chart_type,
        data: schemaProps.data ?? defaults.data,
        options: schemaProps.options ?? defaults.options,
        height: schemaProps.height ?? defaults.height,
    }
})

const chartClass = computed(() => {
    const base = 'ui-chart'
    const typeClass = `ui-chart--${chartProps.value.chart_type}`
    const extra = props.schema.props?.class || ''
    
    return [base, typeClass, extra].filter(Boolean).join(' ')
})

// Prepare chart data for rendering
const chartLabels = computed(() => chartProps.value.data.map(item => item.label || ''))
const chartValues = computed(() => chartProps.value.data.map(item => item.value || 0))
const maxValue = computed(() => Math.max(...chartValues.value, 1))
</script>

<template>
    <div :class="chartClass" :style="{ height: chartProps.value.height + 'px' }">
        <div v-if="chartProps.value.data.length === 0" class="chart-empty">
            No chart data available
        </div>
        <div v-else class="chart-content">
            <div v-for="(item, index) in chartProps.value.data" :key="index" class="chart-bar-container">
                <div class="chart-label">{{ item.label }}</div>
                <div class="chart-bar" :style="{ height: (item.value / maxValue.value * 100) + '%' }">
                    <span class="chart-value">{{ item.value }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ui-chart {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    background: var(--sima-surface);
    border-radius: 12px;
    padding: 1rem;
    box-shadow: 0 1px 3px color-mix(in srgb, var(--sima-text), transparent 96%);
    display: flex;
    flex-direction: column;
}
.ui-chart--bar {}
.ui-chart--line {}
.ui-chart--pie {}
.chart-container {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    min-height: 200px;
}
.chart-bar-container {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;
    flex: 1;
}
.chart-label {
    width: 60px;
    font-size: 0.75rem;
    color: var(--sima-muted);
    text-align: center;
}
.chart-bar {
    flex: 1;
    background: var(--sima-brand);
    border-radius: 4px 4px 0 0;
    min-height: 4px;
    position: relative;
    transition: height 0.3s ease;
}
.chart-value {
    position: absolute;
    top: -1.25rem;
    right: 0.25rem;
    font-size: 0.75rem;
    color: var(--sima-muted);
    background: color-mix(in srgb, var(--sima-brand), transparent 90%);
    padding: 0.125rem 0.25rem;
    border-radius: 3px;
}
.chart-empty {
    text-align: center;
    color: var(--sima-muted);
    padding: 2rem;
    font-style: italic;
}
</style>