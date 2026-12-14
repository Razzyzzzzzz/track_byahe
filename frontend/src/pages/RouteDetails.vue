<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import LiveMap from '@/components/LiveMap.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import AnnouncementBanner from '@/components/AnnouncementBanner.vue'
import Icon from '@/components/Icon.vue'
import { useLiveVehicles } from '@/composables/useLiveVehicles'
import { useRoutes } from '@/stores/routes'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { api } from '@/api'
import { useI18n } from '@/i18n'
import { fareFor, peso, haversine } from '@/utils/format'

const props = defineProps({ id: String })
const { store } = useLiveVehicles()
const routes = useRoutes(), auth = useAuth(), ui = useUi(), router = useRouter(), { t } = useI18n()
const r = ref(null), fromIdx = ref(0), toIdx = ref(1), discount = ref(false), loading = ref(true)

onMounted(async () => {
  try { r.value = await routes.detail(props.id); toIdx.value = Math.max(1, r.value.stops.length - 1) }
  catch (e) { ui.err(e); router.replace('/find') } finally { loading.value = false }
})
const live = computed(() => store.items.filter((v) => String(v.route_id) === String(props.id)))
const polys = computed(() => (r.value ? [{ id: r.value.id, points: r.value.points, color: r.value.color, weight: 6 }] : []))
const stops = computed(() => (r.value?.stops || []).map((s) => ({ id: s.id, name: s.name, lat: +s.lat, lng: +s.lng, color: r.value.color })))
// distance along the polyline between two stops (snap to nearest vertex, sum segment lengths)
function along(lat, lng) {
  const pts = r.value.points; let best = 0, bd = Infinity
  pts.forEach((p, i) => { const d = haversine(lat, lng, p[0], p[1]); if (d < bd) { bd = d; best = i } })
  let sum = 0; for (let i = 1; i <= best; i++) sum += haversine(pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1]); return sum
}
const kmRide = computed(() => {
  if (!r.value) return 0; const a = r.value.stops[fromIdx.value], b = r.value.stops[toIdx.value]
  return a && b ? Math.abs(along(+b.lat, +b.lng) - along(+a.lat, +a.lng)) : 0
})
const fare = computed(() => (r.value ? fareFor(r.value, kmRide.value, discount.value, ui.config.base_km, ui.config.discount_percent) : 0))
async function fav() {
  if (!auth.user) return router.push({ name: 'login', query: { next: `/routes/${props.id}` } })
  try { await api.addFavorite({ route_id: +props.id }); ui.ok('Route saved.') } catch (e) { ui.err(e) }
}
</script>

<template>
  <div class="h-full flex flex-col" v-if="r">
    <div class="h-[36%] shrink-0 border-b-2 border-ink"><LiveMap :vehicles="live" :polylines="polys" :stops="stops" :fit="r.points" @stop-click="(s) => router.push(`/stops/${s.id}`)" /></div>
    <div class="flex-1 overflow-y-auto">
      <AnnouncementBanner :route-id="id" />
      <div class="page space-y-4">
        <div class="flex items-center gap-3"><RoutePlate :route="r" /><h1 class="text-xl flex-1 leading-tight">{{ r.name }}</h1><button class="btn-ghost" @click="fav" aria-label="Save route"><Icon name="star" /></button></div>
        <p class="muted">{{ r.length_km }} km · {{ r.stops.length }} stops · <b class="text-ink dark:text-white">{{ live.length }}</b> vehicle{{ live.length === 1 ? '' : 's' }} live · base {{ peso(r.base_fare) }} + {{ peso(r.per_km_fare) }}/km after {{ ui.config.base_km }} km</p>
        <section class="card space-y-3">
          <h2 class="text-lg">Fare estimator</h2>
          <div class="grid grid-cols-2 gap-3">
            <div><label class="label" for="a">{{ t('from') }}</label><select id="a" v-model.number="fromIdx" class="input"><option v-for="(s, i) in r.stops" :key="s.id" :value="i">{{ s.name }}</option></select></div>
            <div><label class="label" for="b">{{ t('to') }}</label><select id="b" v-model.number="toIdx" class="input"><option v-for="(s, i) in r.stops" :key="s.id" :value="i">{{ s.name }}</option></select></div>
          </div>
          <label class="flex items-center gap-2 font-semibold"><input type="checkbox" v-model="discount" class="w-5 h-5 accent-harbor" />{{ t('discount') }}</label>
          <p class="text-3xl font-extrabold">{{ peso(fare) }} <span class="text-base muted font-semibold">· {{ kmRide.toFixed(1) }} km</span></p>
        </section>
        <section><h2 class="text-lg mb-2">Stops</h2>
          <ol class="relative border-l-4 ml-2 space-y-1" :style="{ borderColor: r.color }"><li v-for="s in r.stops" :key="s.id"><router-link :to="`/stops/${s.id}`" class="flex items-center gap-3 pl-4 min-h-[48px] -ml-[10px]"><span class="w-4 h-4 rounded-full bg-white border-4 shrink-0" :style="{ borderColor: r.color }"></span><span class="flex-1"><b>{{ s.name }}</b><br /><span class="muted text-xs">{{ s.landmark }}</span></span><span class="muted">›</span></router-link></li></ol></section>
      </div>
    </div>
  </div>
  <div v-else class="page"><div class="skeleton h-40 mb-3"></div><div class="skeleton h-24"></div></div>
</template>
