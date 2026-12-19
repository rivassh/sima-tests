<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
})

const tabs = computed(() => props.schema.props?.tabs || [])
const activeTab = ref(tabs.value[0]?.id || null)

function selectTab(id) {
    activeTab.value = id
}
</script>

<template>
    <div class="tabs-widget">
        <div class="tabs-list" role="tablist">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                :role="'tab'"
                :aria-selected="activeTab === tab.id"
                :id="'tab-' + tab.id"
                class="tab-button"
                :class="{ 'active': activeTab === tab.id }"
                @click="selectTab(tab.id)"
            >
                {{ tab.label }}
            </button>
        </div>
        <div class="tabs-content" :aria-labelledby="'tab-' + activeTab">
            <div v-if="activeTab" class="tab-panel">
                <slot v-for="child in schema.children" :key="child.id" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.tabs-widget {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    background: var(--sima-surface);
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 1px 3px color-mix(in srgb, var(--sima-text), transparent 96%);
}
.tabs-list {
    display: flex;
    border-bottom: 1px solid var(--sima-border);
}
.tab-button {
    padding: 0.75rem 1.5rem;
    border: none;
    background: transparent;
    cursor: pointer;
    font-size: 0.875rem;
    color: var(--sima-muted);
    transition: all 0.2s ease;
}
.tab-button:hover {
    background: color-mix(in srgb, var(--sima-brand), transparent 96%);
    color: var(--sima-brand);
}
.tab-button.active {
    border-bottom: 2px solid var(--sima-brand);
    color: var(--sima-brand);
    background: var(--sima-brand-soft);
}
.tabs-content {
    padding: 1rem;
}
</style>