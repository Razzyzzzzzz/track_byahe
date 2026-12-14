<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { api } from '@/api'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { useGeolocation } from '@/composables/useGeolocation'
import { useWakeLock } from '@/composables/useWakeLock'
import { useOfflineQueue } from '@/composables/useOfflineQueue'
import { useI18n } from '@/i18n'
import RoutePlate from '@/components/RoutePlate.vue'
import Icon from '@/components/Icon.vue'
import EmptyState from '@/components/EmptyState.vue'
import { SEAT_COLOR, SEATS, TYPE_GLYPH } from '@/utils/vehicle'
import { timeAgo } from '@/utils/format'

const auth = useAuth(), ui = useUi(), { t } = useI18n()
const geo = useGeolocation(), wake = useWakeLock(), queue = useOfflineQueue()
const loading = ref(true), data = ref({ vehicles: [], routes: [] }), trip = ref(null)
const vehicleId = ref(''), routeId = ref(''), busy = ref(false), summary = ref(null)
const online = ref(navigator.onLine), lastSent = ref(0), now = ref(Date.now()), sentTotal = ref(0)
let sampler, clock, flushing = false, sosTimer, sosStart = 0
const sosProgress = ref(0)

async function load() {
  try {
    data.value = await api.driverVehicles()
    if (data.value.active_trip) { trip.value = data.value.active_trip; beginTracking() }
    vehicleId.value = data.value.vehicles.find((v) => v.status === 'verified')?.id || ''
    routeId.value = data.value.routes[0]?.id || ''
  } catch (e) { ui.err(e) } finally { loading.value = false }
}
const setOn = () => { online.value = true; flush() }, setOff = () => { online.value = false }
onMounted(() => { load(); queue.refresh(); clock = setInterval(() => (now.value = Date.now()), 1000); window.addEventListener('online', setOn); window.addEventListener('offline', setOff) })
onBeforeUnmount(() => { clearInterval(sampler); clearInterval(clock); clearInterval(sosTimer); window.removeEventListener('online', setOn); window.removeEventListener('offline', setOff) })

function beginTracking() {
  geo.watch(); wake.request()
  clearInterval(sampler)
  sampler = setInterval(sample, Math.max(2, ui.config.location_interval_sec) * 1000)
}
async function sample() {
  const p = geo.pos.value
  if (!p || !trip.value) return
  await queue.push({ lat: p.lat, lng: p.lng, speed: p.speed ?? 0, heading: p.heading, accuracy: p.accuracy, recorded_at: p.ts })
  flush()
}
async function flush() {
  if (flushing || !navigator.onLine || !trip.value) return
  flushing = true
  try {
    for (let i = 0; i < 20; i++) {                         // drain up to 3000 queued points per pass
      const rows = await queue.all(150)
      if (!rows.length) break
      await api.sendLocation(rows.map(({ id, ...p }) => p))
      await queue.remove(rows.map((r) => r.id)); lastSent.value = Date.now(); sentTotal.value += rows.length
    }
  } catch (e) {
    if (e.status === 409) { ui.err('Your trip is no longer active.'); trip.value = null; stopTracking() }   // trip ended elsewhere
  } finally { flushing = false }
}
function stopTracking() { clearInterval(sampler); geo.stop(); wake.release() }

