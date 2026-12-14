<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'
import { useRouter } from 'vue-router'
import LiveMap from '@/components/LiveMap.vue'
import BottomSheet from '@/components/BottomSheet.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import SeatBadge from '@/components/SeatBadge.vue'
import Icon from '@/components/Icon.vue'
import { useLiveVehicles } from '@/composables/useLiveVehicles'
import { useGeolocation } from '@/composables/useGeolocation'
import { useRoutes } from '@/stores/routes'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { api } from '@/api'
import { useI18n } from '@/i18n'
import { TYPES, TYPE_GLYPH } from '@/utils/vehicle'
import { timeAgo } from '@/utils/format'

const { store } = useLiveVehicles()
const routes = useRoutes(), auth = useAuth(), ui = useUi(), router = useRouter(), { t } = useI18n()
const geo = useGeolocation()
const mapRef = ref(null), sel = ref(null), open = ref(false), now = ref(Date.now())
const polys = ref([]), stops = ref([])
let tick

onMounted(async () => {
  tick = setInterval(() => (now.value = Date.now()), 1000)
  await routes.load()
  const all = await Promise.all(routes.list.map((r) => routes.detail(r.id).catch(() => null)))
  const ok = all.filter(Boolean)
  polys.value = ok.map((r) => ({ id: r.id, points: r.points, color: r.color, weight: 4 }))
  stops.value = ok.flatMap((r) => r.stops.map((s) => ({ id: s.id, name: `${s.name} (${r.code})`, lat: +s.lat, lng: +s.lng, color: r.color, route_id: r.id })))
})
onBeforeUnmount(() => clearInterval(tick))

const list = computed(() => store.filtered)
const selected = computed(() => (sel.value ? store.items.find((v) => v.trip_id === sel.value) : null))
const age = computed(() => (selected.value ? selected.value.age_sec + Math.max(0, (now.value - store.lastUpdate) / 1000) : 0))
const mode = computed(() => ({ sse: t('connected_sse'), polling: t('connected_poll'), connecting: t('connecting'), offline: t('offline') })[store.mode])
const selRoute = computed(() => (selected.value ? polys.value.map((p) => (p.id === selected.value.route_id ? { ...p, weight: 7 } : { ...p, weight: 3 })) : polys.value))

function pick(v) { sel.value = v.trip_id; open.value = true }
async function locate() {
  try { const p = await geo.once(); mapRef.value?.flyTo(p.lat, p.lng, 16) } catch (e) { ui.err(e) }
}
async function share() {
  if (!auth.user) return router.push({ name: 'login', query: { next: '/map' } })
  try {
    const d = await api.shareRide(selected.value.trip_id)
    const url = `${location.origin}${d.path}`
    if (navigator.share) await navigator.share({ title: 'Track my ride', text: 'Follow my ride live on BiyaheTrack', url }).catch(() => {})
    else { await navigator.clipboard?.writeText(url); ui.ok('Link copied. It works for 2 hours.') }
  } catch (e) { ui.err(e) }
}
async function saveRoute() {
  if (!auth.user) return router.push({ name: 'login', query: { next: '/map' } })
  try { await api.addFavorite({ route_id: selected.value.route_id }); ui.ok('Route saved to favorites.') } catch (e) { ui.err(e) }
}
</script>

<template>
  <div class="absolute inset-0">
    <LiveMap ref="mapRef" :vehicles="list" :polylines="selRoute" :stops="stops" :me="geo.pos.value" :selected-id="sel" @select="pick" />
    <div class="absolute top-2 inset-x-2 z-[1000] flex gap-2 overflow-x-auto pb-1 pr-12">
      <button class="chip bg-white dark:bg-night2" :class="store.filters.only_available && 'chip-on'" @click="store.filters.only_available = !store.filters.only_available">{{ t('only_seats') }}</button>
      <button v-for="x in TYPES" :key="x" class="chip bg-white dark:bg-night2" :class="store.filters.type === x && 'chip-on'" @click="store.filters.type = store.filters.type === x ? '' : x">{{ TYPE_GLYPH[x] }} {{ t(x) }}</button>
      <select v-model="store.filters.route_id" class="chip bg-white dark:bg-night2" :aria-label="t('route')"><option value="">{{ t('all') }} {{ t('routes').toLowerCase() }}</option><option v-for="r in routes.list" :key="r.id" :value="r.id">{{ r.code }}</option></select>
    </div>
    <div class="absolute left-2 bottom-2 z-[1000] chip bg-white dark:bg-night2 gap-2 !min-h-[32px]" :class="!open && 'md:bottom-2'" role="status">
      <span class="w-2.5 h-2.5 rounded-full" :class="store.mode === 'sse' ? 'bg-green-500' : store.mode === 'polling' ? 'bg-enamel' : store.mode === 'offline' ? 'bg-signal' : 'bg-ink/30 animate-pulse'"></span>{{ mode }} · {{ list.length }}
    </div>
    <button class="absolute right-3 bottom-4 z-[1000] w-12 h-12 rounded-full bg-white dark:bg-night2 border border-ink/20 shadow-lg grid place-items-center" :class="open && 'hidden md:grid'" @click="locate" :aria-label="t('use_my_location')"><Icon name="locate" /></button>
    <div v-if="!list.length && store.mode !== 'connecting'" class="absolute inset-x-6 top-16 z-[1000] card text-center shadow-lg">
      <p class="font-extrabold">{{ t('no_vehicles') }}</p><p class="muted text-sm">Drivers appear here the moment they start a trip.</p>
    </div>

    <BottomSheet v-model="open" :title="selected ? selected.plate_no : ''">
      <template v-if="selected">
        <div class="flex items-center gap-2 mb-3"><RoutePlate :code="selected.route_code" :color="selected.route_color" /><span class="font-semibold">{{ selected.route_name }}</span></div>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
          <div><dt class="muted">{{ t('seats') }}</dt><dd class="mt-1"><SeatBadge :status="selected.seat_status" /></dd></div>
          <div><dt class="muted">{{ t('speed') }}</dt><dd class="font-bold text-lg">{{ Math.round(selected.speed) }} km/h</dd></div>
          <div><dt class="muted">Driver</dt><dd class="font-bold">{{ selected.driver_name }} <span v-if="selected.rating" class="text-enamel">★ {{ selected.rating }}</span></dd></div>
          <div><dt class="muted">{{ t('updated') }}</dt><dd class="font-bold" :class="age > 30 && 'text-signal'">{{ timeAgo(age) }}</dd></div>
          <div><dt class="muted">{{ t('type') }}</dt><dd class="font-bold">{{ TYPE_GLYPH[selected.type] }} {{ t(selected.type) }} · {{ selected.capacity }}</dd></div>
        </dl>
        <div class="flex flex-wrap gap-2 mt-4">
          <button class="btn-dark flex-1" @click="share"><Icon name="share" :size="18" />{{ t('share_ride') }}</button>
          <button class="btn-ghost" @click="saveRoute" aria-label="Save route"><Icon name="star" :size="18" /></button>
          <router-link :to="`/routes/${selected.route_id}`" class="btn-ghost">{{ t('route') }}</router-link>
        </div>
      </template>
    </BottomSheet>
  </div>
</template>
