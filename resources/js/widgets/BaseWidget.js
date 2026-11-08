/**
 * BaseWidget - Abstract base class for all widget components
 * Provides common functionality for widget lifecycle, data binding, and event handling
 */
export default class BaseWidget {
  constructor(name, type = 'container') {
    this.name = name
    this.type = type
    this.props = {}
    this.children = []
    this.actions = []
    this.events = {}
  }

  /**
   * Register a child widget
   */
  addChild(widget) {
    this.children.push(widget)
    return widget
  }

  /**
   * Register an action handler
   */
  onAction(handler) {
    this.actions.push(handler)
    return this
  }

  /**
   * Register an event listener
   */
  on(event, handler) {
    if (!this.events[event]) {
      this.events[event] = []
    }
    this.events[event].push(handler)
    return this
  }

  /**
   * Emit an event to all listeners
   */
  emit(event, data) {
    if (this.events[event]) {
      this.events[event].forEach((handler) => handler(data))
    }
  }

  /**
   * Set widget properties
   */
  setProps(props) {
    this.props = { ...this.props, ...props }
    return this
  }

  /**
   * Convert widget to JSON schema representation
   */
  toJSON() {
    return {
      name: this.name,
      type: this.type,
      props: this.props,
      children: this.children.map((child) => child.toJSON?.() || child),
      actions: this.actions.map((action) => action.toString()),
    }
  }

  /**
   * Validate widget schema
   */
  validate() {
    const errors = []
    if (!this.name) {
      errors.push('Widget name is required')
    }
    if (!this.type) {
      errors.push('Widget type is required')
    }
    return {
      valid: errors.length === 0,
      errors,
    }
  }
}