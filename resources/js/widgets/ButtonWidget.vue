<script setup>
import { computed } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const buttonClass = computed(() => {
    const base = 'btn'
    const variant = props.schema.props?.variant || 'primary'
    const size = props.schema.props?.size || 'medium'
    const disabled = props.schema.props?.disabled || false
    const loading = props.schema.props?.loading || false

    const classes = [
        base,
        `btn--${variant}`,
        `btn--${size}`,
    ]

    if (disabled || loading) classes.push('btn--disabled')
    if (loading) classes.push('btn--loading')

    const extra = props.schema.props?.class || ''
    return [classes.join(' '), extra].filter(Boolean).join(' ')
})

const label = computed(() => props.schema.props?.label || 'Button')
const disabled = computed(() => !!props.schema.props?.disabled || !!props.schema.props?.loading)
const loading = computed(() => !!props.schema.props?.loading)
</script>

<template>
    <button
        :class="buttonClass"
        :disabled="disabled"
        type="button"
        @click="$emit('click', $event)"
        v-on:click="$emit('action', $event)"
    >
        <span v-if="loading" class="btn-spinner"></span>
        <span v-else class="btn-label">{{ label }}</span>
    </button>
</template>

<style scoped>
.btn {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 500;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.15s ease-in-out;
}

.btn--primary { background: var(--sima-brand); color: #ffffff; }
.btn--primary:hover:not(.btn--disabled) { background: color-mix(in srgb, var(--sima-brand), transparent 20%); }

.btn--secondary { background: var(--sima-muted); color: #ffffff; }
.btn--secondary:hover:not(.btn--disabled) { background: color-mix(in srgb, var(--sima-muted), transparent 20%); }

.btn--medium { padding: 0.5rem 1rem; font-size: 0.875rem; }
.btn--large { padding: 0.75rem 1.5rem; font-size: 1rem; }
.btn--small { padding: 0.25rem 0.5rem; font-size: 0.75rem; }

.btn--disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.btn--loading {
    pointer-events: none;
}

.btn-spinner {
    display: none;
}
.btn--loading .btn-spinner {
    display: inline-block;
    width: 1rem;
    height: 1rem;
    border: 2px solid currentColor;
    border-right-color: transparent;
    border-radius: 50%;
    animation: btn-spin 0.8s linear infinite;
    margin-right: 0.5rem;
}

@keyframes btn-spin {
    to { transform: rotate(360deg); }
}
</style>