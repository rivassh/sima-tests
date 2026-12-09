<script setup>
import { ref, computed } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const fieldName = computed(() => props.schema.props?.name || '')
const inputType = computed(() => props.schema.props?.type || 'text')
const label = computed(() => props.schema.props?.label || '')
const placeholder = computed(() => props.schema.props?.placeholder || '')
const value = computed({
    get: () => {
        // Support v-model binding
        return props.data[fieldName.value] || props.schema.props?.value || ''
    },
    set: (val) => {
        // Emit update event for v-model
        $emit('update:value', val)
        $emit('input', val)
    }
})
const required = computed(() => !!props.schema.props?.required)
const disabled = computed(() => !!props.schema.props?.disabled)
const inputClass = computed(() => {
    const base = 'input'
    const size = props.schema.props?.size || 'medium'
    const classes = [base, `input--${size}`]

    if (required.value) classes.push('input--required')
    if (disabled.value) classes.push('input--disabled')

    const extra = props.schema.props?.class || ''
    return [classes.join(' '), extra].filter(Boolean).join(' ')
})

function handleInput(e) {
    $emit('update:value', e.target.value)
    $emit('input', e.target.value)
    $emit('change', e.target.value)
}

function handleBlur(e) {
    $emit('blur', e.target.value)
}

function handleFocus(e) {
    $emit('focus', e.target.value)
}
</script>

<template>
    <div class="input-wrapper">
        <label v-if="label" class="input-label">{{ label }}</label>
        <div class="input-container">
            <input
                :type="inputType"
                :class="inputClass"
                :placeholder="placeholder"
                :value="value"
                :required="required"
                :disabled="disabled"
                @input="handleInput"
                @blur="handleBlur"
                @focus="handleFocus"
            />
        </div>
        <p v-if="props.schema.props?.helpText" class="input-help">
            {{ props.schema.props?.helpText }}
        </p>
    </div>
</template>

<style scoped>
.input-wrapper {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.input-label {
    font-weight: 500;
    font-size: 0.875rem;
    color: var(--sima-muted);
}

.input-container {
    position: relative;
}

.input {
    width: 100%;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--sima-border);
    border-radius: 6px;
    font-size: 0.875rem;
    background: var(--sima-surface);
    color: var(--sima-text);
    transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
}

.input:focus {
    outline: none;
    border-color: var(--sima-brand);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--sima-brand), transparent 80%);
}

.input--medium { padding: 0.5rem 0.75rem; font-size: 0.875rem; }
.input--large { padding: 0.75rem 1rem; font-size: 1rem; }
.input--small { padding: 0.25rem 0.5rem; font-size: 0.75rem; }

.input--required::after {
    content: '*';
    color: var(--sima-error);
    margin-left: 0.25rem;
}

.input--disabled {
    background-color: color-mix(in srgb, var(--sima-surface), transparent 60%);
    opacity: 0.7;
    cursor: not-allowed;
}

.input-help {
    margin-top: 0.25rem;
    font-size: 0.75rem;
    color: var(--sima-muted);
}

.input-container input[type="checkbox"],
.input-container input[type="radio"] {
    width: auto;
    margin: 0;
}
</style>