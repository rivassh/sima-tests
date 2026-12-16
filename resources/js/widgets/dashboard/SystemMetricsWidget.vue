<template>
  <div class="system-metrics-widget">
    <div class="widget-header">
      <h3 style="color:var(--sima-text);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">System Metrics</h3>
      <p class="text-sm" style="color:var(--sima-muted);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">
        Schema-driven UI widget for system monitoring and metrics
      </p>
    </div>

    <div class="widget-content">
      <p class="text-sm" style="color:var(--sima-muted);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">
        This widget will provide system metrics and performance monitoring.
        Will integrate with system health endpoints.
      </p>

      <div class="widget-placeholder">
        <svg class="mx-auto h-12 w-12" style="color:var(--sima-muted);" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19V5m6 14V4M5 9h14M5 14h14" />
        </svg>
        <h3 class="mt-2 text-sm font-medium" style="color:var(--sima-text);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">Widget Placeholder</h3>
        <p class="mt-1 text-sm" style="color:var(--sima-muted);font-family:'Vazirmatn',ui-sans-serif,system-ui,sans-serif;">Dynamic UI will appear here</p>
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