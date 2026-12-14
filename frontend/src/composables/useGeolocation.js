import { ref, onBeforeUnmount } from 'vue'

/** Thin wrapper around geolocation with friendly error states. */
export function useGeolocation() {
  const pos = ref(null)          // { lat, lng, accuracy, speed(km/h), heading, ts }
  const error = ref('')          // '' | 'denied' | 'unavailable' | 'timeout' | 'unsupported'
  const watching = ref(false)
  let id = null

  const map = (p) => ({
    lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy,
    speed: p.coords.speed != null ? Math.max(0, p.coords.speed * 3.6) : null,
    heading: p.coords.heading != null && !Number.isNaN(p.coords.heading) ? p.coords.heading : null,
    ts: p.timestamp,
  })
  const onErr = (e) => { error.value = e.code === 1 ? 'denied' : e.code === 2 ? 'unavailable' : 'timeout' }

  const once = () => new Promise((resolve, reject) => {
    if (!navigator.geolocation) { error.value = 'unsupported'; return reject(new Error('Geolocation is not supported on this device.')) }
    navigator.geolocation.getCurrentPosition(
      (p) => { error.value = ''; pos.value = map(p); resolve(pos.value) },
      (e) => { onErr(e); reject(new Error(messages[error.value])) },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 10000 })
  })
  const watch = () => {
    if (!navigator.geolocation) { error.value = 'unsupported'; return }
    if (id != null) return
    watching.value = true
    id = navigator.geolocation.watchPosition((p) => { error.value = ''; pos.value = map(p) }, onErr, { enableHighAccuracy: true, maximumAge: 2000, timeout: 20000 })
  }
  const stop = () => { if (id != null) navigator.geolocation.clearWatch(id); id = null; watching.value = false }
  onBeforeUnmount(stop)
  return { pos, error, watching, once, watch, stop, messages }
}
export const messages = {
  denied: 'Location permission was denied. Allow location for this site in your browser settings.',
  unavailable: 'Your location is unavailable right now. Move to an open area and try again.',
  timeout: 'Getting your location took too long. Try again.',
  unsupported: 'This browser does not support location.',
}