async function start() {
  busy.value = true
  try {
    const d = await api.startTrip({ vehicle_id: +vehicleId.value, route_id: +routeId.value })
    trip.value = d.trip; await queue.clear(); sentTotal.value = 0; beginTracking(); ui.ok('Trip started. Drive safe!')
  } catch (e) { ui.err(e) } finally { busy.value = false }
}
async function seat(s) {
  const prev = trip.value.seat_status; trip.value.seat_status = s
  try { await api.setSeats(trip.value.id, s) } catch (e) { trip.value.seat_status = prev; ui.err(e) }
}
async function end() {
  if (!confirm('End this trip?')) return
  busy.value = true
  try { await flush(); const d = await api.endTrip(); stopTracking(); trip.value = null; summary.value = d; await queue.clear() } catch (e) { ui.err(e) } finally { busy.value = false }
}
function sosDown() {
  sosStart = Date.now(); sosProgress.value = 0
  clearInterval(sosTimer)
  sosTimer = setInterval(async () => {
    sosProgress.value = Math.min(100, ((Date.now() - sosStart) / 1500) * 100)
    if (sosProgress.value >= 100) { clearInterval(sosTimer); sosProgress.value = 0; await sendSos() }
  }, 50)
}
function sosUp() { clearInterval(sosTimer); sosProgress.value = 0 }
async function sendSos() {
  try {
    const p = geo.pos.value || (await geo.once())
    await api.sos({ lat: p.lat, lng: p.lng }); ui.ok('SOS sent to admin and your cooperative.'); navigator.vibrate?.(300)
  } catch (e) { ui.err(e) }
}

const acc = computed(() => { const a = geo.pos.value?.accuracy; return a == null ? { l: 'Searching…', c: 'bg-ink/30' } : a <= 20 ? { l: `Good (±${Math.round(a)} m)`, c: 'bg-green-500' } : a <= 60 ? { l: `Fair (±${Math.round(a)} m)`, c: 'bg-enamel' } : { l: `Poor (±${Math.round(a)} m)`, c: 'bg-signal' } })
const gpsMsg = computed(() => ({ denied: 'Location is blocked. Allow it in browser settings, then reload.', unavailable: 'No GPS signal. Move to an open area.', timeout: 'GPS is slow to respond…', unsupported: 'This device has no GPS support.' })[geo.error.value] || '')
const startedAgo = computed(() => (trip.value ? Math.max(0, (now.value - new Date(trip.value.started_at.replace(' ', 'T')).getTime()) / 1000) : 0))
const verified = computed(() => data.value.vehicles.filter((v) => v.status === 'verified'))
watch(() => ui.config.location_interval_sec, () => { if (trip.value) beginTracking() })
</script>

