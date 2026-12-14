import { onMounted, onBeforeUnmount } from 'vue'
import { useVehicles } from '@/stores/vehicles'
import { api } from '@/api'
import { API_BASE } from '@/api/http'

/**
 * Realtime strategy: Server-Sent Events first; on any error fall back to 3-second polling,
 * and retry SSE every 30 s. Pauses while the tab is hidden (saves battery + server workers).
 */
export function useLiveVehicles() {
  const store = useVehicles()
  let es = null, poll = null, retry = null

  const stopPoll = () => { clearInterval(poll); poll = null }
  const stopSse = () => { if (es) { es.close(); es = null } }
  const pollOnce = async () => {
    try { store.set(await api.live()); if (store.mode !== 'sse') store.mode = 'polling' }
    catch { store.mode = 'offline' }
  }
  const startPoll = () => { if (poll) return; pollOnce(); poll = setInterval(pollOnce, 3000) }
  const startSse = () => {
    if (!('EventSource' in window)) return startPoll()
    stopSse()
    es = new EventSource(`${API_BASE}/stream/vehicles`)
    es.addEventListener('vehicles', (e) => { try { store.set(JSON.parse(e.data)); store.mode = 'sse'; stopPoll() } catch { /* ignore */ } })
    es.onopen = () => { if (store.mode === 'connecting') store.mode = 'sse' }
    es.onerror = () => {
      // EventSource auto-reconnects after the server's 25 s window; only fall back if it is truly closed or offline
      if (es && es.readyState === EventSource.CLOSED || !navigator.onLine) {
        stopSse(); startPoll()
        clearTimeout(retry); retry = setTimeout(() => { if (!document.hidden) startSse() }, 30000)
      }
    }
  }
  const start = () => { store.mode = 'connecting'; startSse(); setTimeout(() => { if (store.mode === 'connecting') startPoll() }, 4000) }
  const stop = () => { stopSse(); stopPoll(); clearTimeout(retry) }
  const onVis = () => (document.hidden ? stop() : start())
  const onOnline = () => { stop(); start() }
  const onOffline = () => { store.mode = 'offline' }

  onMounted(() => {
    start()
    document.addEventListener('visibilitychange', onVis)
    window.addEventListener('online', onOnline); window.addEventListener('offline', onOffline)
  })
  onBeforeUnmount(() => {
    stop()
    document.removeEventListener('visibilitychange', onVis)
    window.removeEventListener('online', onOnline); window.removeEventListener('offline', onOffline)
  })
  return { store }
}
