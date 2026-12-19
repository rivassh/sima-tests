// Widget plugin - registers all dynamic widgets globally
export default {
    install(app) {
        app.config.globalProperties.$widgetRegistry = {
            widgets: {},
            register(name, component) {
                this.widgets[name] = component
            },
            get(name) {
                return this.widgets[name]
            },
            list() {
                return Object.keys(this.widgets)
            }
        }
    }
}