<template>
  <div class="page space-y-4">
    <h1 class="text-2xl">{{ t('drive') }}</h1>
    <div v-if="auth.pendingDriver" class="card border-2 border-enamel"><p class="font-bold">{{ t('approval_pending') }}</p><p class="muted text-sm mt-1">You'll get a notification once an admin approves you and verifies your plate.</p></div>
    <div v-else-if="loading" class="skeleton h-40"></div>

    <template v-else-if="!trip">
      <EmptyState v-if="!verified.length" icon="alert" title="No verified vehicle yet" text="Ask your admin or cooperative to verify your plate number." />
      <form v-else class="card space-y-4" @submit.prevent="start">
        <div><label class="label" for="v">Vehicle</label><select id="v" v-model="vehicleId" class="input"><option v-for="v in verified" :key="v.id" :value="v.id">{{ TYPE_GLYPH[v.type] }} {{ v.plate_no }}</option></select></div>
        <div><label class="label" for="r">Route</label><select id="r" v-model="routeId" class="input"><option v-for="r in data.routes" :key="r.id" :value="r.id">{{ r.code }} — {{ r.name }}</option></select></div>
        <button class="btn-primary w-full !min-h-[64px] text-xl" :disabled="busy || !vehicleId || !routeId"><Icon name="play" />{{ t('start_trip') }}</button>
        <p class="muted text-sm">We'll ask for GPS access and keep your screen awake while the trip is running.</p>
      </form>
    </template>

    <template v-else>
      <div class="card flex items-center gap-3"><RoutePlate :route="data.routes.find((r) => r.id === trip.route_id)" /><div class="flex-1"><p class="font-extrabold">On trip · {{ timeAgo(startedAgo).replace(' ago', '') }}</p><p class="muted text-sm">{{ data.vehicles.find((v) => v.id === trip.vehicle_id)?.plate_no }}</p></div></div>

      <div class="grid grid-cols-2 gap-2 text-sm font-semibold" aria-label="Status">
        <div class="card !p-3 flex items-center gap-2"><span class="w-3 h-3 rounded-full" :class="acc.c"></span>GPS {{ acc.l }}</div>
        <div class="card !p-3 flex items-center gap-2"><span class="w-3 h-3 rounded-full" :class="online ? 'bg-green-500' : 'bg-signal'"></span>{{ online ? 'Online' : 'Offline' }}</div>
        <div class="card !p-3">Queued: <b>{{ queue.size.value }}</b></div>
        <div class="card !p-3">Last sent: <b>{{ lastSent ? timeAgo((now - lastSent) / 1000) : '—' }}</b></div>
      </div>
      <p v-if="gpsMsg" class="rounded-xl bg-signal/10 text-signal font-semibold px-3 py-2" role="alert">{{ gpsMsg }}</p>
      <p v-else-if="geo.pos.value?.accuracy > 200" class="rounded-xl bg-enamel/30 font-semibold px-3 py-2">GPS accuracy is too low — points are ignored until it improves.</p>
      <p v-if="!wake.active.value && wake.supported" class="muted text-xs">Screen may sleep: keep this page open for best tracking.</p>

      <section aria-label="Seat status"><h2 class="text-lg mb-2">{{ t('seats') }}</h2>
        <div class="grid grid-cols-3 gap-2">
          <button v-for="s in SEATS" :key="s" class="rounded-2xl border-4 min-h-[96px] font-extrabold text-lg flex flex-col items-center justify-center gap-1 transition active:scale-95"
            :class="trip.seat_status === s ? 'text-white border-ink' : 'bg-white dark:bg-night2 border-ink/15 dark:border-white/15'" :style="trip.seat_status === s ? { background: SEAT_COLOR[s] } : {}" :aria-pressed="trip.seat_status === s" @click="seat(s)">
            <span class="w-5 h-5 rounded-full border-2 border-white" :style="{ background: SEAT_COLOR[s] }"></span>{{ t(s) }}</button>
        </div></section>

      <div class="grid grid-cols-5 gap-2">
        <button class="col-span-3 btn-dark !min-h-[64px] text-lg" :disabled="busy" @click="end">{{ t('end_trip') }}</button>
        <button class="col-span-2 btn-danger !min-h-[64px] relative overflow-hidden select-none touch-none" @pointerdown.prevent="sosDown" @pointerup="sosUp" @pointerleave="sosUp" @pointercancel="sosUp" :aria-label="t('hold_sos')">
          <span class="absolute inset-y-0 left-0 bg-black/30" :style="{ width: sosProgress + '%' }"></span><span class="relative flex flex-col items-center leading-tight"><Icon name="alert" /><b>{{ t('sos') }}</b></span></button>
      </div>
      <p class="muted text-xs text-center">{{ t('hold_sos') }} (1.5 s)</p>
    </template>

    <div v-if="summary" class="fixed inset-0 z-[2000] bg-black/60 grid place-items-center p-4" role="dialog" aria-label="Trip summary">
      <div class="card w-full max-w-sm space-y-3"><h2 class="text-2xl">Trip complete</h2>
        <dl class="grid grid-cols-2 gap-3"><div><dt class="muted text-sm">Duration</dt><dd class="text-2xl font-extrabold">{{ summary.trip.minutes }} min</dd></div><div><dt class="muted text-sm">Distance</dt><dd class="text-2xl font-extrabold">{{ Number(summary.trip.distance_km).toFixed(1) }} km</dd></div>
          <div class="col-span-2"><dt class="muted text-sm">Ratings received</dt><dd class="text-2xl font-extrabold">{{ summary.ratings_count ? `${summary.ratings_avg} ★ (${summary.ratings_count})` : 'None yet' }}</dd></div></dl>
        <button class="btn-primary w-full" @click="summary = null; load()">Done</button></div>
    </div>
  </div>
</template>
