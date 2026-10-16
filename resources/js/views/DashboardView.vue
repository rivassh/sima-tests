<script setup>
import { ref, onMounted, watch } from 'vue'
import { useDashboardStore } from '@/store/dashboard.js'
import WidgetRenderer from '@/components/WidgetRenderer.vue'

const store = useDashboardStore()
const isLoading = ref(false)

onMounted(async () => {
    await loadDashboardSchema()
})

async function loadDashboardSchema() {
    isLoading.value = true
    try {
        const response = await fetch('/api/dashboard/schema')
        if (response.ok) {
            const schema = await response.json()
            store.applySchema(schema)
        } else {
            // Fallback to default dashboard
            store.applySchema(createDefaultDashboardSchema())
        }
    } catch (e) {
        console.error('Failed to load dashboard schema:', e)
        store.applySchema(createDefaultDashboardSchema())
    } finally {
        isLoading.value = false
    }
}

function createDefaultDashboardSchema() {
    return {
        type: 'container',
        props: { class: 'p-6' },
        children: [
            {
                type: 'grid',
                props: { columns: 3 },
                children: []
            }
        ]
    }
}

function handleStreamMessage(event) {
    const delta = JSON.parse(event.data)
    if (delta.type === 'ui-delta') {
        // Apply streaming delta to schema
        store.updateWidget(delta.path, delta.schema)
    }
}
</script>

<template>
    <div class="dashboard-container">
        <div v-if="isLoading" class="loading-spinner">Loading dashboard...</div>
        <WidgetRenderer v-else :schema="{ type: 'container', props: { class: 'space-y-6' }, children: store.widgets }" :data="{}" />
    </div>
</template>

<style scoped>
.dashboard-container {
    max-width: 1200px;
    margin: 0 auto;
}
.loading-spinner {
    padding: 2rem;
    text-align: center;
    color: #64748b;
}
</style>