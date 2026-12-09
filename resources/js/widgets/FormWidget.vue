<script setup>
import { ref } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

// Extract form properties with defaults
const formProps = computed(() => {
    const defaults = {
        method: 'POST',
        action: '',
        fields: [],
        submit_label: 'Submit',
        reset_label: 'Reset',
    }
    
    const schemaProps = props.schema.props || {}
    
    return {
        method: schemaProps.method ?? defaults.method,
        action: schemaProps.action ?? defaults.action,
        fields: schemaProps.fields ?? defaults.fields,
        submit_label: schemaProps.submit_label ?? defaults.submit_label,
        reset_label: schemaProps.reset_label ?? defaults.reset_label,
    }
})

const formData = ref(props.data || {})

function getFieldLabel(field) {
    return field.label || field.name || ''
}

function getFieldType(field) {
    return field.type || 'text'
}
</script>

<template>
    <form
        :method="formProps.method"
        :action="formProps.action"
        @submit.prevent="$emit('submit', formData)"
    >
        <div v-for="field in formProps.fields" :key="field.name" class="mb-4">
            <label :for="field.name" class="block text-sm font-medium mb-1">
                {{ getFieldLabel(field) }}
            </label>
            <input
                :id="field.name"
                v-model="formData[field.name]"
                :type="getFieldType(field)"
                :placeholder="field.placeholder || ''"
                :required="field.required || false"
                class="w-full px-3 py-2 border border-sima-border rounded focus:outline-none focus:ring-2 focus:ring-sima-brand"
            />
            <span v-if="field.description" class="text-xs text-sima-muted mt-1 block">
                {{ field.description }}
            </span>
        </div>

        <div class="flex gap-2">
            <button
                v-if="formProps.submit_label"
                type="submit"
                class="px-4 py-2 bg-sima-brand text-white rounded hover:opacity-90 transition"
            >
                {{ formProps.submit_label }}
            </button>
            <button
                v-if="formProps.reset_label"
                type="reset"
                class="px-4 py-2 bg-sima-brand-soft text-sima-brand rounded hover:bg-sima-brand/10 transition"
            >
                {{ formProps.reset_label }}
            </button>
        </div>
    </form>
</template>