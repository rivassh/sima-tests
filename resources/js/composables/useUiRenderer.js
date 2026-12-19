/**
 * useUiRenderer - Vue composable for rendering dynamic UI components
 * Transforms JSON schema definitions into Vue widget component instances
 */
export function useUiRenderer() {
  const registerWidget = (widgetConfig) => {
    const widgetElement = document.createElement('div')
    widgetElement.className = 'dynamic-widget'
    if (widgetConfig.title) {
      const titleEl = document.createElement('h3')
      titleEl.className = 'text-lg font-semibold text-gray-900'
      titleEl.textContent = widgetConfig.title
      widgetElement.appendChild(titleEl)
    }
    if (widgetConfig.description) {
      const descEl = document.createElement('p')
      descEl.className = 'text-sm text-gray-500 mt-1'
      descEl.textContent = widgetConfig.description
      widgetElement.appendChild(descEl)
    }
    return widgetElement
  }

  const renderSchema = (schema) => {
    const container = document.createElement('div')
    container.className = 'ui-schema-container'

    if (!schema || !Array.isArray(schema.children)) {
      console.warn('Invalid schema format')
      return container
    }

    schema.children.forEach((child) => {
      const widget = registerWidget(child)
      container.appendChild(widget)
    })

    return container
  }

  return {
    registerWidget,
    renderSchema,
  }
}