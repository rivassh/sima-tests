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

<style scoped>
.accordion-widget {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
}
.accordion {
    border: 1px solid var(--sima-border);
    border-radius: 8px;
    background: var(--sima-surface);
}
.accordion-header {
    border-bottom: 1px solid var(--sima-border);
    padding: 0;
}
.accordion-toggle {
    width: 100%;
    padding: 12px 16px;
    border: none;
    background: transparent;
    text-align: right;
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    font-size: 14px;
    font-weight: 600;
    color: var(--sima-text);
    cursor: pointer;
    transition: background 0.2s;
}
.accordion-toggle:hover {
    background: color-mix(in srgb, var(--sima-brand), transparent 96%);
}
.accordion-toggle.active {
    color: var(--sima-brand);
}
.accordion-body {
    padding: 12px 16px;
    color: var(--sima-text);
}
</style>