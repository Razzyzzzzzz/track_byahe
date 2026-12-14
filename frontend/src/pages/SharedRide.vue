<script setup>
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { useRoute } from 'vue-router'
import LiveMap from '@/components/LiveMap.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import SeatBadge from '@/components/SeatBadge.vue'
import { api } from '@/api'
import { timeAgo, fmtDateTime } from '@/utils/format'

const token = useRoute().params.token
const data = ref(null), error = ref(''), now = ref(Date.now()), got = ref(Date.now())
let t1, t2
async function load() {
  try { data.value = await api.share(token); got.value = Date.now(); error.value = '' }
  catch (e) { error.value = e.status === 410 ? 'This share link has expired.' : e.status === 404 ? 'This share link does not exist.' : e.message; if (e.status === 410 || e.status === 404) clearInterval(t1) }
}
onMounted(() => { load(); t1 = setInterval(load, 4000); t2 = setInterval(() => (now.value = Date.now()), 1000) })
onBeforeUnmount(() => { clearInterval(t1); clearInterval(t2) })
const v = computed(() => data.value?.vehicle)
const age = computed(() => (v.value ? v.value.age_sec + (now.value - got.value) / 1000 : 0))
const polys = computed(() => (data.value?.route ? [{ id: 1, points: data.value.route.points, color: data.value.route.color, weight: 6 }] : []))
const fit = computed(() => (v.value ? [[v.value.lat, v.value.lng]] : data.value?.route?.points || []))
</script>
<template>
  <div class="h-dvh flex flex-col">
    <header class="bg-enamel border-b-2 border-ink px-4 h-14 flex items-center gap-2 safe-t"><img src="/icon.svg" class="w-8 h-8 rounded-lg border-2 border-ink" alt="" /><b class="text-lg">BiyaheTrack · Shared ride</b></header>
    <div v-if="error" class="flex-1 grid place-items-center p-6 text-center"><div><p class="text-xl font-extrabold">{{ error }}</p><router-link to="/map" class="btn-primary mt-4">Open live map</router-link></div></div>
    <template v-else-if="data">
      <div class="flex-1 min-h-0"><LiveMap :vehicles="v ? [v] : []" :polylines="polys" :fit="fit" :selected-id="v?.trip_id" /></div>
      <div class="card rounded-b-none safe-b space-y-2">
        <template v-if="v"><div class="flex items-center gap-2"><RoutePlate :code="v.route_code" :color="v.route_color" /><b class="text-lg flex-1">{{ v.plate_no }}</b><SeatBadge :status="v.seat_status" /></div>
          <p class="text-sm">{{ Math.round(v.speed) }} km/h · updated <b :class="age > 30 && 'text-signal'">{{ timeAgo(age) }}</b></p></template>
        <p v-else class="font-bold">{{ data.trip_status === 'completed' ? 'This trip has ended.' : 'Waiting for the vehicle’s location…' }}</p>
        <p class="muted text-xs">Link expires {{ fmtDateTime(data.expires_at) }}.</p>
      </div>
    </template>
    <div v-else class="p-4"><div class="skeleton h-64"></div></div>
  </div>
</template>
