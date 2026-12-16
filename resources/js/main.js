import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'

import WidgetPlugin from '@/plugins/WidgetPlugin.js'
import DesignSystemPlugin from '@/plugins/DesignSystemPlugin.js'

// Widgets resolved by name through WidgetRenderer's typeMap (kanban_column,
// chat_table, chat_card). They must be globally registered so the string-based
// `<component :is>` lookup succeeds.
import KanbanColumnWidget from '@/widgets/KanbanColumnWidget.vue'
import ChatTableWidget from '@/widgets/ChatTableWidget.vue'
import ChatCardWidget from '@/widgets/ChatCardWidget.vue'
import PersonnelDocumentsWidget from '@/widgets/PersonnelDocumentsWidget.vue'

const app = createApp(App)

app.use(createPinia())
app.use(WidgetPlugin)
app.use(DesignSystemPlugin)

app.component('KanbanColumnWidget', KanbanColumnWidget)
app.component('ChatTableWidget', ChatTableWidget)
app.component('ChatCardWidget', ChatCardWidget)
app.component('PersonnelDocumentsWidget', PersonnelDocumentsWidget)

// The Vue bundle is loaded on every Blade page via @vite, but only pages that
// render `<div id="app">` (e.g. the kanban shell) should mount the SPA. Guard
// the mount so other server-rendered pages are left untouched.
const mountPoint = document.querySelector('#app')
if (mountPoint) {
    app.mount('#app')
}