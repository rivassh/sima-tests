import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import { createPinia } from 'pinia'

import App from './App.vue'
import DashboardView from './views/DashboardView.vue'

import './css/app.css'

const app = createApp(App)

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/dashboard',
            name: 'dashboard',
            component: DashboardView,
            meta: { title: 'Dashboard' },
        },
        {
            path: '/',
            redirect: '/dashboard',
        },
    ],
})

const pinia = createPinia()

app.use(router)
app.use(pinia)

app.mount('#app')