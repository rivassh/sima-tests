<template>
    <div class="base-widget" :class="baseClasses">
        <slot :widget="widgetProps" />
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const widgetProps = computed(() => ({
    type: props.schema.type || 'container',
    id: props.schema.id || '',
    title: props.schema.title || '',
    props: props.schema.props || {},
    children: props.schema.children || [],
    events: props.schema.events || [],
    actions: props.schema.actions || [],
}))

const baseClasses = computed(() => {
    return {
        'base-widget': true,
        [`widget-type-${props.schema.type || 'container'}`]: true,
    }
})
</script>

<style scoped>
.base-widget {
    box-sizing: border-box;
    min-width: 0;
}
</style>