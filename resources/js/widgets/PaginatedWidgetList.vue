<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { useDashboardStore } from '@/store/dashboard.js'
import WidgetRenderer from '@/components/WidgetRenderer.vue'
import { useUiStream } from '@/composables/useUiStream.js'

const props = defineProps({
    page: { type: Number, default: 1 },
    pageSize: { type: Number, default: 20 },
    total: { type: Number, required: true },
    streamUrl: { type: String, default: '/api/ui/stream' },
})

const { isConnected, error, connect, disconnect, retry } = useUiStream()
const store = useDashboardStore()
const widgets = ref([])
const loading = ref(false)

const connectStream = () => {
    connect('/api/ui/stream')
}

const retryConnection = () => {
    retry()
}

const shouldShowError = computed(() => !!error.value && !isConnected.value)

onMounted(() => {
    loadPage()
    connectStream()
})

async function loadPage() {
    loading.value = true
    try {
        const response = await fetch(`/api/dashboard/widgets?page=${props.page}&pageSize=${props.pageSize}`)
        if (response.ok) {
            const data = await response.json()
            widgets.value = data.widgets || []
        } else {
            widgets.value = []
        }
    } catch (e) {
        console.error('Failed to load widget page:', e)
        widgets.value = []
    } finally {
        loading.value = false
    }
}

function formatNumber(num) {
    return num.toLocaleString()
}
</script>

<template>
    <div class="widget-paginator">
        <div v-if="loading" class="loading-indicator">
            Loading widgets...
        </div>
        <div v-else>
            <div v-if="widgets.length === 0" class="no-widgets">
                No widgets found
            </div>
            <div v-else class="widget-list">
                <WidgetRenderer
                    v-for="widget in widgets"
                    :key="widget.id"
                    :schema="widget.schema"
                    :data="widget.data"
                    :props="{ class: widget.class }"
                />
            </div>
            <div class="pagination-controls" v-if="total > 0">
                <button
                    :disabled="page <= 1"
                    @click="loadPage(page - 1)"
                    class="btn btn-sm"
                >
                    Previous
                </button>
                <span class="page-info">
                    Page {{ page }} of {{ Math.ceil(total / pageSize) }}
                    ({{ formatNumber(total) }} widgets)
                </span>
                <button
                    :disabled="page >= Math.ceil(total / pageSize)"
                    @click="loadPage(page + 1)"
                    class="btn btn-sm"
                >
                    Next
                </button>
            </div>
        </div>
        <div v-if="shouldShowError" class="error-retry">
            <p v-if="error !== true">{{ error }}</p>
            <p v-else>Connection error</p>
            <button @click="retryConnection" class="btn btn-primary">Retry Connection</button>
        </div>
    </div>
</template>

<style scoped>
.widget-paginator {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    padding: 1rem;
    background: var(--sima-surface);
    border-radius: 12px;
    box-shadow: 0 1px 3px color-mix(in srgb, var(--sima-text), transparent 96%);
}
.loading-indicator {
    text-align: center;
    padding: 2rem;
    color: var(--sima-muted);
}
.no-widgets {
    text-align: center;
    padding: 2rem;
    color: var(--sima-muted);
}
.widget-list {
    display: grid;
    gap: 1rem;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
}
.pagination-controls {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid var(--sima-border);
}
.btn {
    padding: 0.5rem 1rem;
    background: var(--sima-brand);
    color: #ffffff;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    font-size: 0.875rem;
}
.btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.page-info {
    font-size: 0.875rem;
    color: var(--sima-muted);
}
.error-retry {
    padding: 2rem;
    text-align: center;
    color: var(--sima-error);
    background: color-mix(in srgb, var(--sima-error), transparent 90%);
    border-radius: 12px;
    margin-top: 1rem;
    border: 1px solid var(--sima-error);
}
.error-retry button {
    margin-top: 0.5rem;
    padding: 0.5rem 1.5rem;
    background: var(--sima-brand);
    color: #ffffff;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    font-size: 0.9rem;
}
.error-retry button:hover {
    opacity: 0.9;
}
</style>