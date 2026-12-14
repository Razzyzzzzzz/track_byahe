import { ref, onBeforeUnmount } from 'vue'

/** Keeps the screen on during a trip; re-acquires after the tab becomes visible again. */
export function useWakeLock() {
  const active = ref(false)
  const supported = 'wakeLock' in navigator
  let lock = null, wanted = false
  const acquire = async () => {
    if (!supported) return
    try {
      lock = await navigator.wakeLock.request('screen'); active.value = true
      lock.addEventListener('release', () => { active.value = false })
    } catch { active.value = false }
  }
  const onVis = () => { if (wanted && document.visibilityState === 'visible' && !active.value) acquire() }
  const request = async () => { wanted = true; document.addEventListener('visibilitychange', onVis); await acquire() }
  const release = async () => { wanted = false; document.removeEventListener('visibilitychange', onVis); try { await lock?.release() } catch { /* ignore */ } lock = null; active.value = false }
  onBeforeUnmount(release)
  return { active, supported, request, release }
}
