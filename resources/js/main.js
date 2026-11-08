import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'

import WidgetPlugin from '@/plugins/WidgetPlugin.js'
import DesignSystemPlugin from '@/plugins/DesignSystemPlugin.js'

const app = createApp(App)

app.use(createPinia())
app.use(WidgetPlugin)
app.use(DesignSystemPlugin)

app.mount('#app')