<template>
  <div class="candidate-directory-widget">
    <div class="widget-header">
      <h3>Candidate Directory</h3>
      <p class="text-sm text-gray-500">
        Schema-driven UI widget for viewing candidate data
      </p>
    </div>

    <div class="widget-content">
      <p class="text-sm text-gray-500">
        This widget will be populated with dynamic data from the candidates API endpoint.
        It will use JSON schema from LLM to render appropriate UI controls.
      </p>

      <div class="widget-placeholder">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-2a4 4 0 11-8 0 4 4 0 018 0z" />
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
    default: 'Candidate Directory',
  },
  schema: {
    type: Object,
    default: null,
  },
})

const data = ref([])
</script>