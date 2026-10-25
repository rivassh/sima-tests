import { ref, computed, watch } from 'vue'

/**
 * UI Stream composable for managing SSE connections and UI delta state
 * 
 * Provides:
 * - SSE connection management with auto-reconnect
 * - UI delta buffering and replay
 * - Error recovery with exponential backoff
 * - Component synchronization
 */
export function useUiStream(url = '/api/ui/stream', options = {}) {
    const config = {
        maxReconnectAttempts: 5,
        initialReconnectDelay: 1000,
        maxReconnectDelay: 30000,
        maxDeltas: options.maxDeltas || 100,
        ...options,
    }

    const isConnected = ref(false)
    const error = ref(null)
    const eventSource = ref(null)

    const deltas = ref([])
    const pendingUpdates = ref([])
    const schemaVersions = ref({})

    const totalReceived = ref(0)
    const lastUpdate = ref(null)

    const reconnectAttempts = ref(0)
    const reconnectTimer = ref(null)

    const hasPendingUpdates = computed(() => pendingUpdates.value.length > 0)
    const pendingCount = computed(() => pendingUpdates.value.length)

    function connect(targetUrl = null) {
        const connectUrl = targetUrl || url

        if (eventSource.value) {
            eventSource.value.close()
        }

        eventSource.value = new EventSource(connectUrl)

        eventSource.value.onopen = () => {
            isConnected.value = true
            error.value = null
            reconnectAttempts.value = 0

            // Replay pending updates after reconnect
            if (pendingUpdates.value.length > 0) {
                const pending = [...pendingUpdates.value]
                pendingUpdates.value = []
                pending.forEach(update => {
                    window.dispatchEvent(new CustomEvent('ui-delta', { detail: update }))
                })
            }
        }

        eventSource.value.onerror = (err) => {
            isConnected.value = false
            error.value = err
            console.error('UI Stream error:', err)
            attemptReconnect()
        }

        eventSource.value.onmessage = (event) => {
            try {
                const data = JSON.parse(event.data)
                processDelta(data)
            } catch (e) {
                console.error('Failed to parse UI delta:', e)
            }
        }

        return eventSource.value
    }

    function processDelta(data) {
        totalReceived.value++
        lastUpdate.value = new Date().toISOString()

        // Handle different delta types
        if (data.type === 'ui-delta-batch') {
            for (const delta of (data.deltas || [])) {
                applyDelta(delta)
            }
        } else if (data.type === 'ui-delta') {
            applyDelta(data)
        }

        // Track schema version for the affected widget type
        if (data.widgetType && data.schemaVersion) {
            schemaVersions.value[data.widgetType] = data.schemaVersion
        }

        // Emit event for components to consume
        window.dispatchEvent(new CustomEvent('ui-delta', { detail: data }))
    }

    function applyDelta(delta) {
        deltas.value.push(delta)
        if (deltas.value.length > config.maxDeltas) {
            deltas.value.shift()
        }

        // Add to pending updates for component consumption
        pendingUpdates.value.push(delta)
    }

    function getPendingUpdates() {
        const updates = [...pendingUpdates.value]
        pendingUpdates.value = []
        return updates
    }

    function getSchemaVersion(widgetType) {
        return schemaVersions.value[widgetType] ?? 1
    }

    function attemptReconnect() {
        if (reconnectAttempts.value >= config.maxReconnectAttempts) {
            error.value = 'Max reconnection attempts reached'
            return
        }

        const delay = Math.min(
            config.initialReconnectDelay * Math.pow(2, reconnectAttempts.value),
            config.maxReconnectDelay
        )

        reconnectAttempts.value++
        reconnectTimer.value = setTimeout(() => {
            connect()
        }, delay)
    }

    function disconnect() {
        if (reconnectTimer.value) {
            clearTimeout(reconnectTimer.value)
            reconnectTimer.value = null
        }

        if (eventSource.value) {
            eventSource.value.close()
            eventSource.value = null
        }

        isConnected.value = false
        reconnectAttempts.value = 0
    }

    /**
     * Retry the UI stream after a failure
     * Disconnects the current stream and reconnects to the same endpoint
     */
    function retry() {
        disconnect()
        connect()
    }

    return {
        isConnected,
        error,
        totalReceived,
        lastUpdate,
        deltas,
        pendingUpdates,
        hasPendingUpdates,
        pendingCount,

        connect,
        disconnect,
        retry,
        getPendingUpdates,
        getSchemaVersion,
        attemptReconnect,
    }
}
