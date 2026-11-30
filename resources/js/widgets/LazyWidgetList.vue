<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useDashboardStore } from '@/store/dashboard.js'

const props = defineProps({
    schema: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
    threshold: { type: Number, default: 200 }, // px from bottom to trigger lazy load
    maxVisible: { type: Number, default: 50 }, // max widgets to render at once
})

const store = useDashboardStore()
const visibleCount = ref(10)
const containerRef = ref(null)
const observer = ref(null)
const isObserving = ref(false)

const visibleWidgets = computed(() => {
    const children = props.schema.children || []
    return children.slice(0, visibleCount.value)
})

const hasMore = computed(() => {
    const children = props.schema.children || []
    return children.length > visibleCount.value
})

function loadMore() {
    if (hasMore.value) {
        visibleCount.value += 10
    }
}

function setupIntersectionObserver() {
    if (!containerRef.value) return

    observer.value = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting && hasMore.value) {
                loadMore()
            }
        })
    }, {
        root: containerRef.value,
        threshold: 0.1,
    })

    isObserving.value = true
}

function observeLastItem() {
    if (!observer.value || !containerRef.value) return

    const items = containerRef.value.querySelectorAll('[data-widget-item]')
    const lastItem = items[items.length - 1]
    if (lastItem) {
        observer.value.observe(lastItem)
    }
}

onMounted(() => {
    setupIntersectionObserver()
    // Use a small delay to ensure DOM is ready
    setTimeout(observeLastItem, 100)
})

onUnmounted(() => {
    if (observer.value) {
        observer.value.disconnect()
    }
})

// Watch for changes in visible widgets
watch(visibleWidgets, () => {
    setTimeout(observeLastItem, 100)
})
</script>

<template>
    <div class="lazy-widget-container" ref="containerRef">
        <div v-for="widget in visibleWidgets" :key="widget.id" class="lazy-widget-item" data-widget-item>
            <WidgetRenderer :schema="widget" :data="data" />
        </div>
        <div v-if="hasMore" class="lazy-widget-loader">
            <span class="loading-spinner">Loading more widgets...</span>
        </div>
    </div>
</template>

<style scoped>
.lazy-widget-container {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    display: flex;
    flex-direction: column;
    gap: 1rem;
    max-height: 80vh;
    overflow-y: auto;
}
.lazy-widget-item {
    transition: opacity 0.3s ease;
}
.lazy-widget-loader {
    text-align: center;
    padding: 1rem;
    color: var(--sima-muted);
}
.loading-spinner {
    display: inline-block;
    width: 1.5rem;
    height: 1.5rem;
    border: 2px solid var(--sima-border);
    border-top-color: var(--sima-brand);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}
@keyframes spin {
    to { transform: rotate(360deg); }
}
</style>