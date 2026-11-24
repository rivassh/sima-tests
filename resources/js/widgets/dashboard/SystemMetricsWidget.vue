<template>
  <div class="system-metrics-widget">
    <div class="widget-header">
      <h3>System Metrics</h3>
      <p class="text-sm text-gray-500">
        Schema-driven UI widget for system monitoring and metrics
      </p>
    </div>

    <div class="widget-content">
      <p class="text-sm text-gray-500">
        This widget will provide system metrics and performance monitoring.
        Will integrate with system health endpoints.
      </p>

      <div class="widget-placeholder">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19V5m6 14V4M5 9h14M5 14h14" />
        </svg>
        <h3 class="mt-2 text-sm font-medium text-gray-900">Widget Placeholder</h3>
        <p class="mt-1 text-sm text-gray-500">Dynamic UI will appear here</p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'System Metrics',
  },
  schema: {
    type: Object,
    default: null,
  },
})

const data = ref([])
</script>