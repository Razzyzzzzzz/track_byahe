<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import LiveMap from '@/components/LiveMap.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import EmptyState from '@/components/EmptyState.vue'
import Icon from '@/components/Icon.vue'
import SeatBadge from '@/components/SeatBadge.vue'
import { api } from '@/api'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { useRoutes } from '@/stores/routes'
import { useGeolocation } from '@/composables/useGeolocation'
import { useI18n } from '@/i18n'
import { peso, fmtEta } from '@/utils/format'

const auth = useAuth(), ui = useUi(), routes = useRoutes(), route = useRoute(), geo = useGeolocation(), { t } = useI18n()
const from = ref(null), to = ref(null)             // { lat, lng, label }
const active = ref('from'), q = ref({ from: '', to: '' }), hits = ref([]), hitsFor = ref('')
const discount = ref(false), busy = ref(false), result = ref(null), history = ref([])
let timer

const pins = computed(() => [from.value && { key: 'f', ...from.value, label: 'A', color: '#0B6E6E' }, to.value && { key: 't', ...to.value, label: 'B', color: '#D7263D' }].filter(Boolean))
const fit = computed(() => pins.value.map((p) => [p.lat, p.lng]))

watch(q, (v) => {
  const k = active.value; const text = v[k]
  clearTimeout(timer)
  if (!text || text.length < 2 || (k === 'from' ? from.value?.label : to.value?.label) === text) { hits.value = []; return }
  timer = setTimeout(async () => { try { hits.value = await api.stops(text); hitsFor.value = k } catch { hits.value = [] } }, 250)
}, { deep: true })

function setPoint(k, p) { (k === 'from' ? (from.value = p) : (to.value = p)); q.value[k] = p.label; hits.value = []; result.value = null; if (k === 'from' && !to.value) active.value = 'to' }
const pickHit = (s) => setPoint(hitsFor.value, { lat: +s.lat, lng: +s.lng, label: `${s.name} (${s.route_code})` })
function onMapClick(ll) { setPoint(active.value, { lat: ll.lat, lng: ll.lng, label: `Pinned ${ll.lat.toFixed(4)}, ${ll.lng.toFixed(4)}` }) }
async function useMine() {
  try { const p = await geo.once(); setPoint('from', { lat: p.lat, lng: p.lng, label: 'My location' }) } catch (e) { ui.err(e) }
}
async function search() {
  if (!from.value || !to.value) return ui.err('Choose where you are and where you are going.')
  busy.value = true; result.value = null
  try { result.value = await api.routeFinder({ from_lat: from.value.lat, from_lng: from.value.lng, to_lat: to.value.lat, to_lng: to.value.lng, discount: discount.value, from_label: from.value.label, to_label: to.value.label }) }
  catch (e) { ui.err(e) } finally { busy.value = false }
}
const swap = () => { const a = from.value; from.value = to.value; to.value = a; q.value = { from: q.value.to, to: q.value.from }; result.value = null }
onMounted(async () => {
  routes.load()
  if (auth.user) api.searchHistory().then((h) => (history.value = h)).catch(() => {})
  const x = route.query
  if (x.fl) { from.value = { lat: +x.fl, lng: +x.fg, label: x.fn || 'Origin' }; to.value = { lat: +x.tl, lng: +x.tg, label: x.tn || 'Destination' }; q.value = { from: from.value.label, to: to.value.label }; search() }
})
const reuse = (h) => { setPoint('from', { lat: +h.from_lat, lng: +h.from_lng, label: h.from_label || 'Origin' }); setPoint('to', { lat: +h.to_lat, lng: +h.to_lng, label: h.to_label || 'Destination' }); search() }
</script>

