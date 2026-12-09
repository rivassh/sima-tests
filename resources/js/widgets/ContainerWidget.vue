<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

// Extract widget properties with defaults
const widgetProps = computed(() => {
    const defaults = {
        class: '',
        tag: 'div',
        direction: 'ltr',
        gap: 0,
        padding: 0,
        margin: 0,
    }
    
    const schemaProps = props.schema.props || {}
    
    return {
        class: schemaProps.class ?? defaults.class,
        tag: schemaProps.tag ?? defaults.tag,
        direction: schemaProps.direction ?? defaults.direction,
        gap: schemaProps.gap ?? defaults.gap,
        padding: schemaProps.padding ?? defaults.padding,
        margin: schemaProps.margin ?? defaults.margin,
    }
})

const containerClass = computed(() => {
    const base = 'ui-container'
    const gapClass = widgetProps.value.gap > 0 ? `gap-${widgetProps.value.gap / 4}` : ''
    const paddingClass = widgetProps.value.padding > 0 ? `p-${widgetProps.value.padding / 4}` : ''
    const marginClass = widgetProps.value.margin > 0 ? `m-${widgetProps.value.margin / 4}` : ''
    const extra = widgetProps.value.class || ''
    
    return [base, gapClass, paddingClass, marginClass, extra].filter(Boolean).join(' ')
})

const containerStyle = computed(() => {
    const styles = []
    if (widgetProps.value.gap > 0) styles.push(`gap: ${widgetProps.value.gap}px`)
    if (widgetProps.value.padding > 0) styles.push(`padding: ${widgetProps.value.padding}px`)
    if (widgetProps.value.margin > 0) styles.push(`margin: ${widgetProps.value.margin}px`)
    return styles.join('; ')
})

const children = computed(() => props.schema.children || [])
</script>

<template>
    <component
        :is="widgetProps.tag"
        :class="containerClass"
        :style="containerStyle"
        :dir="widgetProps.direction"
        :data-widget-type="schema.type"
        :data-widget-id="schema.id"
    >
        <template v-for="child in children" :key="child.id">
            <WidgetRenderer :schema="child" :data="data" />
        </template>
    </component>
</template>

<style scoped>
.ui-container {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    display: flex;
    flex-direction: column;
    min-width: 0;
    box-sizing: border-box;
}
</style>