import { defineStore } from 'pinia'

export const useDashboardStore = defineStore('dashboard', {
    state: () => ({
        widgets: [],
        currentLayout: 'grid',
        theme: 'light',
        isLoading: false,
    }),
    actions: {
        setWidgets(widgets) {
            this.widgets = widgets
        },
        addWidget(widget) {
            this.widgets.push(widget)
        },
        updateWidget(id, widget) {
            const index = this.widgets.findIndex(w => w.id === id)
            if (index !== -1) {
                this.widgets[index] = { ...this.widgets[index], ...widget }
            }
        },
        removeWidget(id) {
            this.widgets = this.widgets.filter(w => w.id !== id)
        },
        applySchema(schema) {
            this.widgets = schema.widgets || []
            this.currentLayout = schema.layout || 'grid'
        },
    },
})