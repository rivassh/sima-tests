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
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}
.tabs-list {
    display: flex;
    border-bottom: 1px solid #e5e7eb;
}
.tab-button {
    padding: 0.75rem 1.5rem;
    border: none;
    background: transparent;
    cursor: pointer;
    font-size: 0.875rem;
    color: #6b7280;
    transition: all 0.2s ease;
}
.tab-button:hover {
    background: #f9fafb;
    color: #374151;
}
.tab-button.active {
    border-bottom: 2px solid #ef4444;
    color: #ef4444;
    background: #fef2f2;
}
.tabs-content {
    padding: 1rem;
}
</style>