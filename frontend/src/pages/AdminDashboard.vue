<script setup>
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import LiveMap from '@/components/LiveMap.vue'
import ChartCanvas from '@/components/ChartCanvas.vue'
import BottomSheet from '@/components/BottomSheet.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import SeatBadge from '@/components/SeatBadge.vue'
import { timeAgo, fmtDateTime } from '@/utils/format'

const ui = useUi()
const d = ref(null), live = ref([]), sos = ref([]), pending = ref([]), status = ref(''), sel = ref(null)
let timer
async function loadLive() { try { live.value = await api.admin.live({ status: status.value || undefined }) } catch { /* keep */ } }
async function load() {
  try { [d.value, sos.value, pending.value] = await Promise.all([api.admin.dashboard(), api.admin.sos(), api.admin.drivers('pending')]); await loadLive() } catch (e) { ui.err(e) }
}
onMounted(() => { load(); timer = setInterval(() => { loadLive(); api.admin.dashboard().then((x) => (d.value = x)).catch(() => {}); api.admin.sos().then((x) => (sos.value = x)).catch(() => {}) }, 5000) })
onBeforeUnmount(() => clearInterval(timer))
const cards = computed(() => d.value ? [['Active vehicles', d.value.cards.active_vehicles], ['Active drivers', d.value.cards.active_drivers], ['Trips today', d.value.cards.trips_today], ['Commuters', d.value.cards.total_commuters], ['Avg rating', d.value.cards.avg_rating ?? '—'], ['Open reports', d.value.cards.open_reports]] : [])
const openSos = computed(() => sos.value.filter((s) => s.status !== 'resolved'))
const pick = (v) => (sel.value = v)
async function setSos(s, st) { try { await api.admin.updateSos(s.id, st); load() } catch (e) { ui.err(e) } }
async function approve(u) { try { await api.admin.approve(u.id); ui.ok('Driver approved.'); load() } catch (e) { ui.err(e) } }
async function reject(u) { if (!confirm(`Reject ${u.name}?`)) return; try { await api.admin.reject(u.id); load() } catch (e) { ui.err(e) } }
const fit = computed(() => live.value.map((v) => [v.lat, v.lng]))
</script>
<template>
  <div v-if="d" class="space-y-4">
    <section v-if="openSos.length" class="rounded-2xl border-4 border-signal bg-signal/10 p-4 space-y-2" role="alert">
      <h2 class="text-lg text-signal">SOS alerts</h2>
      <div v-for="s in openSos" :key="s.id" class="flex flex-wrap items-center gap-2"><b>{{ s.driver_name }}</b> ({{ s.plate_no }}) · {{ fmtDateTime(s.created_at) }} · {{ (+s.lat).toFixed(4) }}, {{ (+s.lng).toFixed(4) }}
        <button class="btn-danger !min-h-[36px] ml-auto" v-if="s.status === 'open'" @click="setSos(s, 'acknowledged')">Acknowledge</button><button class="btn-dark !min-h-[36px]" @click="setSos(s, 'resolved')">Resolve</button></div>
    </section>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3"><div v-for="[l, v] in cards" :key="l" class="card !p-3"><p class="muted text-xs font-semibold">{{ l }}</p><p class="text-3xl font-extrabold">{{ v }}</p></div></div>
    <div class="grid lg:grid-cols-2 gap-4">
      <div class="card"><h2 class="text-lg mb-2">Trips · last 7 days</h2><ChartCanvas type="line" :labels="d.trips_per_day.map((x) => x.d.slice(5))" :datasets="[{ label: 'Trips', data: d.trips_per_day.map((x) => +x.n), borderColor: '#0B6E6E', backgroundColor: '#F5B70055', fill: true, tension: .3 }]" /></div>
      <div class="card"><h2 class="text-lg mb-2">Trips by route · 7 days</h2><ChartCanvas :labels="d.trips_by_route.map((x) => x.code)" :datasets="[{ label: 'Trips', data: d.trips_by_route.map((x) => +x.n), backgroundColor: '#F5B700', borderColor: '#10201F', borderWidth: 2 }]" /></div>
    </div>
    <section v-if="pending.length" class="card"><h2 class="text-lg mb-2">Driver applications ({{ pending.length }})</h2>
      <ul class="space-y-2"><li v-for="u in pending" :key="u.id" class="flex flex-wrap items-center gap-2"><b>{{ u.name }}</b><span class="muted">{{ u.plates }} · {{ u.email }}</span><span class="ml-auto flex gap-2"><button class="btn-primary !min-h-[36px]" @click="approve(u)">Approve</button><button class="btn-ghost !min-h-[36px]" @click="reject(u)">Reject</button></span></li></ul></section>
    <section class="card !p-0 overflow-hidden"><div class="p-3 flex flex-wrap items-center gap-2"><h2 class="text-lg mr-auto">Live monitoring</h2>
      <button v-for="s in ['', 'moving', 'idle', 'offline']" :key="s" class="chip" :class="status === s && 'chip-on'" @click="status = s; loadLive()">{{ s || 'all' }}</button></div>
      <div class="h-[420px] relative"><LiveMap :vehicles="live" :fit="fit" :selected-id="sel?.trip_id" @select="pick" />
        <BottomSheet :model-value="!!sel" :title="sel?.plate_no" @update:model-value="sel = null"><div v-if="sel" class="space-y-2"><RoutePlate :code="sel.route_code" :color="sel.route_color" /><p>{{ sel.driver_name }} · {{ Math.round(sel.speed) }} km/h · {{ sel.conn }}</p><SeatBadge :status="sel.seat_status" /><p class="muted text-sm">Last update {{ timeAgo(sel.age_sec) }}</p></div></BottomSheet></div></section>
  </div>
  <div v-else class="grid gap-3"><div class="skeleton h-24"></div><div class="skeleton h-64"></div></div>
</template>
