import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'

/**
 * SSE Stream composable for UI delta streaming
 * 
 * Provides optimized SSE connection management with:
 * - Automatic reconnection with exponential backoff
 * - Delta batching for efficient updates
 * - Stream health monitoring
 * - Error recovery
 */
export function useSseStream(url = '/api/ui/stream', options = {}) {
    const config = {
        maxReconnectAttempts: 5,
        initialReconnectDelay: 1000,
        maxReconnectDelay: 30000,
        heartbeatInterval: 30000,
        maxDeltas: options.maxDeltas || 100,
        batchInterval: options.batchInterval || 100,
        ...options,
    }

    const streamUrl = ref(url)
    const isConnected = ref(false)
    const error = ref(null)
    const eventSource = ref(null)

    const deltas = ref([])
    const batch = reactive([])
    const batchTimer = ref(null)

    const totalReceived = ref(0)
    const lastUpdate = ref(null)

    const reconnectAttempts = ref(0)
    const reconnectTimer = ref(null)
    const heartbeatTimer = ref(null)

    const hasDeltas = computed(() => deltas.value.length > 0)
    const batchCount = computed(() => batch.length)

    function startStream(urlOverride = null) {
        const targetUrl = urlOverride || streamUrl.value

        if (eventSource.value) {
            eventSource.value.close()
        }

        eventSource.value = new EventSource(targetUrl)

        eventSource.value.onopen = () => {
            isConnected.value = true
            error.value = null
            reconnectAttempts.value = 0
        }

        eventSource.value.onmessage = (event) => {
            try {
                const data = JSON.parse(event.data)
                handleDelta(data)
            } catch (e) {
                error.value = 'Failed to parse SSE message: ' + e.message
            }
        }

        eventSource.value.onerror = (err) => {
            isConnected.value = false
            error.value = 'SSE connection error'
            console.error('SSE error:', err)
            attemptReconnect()
        }

        startHeartbeat()
        startBatchTimer()

        return eventSource.value
    }

    function handleDelta(data) {
        if (data.type === 'ui-delta-batch') {
            for (const delta of (data.deltas || [])) {
                addDelta(delta)
            }
        } else if (data.type === 'ui-delta') {
            addDelta(data)
        } else if (data.type === 'content') {
            return
        }

        totalReceived.value++
        lastUpdate.value = new Date().toISOString()
    }

    function addDelta(delta) {
        deltas.value.push(delta)
        batch.push(delta)

        if (deltas.value.length > config.maxDeltas) {
            deltas.value.shift()
        }

        if (batch.length >= 10) {
            flushBatch()
        }
    }

    function flushBatch() {
        if (batch.length === 0) return

        window.dispatchEvent(new CustomEvent('ui-delta-batch', {
            detail: { deltas: [...batch] }
        }))

        batch.length = 0
    }

    function startBatchTimer() {
        stopBatchTimer()
        batchTimer.value = setInterval(() => {
            flushBatch()
        }, config.batchInterval)
    }

    function stopBatchTimer() {
        if (batchTimer.value) {
            clearInterval(batchTimer.value)
            batchTimer.value = null
        }
    }

    function startHeartbeat() {
        stopHeartbeat()
        if (!isConnected.value) return

        heartbeatTimer.value = setInterval(() => {
            if (eventSource.value && eventSource.value.readyState === EventSource.OPEN) {
                eventSource.value.send(JSON.stringify({ type: 'ping' }))
            }
        }, config.heartbeatInterval)
    }

    function stopHeartbeat() {
        if (heartbeatTimer.value) {
            clearInterval(heartbeatTimer.value)
            heartbeatTimer.value = null
        }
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
            startStream()
        }, delay)
    }

    /**
     * Retry the SSE stream after a failure
     * Disconnects the current stream and reconnects to the same endpoint
     */
    function retry() {
        disconnect()
        startStream()
    }

    function disconnect() {
        stopBatchTimer()
        stopHeartbeat()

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

    onUnmounted(() => {
        disconnect()
    })

    return {
        streamUrl,
        isConnected,
        error,
        totalReceived,
        lastUpdate,
        deltas,
        batch,
        hasDeltas,
        batchCount,

        startStream,
        disconnect,
        flushBatch,
        attemptReconnect,
        retry,
    }
}
