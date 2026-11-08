/**
 * useWidgetRegistry - Vue composable for managing widget registry
 * Provides access to registered widget components and registration functionality
 */
export function useWidgetRegistry() {
    const registry = new Map()

    function register(name, component) {
        if (registry.has(name)) {
            console.warn(`Widget "${name}" is already registered. Overwriting.`)
        }
        registry.set(name, component)
    }

    function get(name) {
        return registry.get(name)
    }

    function has(name) {
        return registry.has(name)
    }

    function getRegisteredNames() {
        return Array.from(registry.keys())
    }

    function unregister(name) {
        return registry.delete(name)
    }

    function clear() {
        registry.clear()
    }

    return {
        register,
        get,
        has,
        getRegisteredNames,
        unregister,
        clear,
    }
}

// Default widget registrations
import BaseWidgetComponent from '@/components/BaseWidget.vue'
import ContainerWidgetComponent from '@/widgets/ContainerWidget.vue'
import FormWidgetComponent from '@/widgets/FormWidget.vue'
import GridWidgetComponent from '@/widgets/GridWidget.vue'
import CardWidgetComponent from '@/widgets/CardWidget.vue'
import ChartWidgetComponent from '@/widgets/ChartWidget.vue'
import TabsWidgetComponent from '@/widgets/TabsWidget.vue'
import AccordionWidgetComponent from '@/widgets/AccordionWidget.vue'
import InputWidgetComponent from '@/widgets/InputWidget.vue'
import ButtonWidgetComponent from '@/widgets/ButtonWidget.vue'
import PaginatedWidgetList from '@/widgets/PaginatedWidgetList.vue'
import LazyWidgetList from '@/widgets/LazyWidgetList.vue'

const defaultRegistry = useWidgetRegistry()
defaultRegistry.register('base', BaseWidgetComponent)
defaultRegistry.register('container', ContainerWidgetComponent)
defaultRegistry.register('form', FormWidgetComponent)
defaultRegistry.register('grid', GridWidgetComponent)
defaultRegistry.register('card', CardWidgetComponent)
defaultRegistry.register('chart', ChartWidgetComponent)
defaultRegistry.register('tabs', TabsWidgetComponent)
defaultRegistry.register('accordion', AccordionWidgetComponent)
defaultRegistry.register('input', InputWidgetComponent)
defaultRegistry.register('button', ButtonWidgetComponent)
defaultRegistry.register('paginated-list', PaginatedWidgetList)
defaultRegistry.register('lazy-list', LazyWidgetList)

export default defaultRegistry