<template>
  <div class="h-full flex flex-col">
    <div class="h-[34%] shrink-0 relative border-b-2 border-ink">
      <LiveMap :pins="pins" :fit="fit" @map-click="onMapClick" />
      <p class="absolute bottom-2 left-2 z-[1000] chip bg-white dark:bg-night2 !min-h-[30px] text-xs">{{ t('tap_map') }}: {{ active === 'from' ? t('from') : t('to') }}</p>
    </div>
    <div class="flex-1 overflow-y-auto">
      <div class="page space-y-3">
        <div class="relative">
          <label class="label" for="from">{{ t('from') }}</label>
          <div class="flex gap-2">
            <input id="from" v-model="q.from" class="input" :placeholder="t('search_places')" @focus="active = 'from'" autocomplete="off" />
            <button class="btn-ghost !px-3" @click="useMine" :aria-label="t('use_my_location')"><Icon name="locate" /></button>
          </div>
        </div>
        <div class="relative">
          <label class="label" for="to">{{ t('to') }}</label>
          <div class="flex gap-2"><input id="to" v-model="q.to" class="input" :placeholder="t('search_places')" @focus="active = 'to'" autocomplete="off" /><button class="btn-ghost !px-3" @click="swap" aria-label="Swap">⇅</button></div>
        </div>
        <ul v-if="hits.length" class="card !p-1 max-h-48 overflow-y-auto" role="listbox">
          <li v-for="s in hits" :key="s.id"><button class="w-full text-left px-3 py-2.5 rounded-lg hover:bg-ink/5 dark:hover:bg-white/10 flex items-center gap-2" @click="pickHit(s)"><RoutePlate :code="s.route_code" :color="s.route_color" small /><span><b>{{ s.name }}</b><br /><span class="muted text-xs">{{ s.landmark }}</span></span></button></li>
        </ul>
        <label class="flex items-center gap-2 font-semibold min-h-[44px]"><input type="checkbox" v-model="discount" class="w-5 h-5 accent-harbor" />{{ t('discount') }}</label>
        <button class="btn-primary w-full" :disabled="busy" @click="search"><Icon name="search" :size="18" />{{ busy ? '…' : t('find') }}</button>

        <section v-if="result">
          <EmptyState v-if="!result.covered" icon="alert" title="No route for this trip yet" text="You may be outside the covered area. Try a point closer to a stop." />
          <ul v-else class="space-y-3">
            <li v-for="r in result.routes" :key="r.route.id" class="card space-y-3">
              <div class="flex items-center gap-2"><RoutePlate :code="r.route.code" :color="r.route.color" /><b class="flex-1 leading-tight">{{ r.route.name }}</b><b class="text-2xl">{{ peso(r.fare.applied) }}</b></div>
              <p class="text-sm"><b>Board:</b> {{ r.boarding_stop.name }} <span class="muted">· {{ r.walk_to_boarding_m }} m walk</span><br /><b>Get off:</b> {{ r.alighting_stop.name }} <span class="muted">· {{ r.walk_from_alighting_m }} m walk</span></p>
              <div class="grid grid-cols-3 text-center gap-2">
                <div class="rounded-xl bg-ink/5 dark:bg-white/5 py-2"><p class="muted text-xs">{{ t('wait') }}</p><p class="font-extrabold">{{ r.estimated_wait_sec != null ? fmtEta(r.estimated_wait_sec) : '—' }}</p></div>
                <div class="rounded-xl bg-ink/5 dark:bg-white/5 py-2"><p class="muted text-xs">{{ t('ride') }}</p><p class="font-extrabold">~{{ r.estimated_travel_min }} min</p></div>
                <div class="rounded-xl bg-ink/5 dark:bg-white/5 py-2"><p class="muted text-xs">Distance</p><p class="font-extrabold">{{ r.ride_km }} km</p></div>
              </div>
              <p v-if="r.next_vehicle" class="text-sm flex items-center gap-2">Next: <b>{{ r.next_vehicle.plate_no }}</b><SeatBadge :status="r.next_vehicle.seat_status" /></p>
              <p v-else class="text-sm text-signal font-semibold">{{ t('no_vehicles') }}<span v-if="r.last_passed_minutes != null"> — {{ t('last_passed', { n: r.last_passed_minutes }) }}</span></p>
              <div class="flex gap-2"><router-link :to="`/stops/${r.boarding_stop.id}`" class="btn-dark flex-1">{{ t('arrivals') }}</router-link><router-link :to="`/routes/${r.route.id}`" class="btn-ghost flex-1">{{ t('route') }}</router-link></div>
              <p class="muted text-xs">Regular {{ peso(r.fare.regular) }} · Discounted {{ peso(r.fare.discounted) }}</p>
            </li>
          </ul>
        </section>

        <section v-if="history.length && !result"><h2 class="text-lg mb-2">Recent searches</h2>
          <div class="flex flex-wrap gap-2"><button v-for="h in history.slice(0, 6)" :key="h.id" class="chip" @click="reuse(h)">{{ h.from_label || 'Origin' }} → {{ h.to_label || 'Destination' }}</button></div></section>
        <section v-if="!result"><h2 class="text-lg mb-2">All routes</h2>
          <ul class="space-y-2"><li v-for="r in routes.list" :key="r.id"><router-link :to="`/routes/${r.id}`" class="card flex items-center gap-3 !py-3"><RoutePlate :route="r" /><span class="flex-1 font-semibold leading-tight">{{ r.name }}<br /><span class="muted text-xs">{{ r.length_km }} km · {{ r.stop_count }} stops · {{ r.active_vehicles }} live</span></span></router-link></li></ul></section>
      </div>
    </div>
  </div>
</template>
