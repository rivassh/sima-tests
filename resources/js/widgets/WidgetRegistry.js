/**
 * WidgetRegistry - Singleton registry for widget components
 * Maintains a map of widget types to their component definitions
 */
class WidgetRegistry {
  constructor() {
    this.widgets = new Map()
    this.componentCache = new Map()
  }

  /**
   * Register a widget type with its component definition
   */
  register(name, component) {
    if (this.widgets.has(name)) {
      console.warn(`Widget "${name}" is already registered. Overwriting.`)
    }
    this.widgets.set(name, component)
    this.componentCache.clear()
    return this
  }

  /**
   * Get a widget component by name
   */
  get(name) {
    return this.widgets.get(name)
  }

  /**
   * Check if a widget is registered
   */
  has(name) {
    return this.widgets.has(name)
  }

  /**
   * Get all registered widget names
   */
  getRegisteredNames() {
    return Array.from(this.widgets.keys())
  }

  /**
   * Get all registered widgets
   */
  getAll() {
    return Object.fromEntries(this.widgets)
  }

  /**
   * Unregister a widget
   */
  unregister(name) {
    this.widgets.delete(name)
    this.componentCache.clear()
    return this
  }

  /**
   * Clear all registered widgets
   */
  clear() {
    this.widgets.clear()
    this.componentCache.clear()
    return this
  }
}

// Export singleton instance
export const widgetRegistry = new WidgetRegistry()

// Default widget registrations
import BaseWidgetComponent from '../components/BaseWidget.vue'
import ContainerWidgetComponent from './ContainerWidget.vue'
import FormWidgetComponent from './FormWidget.vue'
import GridWidgetComponent from './GridWidget.vue'
import CardWidgetComponent from './CardWidget.vue'
import ChartWidgetComponent from './ChartWidget.vue'
import TabsWidgetComponent from './TabsWidget.vue'
import AccordionWidgetComponent from './AccordionWidget.vue'
import InputWidgetComponent from './InputWidget.vue'
import ButtonWidgetComponent from './ButtonWidget.vue'

widgetRegistry.register('base', BaseWidgetComponent)
widgetRegistry.register('container', ContainerWidgetComponent)
widgetRegistry.register('form', FormWidgetComponent)
widgetRegistry.register('grid', GridWidgetComponent)
widgetRegistry.register('card', CardWidgetComponent)
widgetRegistry.register('chart', ChartWidgetComponent)
widgetRegistry.register('tabs', TabsWidgetComponent)
widgetRegistry.register('accordion', AccordionWidgetComponent)
widgetRegistry.register('input', InputWidgetComponent)
widgetRegistry.register('button', ButtonWidgetComponent)