<script setup>
import { ref, onMounted, watch } from 'vue'
import { useDashboardStore } from '@/store/dashboard.js'
import WidgetRenderer from '@/components/WidgetRenderer.vue'
import { useUiStream } from '@/composables/useUiStream.js'

const store = useDashboardStore()
const isLoading = ref(false)
const { isConnected, error, connect, disconnect, retry } = useUiStream()

onMounted(async () => {
    connect('/api/ui/stream')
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
        <div v-else-if="error && !isConnected" class="connection-error">
            <p>{{ typeof error === 'string' ? error : (error?._message || error?.message || 'Connection error') }}</p>
            <button @click="retry" class="btn-retry">Retry</button>
        </div>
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
.connection-error {
    padding: 2rem;
    text-align: center;
    color: #dc2626;
}
.btn-retry {
    margin-top: 1rem;
    padding: 0.5rem 1.5rem;
    background: #3b82f6;
    color: white;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 0.9rem;
}
.btn-retry:hover {
    background: #2563eb;
}
</style>