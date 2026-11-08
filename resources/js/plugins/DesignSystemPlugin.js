// DesignSystemPlugin - Registers the design system widget components
// for the ســـیــمـا frontend Vue application.
export default {
    async install(app) {
        const WidgetRegistry = {
            widgets: {},
            register(name, component) {
                this.widgets[name] = component;
                const compName = name.charAt(0).toUpperCase() + name.slice(1) + 'Widget';
                app.component(compName, component.default || component);
            },
            get(name) {
                return this.widgets[name];
            },
            list() {
                return Object.keys(this.widgets);
            }
        };

        // Register all design system widgets globally (Vue SFCs only)
        await WidgetRegistry.register('container', await import('@/widgets/ContainerWidget.vue'));
        await WidgetRegistry.register('card', await import('@/widgets/CardWidget.vue'));
        await WidgetRegistry.register('grid', await import('@/widgets/GridWidget.vue'));
        await WidgetRegistry.register('form', await import('@/widgets/FormWidget.vue'));
        await WidgetRegistry.register('button', await import('@/widgets/ButtonWidget.vue'));
        await WidgetRegistry.register('input', await import('@/widgets/InputWidget.vue'));
        await WidgetRegistry.register('chart', await import('@/widgets/ChartWidget.vue'));

        // Expose registry globally
        app.config.globalProperties.$widgetRegistry = WidgetRegistry;
    }
};