<template>
  <div class="min-h-screen bg-sima-bg">
    <KanbanBoardView />
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import KanbanBoardView from '@/views/KanbanBoardView.vue'

const theme = ref('light')

// Update theme on storage change
window.addEventListener('storage', (e) => {
    if (e.key === 'sima-theme') {
        theme.value = e.newValue || 'light'
    }
})

// Initial theme from storage
const storedTheme = localStorage.getItem('sima-theme')
if (storedTheme) {
    theme.value = storedTheme
}

// Apply theme to document element
watch(theme, (val) => {
    document.documentElement.setAttribute('data-sima-theme', val)
    localStorage.setItem('sima-theme', val)
}, { immediate: true })
</script>