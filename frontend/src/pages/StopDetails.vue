<script setup>
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { useRouter } from 'vue-router'
import LiveMap from '@/components/LiveMap.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import SeatBadge from '@/components/SeatBadge.vue'
import EmptyState from '@/components/EmptyState.vue'
import Icon from '@/components/Icon.vue'
import { api } from '@/api'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { useI18n } from '@/i18n'
import { fmtEta } from '@/utils/format'
import { TYPE_GLYPH } from '@/utils/vehicle'

const props = defineProps({ id: String })
const auth = useAuth(), ui = useUi(), router = useRouter(), { t } = useI18n()
const stop = ref(null), data = ref(null), loading = ref(true), alertMin = ref(5), vehicles = ref([])
let timer
async function load() {
  try {
    data.value = await api.arrivals(props.id)
    const live = await api.live(); vehicles.value = stop.value ? live.filter((v) => v.route_id === stop.value.route_id) : []
  } catch (e) { /* keep last data */ } finally { loading.value = false }
}
onMounted(async () => {
  try { stop.value = await api.stop(props.id) } catch (e) { ui.err(e); return router.replace('/find') }
  await load(); timer = setInterval(load, 5000)
})
onBeforeUnmount(() => clearInterval(timer))
const pin = computed(() => (stop.value ? [{ key: 's', lat: +stop.value.lat, lng: +stop.value.lng, label: '●', color: stop.value.route_color }] : []))
async function fav(withAlert) {
  if (!auth.user) return router.push({ name: 'login', query: { next: `/stops/${props.id}` } })
  try {
    if (withAlert && 'Notification' in window && Notification.permission === 'default') await Notification.requestPermission()
    await api.addFavorite({ stop_id: +props.id, alert_minutes: withAlert ? alertMin.value : null })
    ui.ok(withAlert ? `We'll alert you when a vehicle is ${alertMin.value} min away.` : 'Stop saved.')
  } catch (e) { ui.err(e) }
}
</script>

<template>
  <div v-if="stop">
    <div class="h-48 border-b-2 border-ink"><LiveMap :pins="pin" :vehicles="vehicles" :fit="[[+stop.lat, +stop.lng]]" /></div>
    <div class="page space-y-4">
      <div class="flex items-center gap-3"><RoutePlate :code="stop.route_code" :color="stop.route_color" /><div class="flex-1"><h1 class="text-xl leading-tight">{{ stop.name }}</h1><p class="muted text-sm">{{ stop.landmark }}</p></div></div>
      <h2 class="text-lg">{{ t('arrivals') }}</h2>
      <div v-if="loading" class="space-y-2"><div class="skeleton h-16"></div><div class="skeleton h-16"></div></div>
      <ul v-else-if="data?.arrivals.length" class="space-y-2">
        <li v-for="(a, i) in data.arrivals" :key="a.trip_id" class="card flex items-center gap-3 !py-3">
          <span class="text-3xl" aria-hidden="true">{{ TYPE_GLYPH[a.type] }}</span>
          <div class="flex-1"><p class="font-extrabold">{{ a.plate_no }}</p><SeatBadge :status="a.seat_status" /> <span class="muted text-xs ml-1">{{ a.distance_km }} km · {{ Math.round(a.speed_kmh) }} km/h</span></div>
          <p class="text-2xl font-extrabold" :class="i === 0 && 'text-harbor dark:text-enamel'">{{ fmtEta(a.eta_seconds) }}</p>
        </li>
      </ul>
      <EmptyState v-else icon="clock" :title="t('no_vehicles')" :text="data?.last_passed_minutes != null ? t('last_passed', { n: data.last_passed_minutes }) : 'Check back soon — vehicles show up as drivers start their trips.'" />
      <section class="card space-y-3">
        <h2 class="text-lg">Alert me</h2>
        <div class="flex items-center gap-2"><label for="am" class="font-semibold">Notify me when a vehicle is</label>
          <select id="am" v-model.number="alertMin" class="input !w-24"><option :value="3">3</option><option :value="5">5</option><option :value="10">10</option><option :value="15">15</option></select><span class="font-semibold">min away</span></div>
        <div class="flex gap-2"><button class="btn-primary flex-1" @click="fav(true)"><Icon name="bell" :size="18" />Turn on alert</button><button class="btn-ghost" @click="fav(false)" aria-label="Save stop"><Icon name="star" :size="18" /></button></div>
        <p class="muted text-xs">Alerts show in the bell menu and, if you allow it, as browser notifications while BiyaheTrack is open.</p>
      </section>
    </div>
  </div>
  <div v-else class="page"><div class="skeleton h-40"></div></div>
</template>
