<script setup>
import { computed } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

// Extract widget properties with defaults
const widgetProps = computed(() => {
    const defaults = {
        class: '',
        title: '',
        bordered: true,
        elevated: false,
        padding: 16,
    }
    
    const schemaProps = props.schema.props || {}
    
    return {
        class: schemaProps.class ?? defaults.class,
        title: schemaProps.title ?? defaults.title,
        bordered: schemaProps.bordered ?? defaults.bordered,
        elevated: schemaProps.elevated ?? defaults.elevated,
        padding: schemaProps.padding ?? defaults.padding,
    }
})

const cardClass = computed(() => {
    const base = 'ui-card'
    const variant = widgetProps.value.bordered ? 'ui-card--bordered' : 'ui-card--flat'
    const elevation = widgetProps.value.elevated ? 'ui-card--elevated' : ''
    const sizeClass = widgetProps.value.padding >= 24 ? 'ui-card--padded-lg' : 
                     widgetProps.value.padding >= 16 ? 'ui-card--padded' : 'ui-card--padded-sm'
    const extra = widgetProps.value.class || ''
    
    return [base, variant, elevation, sizeClass, extra].filter(Boolean).join(' ')
})

const title = computed(() => widgetProps.value.title)
</script>

<template>
    <div :class="cardClass">
        <div v-if="title" class="card-header">{{ title }}</div>
        <div class="card-body" :style="{ padding: widgetProps.value.padding + 'px' }">
            <template v-for="child in schema.children" :key="child.id">
                <WidgetRenderer :schema="child" :data="data" />
            </template>
        </div>
    </div>
</template>

<style scoped>
.ui-card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    overflow: hidden;
    transition: box-shadow 0.2s ease;
}
.ui-card:hover:not(.ui-card--flat) {
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}
.ui-card--bordered {
    border: 1px solid #e5e7eb;
}
.ui-card--flat {
    border: none;
}
.ui-card--elevated {
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}
.ui-card--padded-sm { padding: 8px; }
.ui-card--padded { padding: 16px; }
.ui-card--padded-lg { padding: 24px; }
.card-header {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid #e5e7eb;
    font-weight: 600;
    color: #1f2937;
}
.card-body {
    padding: 1.25rem;
}
</style>