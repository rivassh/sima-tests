<script setup>
import { computed } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

// Extract grid properties with defaults
const gridProps = computed(() => {
    const defaults = {
        class: '',
        columns: 2,
        gap: 16,
        responsive: true,
    }
    
    const schemaProps = props.schema.props || {}
    
    return {
        class: schemaProps.class ?? defaults.class,
        columns: schemaProps.columns ?? defaults.columns,
        gap: schemaProps.gap ?? defaults.gap,
        responsive: schemaProps.responsive ?? defaults.responsive,
    }
})

const gridClass = computed(() => {
    const base = 'ui-grid'
    const gapClass = `gap-${gridProps.value.gap / 4}` // Tailwind gap-4 = 16px
    const responsiveClass = gridProps.value.responsive ? 'sm:grid-cols-2 lg:grid-cols-3' : ''
    const columnsClass = `grid-cols-${gridProps.value.columns}`
    const extra = gridProps.value.class || ''
    
    return [base, columnsClass, gapClass, responsiveClass, extra].filter(Boolean).join(' ')
})
</script>

<template>
    <div :class="gridClass">
        <template v-for="child in schema.children" :key="child.id">
            <WidgetRenderer :schema="child" :data="data" />
        </template>
    </div>
</template>

<style scoped>
.ui-grid {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    display: grid;
}
</style>