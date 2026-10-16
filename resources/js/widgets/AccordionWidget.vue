<template>
  <div class="accordion-widget">
    <div class="accordion">
      <div class="accordion-header">
        <button
          class="accordion-toggle"
          @click="toggle(this)"
          :class="{ 'active': this.isOpen }"
        >
          {{ this.title }}
        </button>
      </div>
      <div class="accordion-body">
        <slot />
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { widgetRegistry } from '../WidgetRegistry.js'

const props = defineProps({
  title: {
    type: String,
    default: '',
  },
  children: {
    type: Array,
    default: [],
  },
})

const accordionClass = computed(() => {
  const classes = ['accordion-widget']
  if (props.title) {
    classes.push('has-title')
  }
  return classes.join(' ')
})
</script>