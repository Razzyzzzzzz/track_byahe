<script setup>
import { ref, onMounted, onBeforeUnmount, computed, watch } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import LiveMap from '@/components/LiveMap.vue'
import { fmtDateTime, download } from '@/utils/format'
const ui = useUi()
const data = ref({ items: [], total: 0 }), page = ref(1), rp = ref(null), idx = ref(0), playing = ref(false), speed = ref(4)
let timer
const load = async () => { try { data.value = await api.admin.trips({ page: page.value }) } catch (e) { ui.err(e) } }
onMounted(load); watch(page, load)
onBeforeUnmount(() => clearInterval(timer))
async function replay(t) { try { stop(); rp.value = await api.admin.replay(t.id); idx.value = 0; if (!rp.value.points.length) ui.err('This trip has no GPS history (it may have been cleaned up).') } catch (e) { ui.err(e) } }
function play() { if (!rp.value?.points.length) return; playing.value = true; clearInterval(timer); timer = setInterval(() => { if (idx.value >= rp.value.points.length - 1) return stop(); idx.value++ }, 1000 / speed.value) }
function stop() { playing.value = false; clearInterval(timer) }
watch(speed, () => { if (playing.value) play() })
const cur = computed(() => rp.value?.points[idx.value])
const veh = computed(() => (cur.value ? [{ trip_id: rp.value.trip.id, lat: cur.value.lat, lng: cur.value.lng, heading: cur.value.heading, speed: cur.value.speed, type: rp.value.trip.type, route_color: rp.value.trip.route_color, seat_status: 'few', conn: 'moving' }] : []))
const path = computed(() => (rp.value ? [{ id: 'p', points: rp.value.points.slice(0, idx.value + 1).map((p) => [p.lat, p.lng]), color: '#D7263D', weight: 4 }, { id: 'r', points: rp.value.route.points, color: rp.value.route.color, weight: 3, dashed: true }] : []))
const fit = computed(() => rp.value?.route.points || [])
async function exp() { try { download(await api.admin.exportFile({ type: 'trips', format: 'csv' }), 'trips.csv') } catch (e) { ui.err(e) } }
</script>
<template>
  <div class="grid lg:grid-cols-2 gap-4">
    <section class="card overflow-x-auto"><div class="flex items-center mb-2"><h2 class="text-lg flex-1">Trip history</h2><button class="btn-ghost !min-h-[34px]" @click="exp">CSV</button></div>
      <table class="tbl w-full text-sm"><thead><tr><th>#</th><th>Route</th><th>Plate</th><th>Driver</th><th>Started</th><th>km</th><th></th></tr></thead><tbody>
        <tr v-for="t in data.items" :key="t.id"><td>{{ t.id }}</td><td>{{ t.route_code }}</td><td>{{ t.plate_no }}</td><td>{{ t.driver_name }}</td><td>{{ fmtDateTime(t.started_at) }}</td><td>{{ (+t.distance_km).toFixed(1) }}</td><td><button class="btn-primary !min-h-[32px]" @click="replay(t)">Replay</button></td></tr></tbody></table>
      <div class="flex items-center gap-2 mt-2"><button class="btn-ghost !min-h-[34px]" :disabled="page === 1" @click="page--">Prev</button><span class="muted text-sm">Page {{ page }} · {{ data.total }} trips</span><button class="btn-ghost !min-h-[34px]" :disabled="page * 25 >= data.total" @click="page++">Next</button></div></section>
    <section class="card !p-0 overflow-hidden lg:sticky lg:top-4 self-start"><div class="h-[360px]"><LiveMap :vehicles="veh" :polylines="path" :fit="fit" /></div>
      <div class="p-3 space-y-2"><template v-if="rp?.points.length"><p class="font-bold">Trip #{{ rp.trip.id }} · {{ rp.trip.route_code }} · {{ rp.trip.plate_no }}</p>
        <input type="range" class="w-full" min="0" :max="rp.points.length - 1" v-model.number="idx" aria-label="Replay position" @input="stop()" />
        <div class="flex items-center gap-2"><button class="btn-primary !min-h-[38px]" @click="playing ? stop() : play()">{{ playing ? 'Pause' : 'Play' }}</button><select v-model.number="speed" class="input !w-24 !min-h-[38px]" aria-label="Speed"><option :value="2">2×</option><option :value="4">4×</option><option :value="10">10×</option><option :value="25">25×</option></select><span class="muted text-sm ml-auto">{{ cur ? fmtDateTime(cur.recorded_at) : '' }} · {{ Math.round(cur?.speed || 0) }} km/h</span></div></template>
        <p v-else class="muted">Pick a trip to replay its path.</p></div></section>
  </div>
</template>
