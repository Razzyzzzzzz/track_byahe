<script setup>
import { ref, onMounted, computed } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import ChartCanvas from '@/components/ChartCanvas.vue'
import { download } from '@/utils/format'
const ui = useUi()
const d = ref(null), range = ref({ from: '', to: '' })
onMounted(async () => { try { d.value = await api.admin.analytics() } catch (e) { ui.err(e) } })
const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const grid = computed(() => { const g = Array.from({ length: 7 }, () => Array(24).fill(0)); let max = 1; (d.value?.heatmap || []).forEach((h) => { g[h.dow - 1][h.hr] = +h.n; max = Math.max(max, +h.n) }); return { g, max } })
async function exp(type, format) {
  try { download(await api.admin.exportFile({ type, format, from: range.value.from || undefined, to: range.value.to || undefined }), `biyahetrack-${type}.${format}`) } catch (e) { ui.err(e) }
}
</script>
<template>
  <div v-if="d" class="space-y-4">
    <section class="card flex flex-wrap items-end gap-3"><h2 class="text-lg mr-auto">Export</h2>
      <div><label class="label" for="f">From</label><input id="f" v-model="range.from" type="date" class="input" /></div><div><label class="label" for="t">To</label><input id="t" v-model="range.to" type="date" class="input" /></div>
      <button class="btn-dark" @click="exp('trips', 'csv')">Trips CSV</button><button class="btn-ghost" @click="exp('trips', 'pdf')">Trips PDF</button><button class="btn-dark" @click="exp('reports', 'csv')">Reports CSV</button><button class="btn-ghost" @click="exp('reports', 'pdf')">Reports PDF</button></section>
    <section class="card overflow-x-auto"><h2 class="text-lg mb-1">Peak hours · trips started, last 30 days</h2>
      <table class="border-separate border-spacing-0.5 text-[10px]" aria-label="Peak hours heatmap"><thead><tr><th></th><th v-for="h in 24" :key="h" class="font-semibold muted">{{ h - 1 }}</th></tr></thead>
        <tbody><tr v-for="(row, i) in grid.g" :key="i"><th class="pr-2 text-right font-semibold muted">{{ DAYS[i] }}</th><td v-for="(n, h) in row" :key="h" class="w-6 h-6 rounded text-center" :title="`${DAYS[i]} ${h}:00 — ${n} trips`" :style="{ background: n ? `rgba(11,110,110,${0.15 + 0.85 * n / grid.max})` : 'rgba(128,128,128,.12)', color: n / grid.max > .5 ? '#fff' : 'inherit' }">{{ n || '' }}</td></tr></tbody></table></section>
    <div class="grid lg:grid-cols-2 gap-4">
      <section class="card"><h2 class="text-lg mb-2">Busiest stops</h2><ChartCanvas type="bar" :labels="d.busiest_stops.map((s) => s.name)" :datasets="[{ label: 'Trips (30 d)', data: d.busiest_stops.map((s) => +s.trips_30d), backgroundColor: '#F5B700', borderColor: '#10201F', borderWidth: 2 }, { label: 'Favorites', data: d.busiest_stops.map((s) => +s.favorites), backgroundColor: '#0B6E6E' }]" :options="{ indexAxis: 'y' }" :height="300" /></section>
      <section class="card"><h2 class="text-lg mb-2">Most active routes</h2><ChartCanvas type="bar" :labels="d.active_routes.map((r) => r.code)" :datasets="[{ label: 'Trips', data: d.active_routes.map((r) => +r.trips), backgroundColor: '#D7263D' }, { label: 'km', data: d.active_routes.map((r) => +r.km), backgroundColor: '#10201F' }]" :height="300" /></section>
      <section class="card"><h2 class="text-lg mb-2">Average wait (headway)</h2><p class="muted text-sm mb-2">Mean minutes between consecutive trip starts on a route, last 7 days.</p>
        <ul class="space-y-1"><li v-for="w in d.avg_wait" :key="w.code" class="flex"><b class="flex-1">{{ w.code }}</b><span>{{ w.avg_wait_min }} min</span></li><li v-if="!d.avg_wait.length" class="muted">Not enough trips yet.</li></ul></section>
      <section class="card"><h2 class="text-lg mb-2">Driver leaderboard</h2>
        <ol class="space-y-1"><li v-for="(l, i) in d.leaderboard" :key="l.id" class="flex gap-2"><b class="w-6">{{ i + 1 }}.</b><span class="flex-1">{{ l.name }}</span><b>{{ l.avg }} ★</b><span class="muted text-sm">({{ l.reviews }})</span></li><li v-if="!d.leaderboard.length" class="muted">No ratings yet.</li></ol></section>
    </div>
  </div>
  <div v-else class="skeleton h-72"></div>
</template>
