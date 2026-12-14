<script setup>
import { ref, computed, onMounted } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import { useRoutes } from '@/stores/routes'
import LiveMap from '@/components/LiveMap.vue'
import RoutePlate from '@/components/RoutePlate.vue'
import Icon from '@/components/Icon.vue'
import { ROUTE_CENTER } from '@/utils/vehicle'
import { haversine, peso } from '@/utils/format'

const ui = useUi(), pub = useRoutes()
const list = ref([]), cur = ref(null), mode = ref('line'), moving = ref(null), busy = ref(false), dragIdx = ref(null)
const blank = () => ({ id: null, name: '', code: '', origin_name: '', destination_name: '', color: '#F5B700', base_fare: 13, per_km_fare: 1.8, is_active: true, points: [], stops: [] })

async function loadList() { try { list.value = await api.admin.routes() } catch (e) { ui.err(e) } }
onMounted(loadList)
async function open(r) {
  try { const d = await api.admin.route(r.id); cur.value = { ...d, is_active: !!d.is_active, points: d.points.map((p) => [...p]), stops: d.stops.map((s) => ({ id: s.id, name: s.name, landmark: s.landmark || '', lat: +s.lat, lng: +s.lng })) } } catch (e) { ui.err(e) }
}
const fresh = () => (cur.value = blank())
const polys = computed(() => (cur.value?.points.length > 1 ? [{ id: 'e', points: cur.value.points, color: cur.value.color, weight: 6 }] : []))
const pins = computed(() => (cur.value ? cur.value.stops.map((s, i) => ({ key: i, lat: s.lat, lng: s.lng, label: String(i + 1), color: cur.value.color })) : []))
const vertexPins = computed(() => (cur.value?.points.length === 1 ? [{ key: 'p', lat: cur.value.points[0][0], lng: cur.value.points[0][1], label: '•', color: '#10201F' }] : []))
const fit = computed(() => (cur.value?.points.length ? cur.value.points : []))
const lengthKm = computed(() => { let s = 0; const p = cur.value?.points || []; for (let i = 1; i < p.length; i++) s += haversine(p[i - 1][0], p[i - 1][1], p[i][0], p[i][1]); return s })

function onClick(ll) {
  if (!cur.value) return
  const lat = +ll.lat.toFixed(7), lng = +ll.lng.toFixed(7)
  if (moving.value != null) { Object.assign(cur.value.stops[moving.value], { lat, lng }); moving.value = null; return }
  if (mode.value === 'line') cur.value.points.push([lat, lng])
  else cur.value.stops.push({ id: null, name: `Stop ${cur.value.stops.length + 1}`, landmark: '', lat, lng })
}
const undo = () => cur.value.points.pop()
const clearLine = () => { if (confirm('Clear the whole line?')) cur.value.points = [] }
const delStop = (i) => cur.value.stops.splice(i, 1)
function drop(i) {
  if (dragIdx.value == null || dragIdx.value === i) return
  const [m] = cur.value.stops.splice(dragIdx.value, 1); cur.value.stops.splice(i, 0, m); dragIdx.value = null
}
async function save() {
  const c = cur.value
  if (c.points.length < 2) return ui.err('Draw at least 2 points for the route line.')
  if (c.stops.length < 2) return ui.err('Add at least 2 stops.')
  busy.value = true
  try {
    const body = { name: c.name, code: c.code, origin_name: c.origin_name, destination_name: c.destination_name, color: c.color, base_fare: +c.base_fare, per_km_fare: +c.per_km_fare, is_active: c.is_active,
      points: c.points.map(([lat, lng]) => ({ lat, lng })), stops: c.stops.map((s) => ({ id: s.id || undefined, name: s.name, landmark: s.landmark, lat: s.lat, lng: s.lng })) }
    const d = await api.admin.saveRoute(c.id, body); ui.ok('Route saved.'); await loadList(); pub.load(true); pub.details = {}; await open({ id: d.id })
  } catch (e) { ui.err(e.errors && Object.values(e.errors)[0]?.[0] || e) } finally { busy.value = false }
}
async function remove() {
  if (!cur.value.id || !confirm('Delete this route?')) return
  try { await api.admin.delRoute(cur.value.id); ui.ok('Done.'); cur.value = null; loadList(); pub.details = {}; pub.load(true) } catch (e) { ui.err(e) }
}
</script>
<template>
  <div class="grid lg:grid-cols-[280px_1fr] gap-4">
    <aside class="space-y-2"><button class="btn-primary w-full" @click="fresh"><Icon name="plus" :size="18" />New route</button>
      <button v-for="r in list" :key="r.id" class="card !p-3 w-full flex items-center gap-2 text-left" :class="cur?.id === r.id && 'ring-2 ring-harbor'" @click="open(r)"><RoutePlate :route="r" small /><span class="flex-1 leading-tight text-sm font-semibold">{{ r.name }}<br /><span class="muted text-xs">{{ r.stop_count }} stops · {{ r.is_active ? 'active' : 'inactive' }}</span></span></button></aside>
    <section v-if="cur" class="space-y-3">
      <div class="card grid sm:grid-cols-2 gap-3">
        <div><label class="label">Name</label><input v-model="cur.name" class="input" /></div><div><label class="label">Code</label><input v-model="cur.code" class="input uppercase" /></div>
        <div><label class="label">Origin</label><input v-model="cur.origin_name" class="input" /></div><div><label class="label">Destination</label><input v-model="cur.destination_name" class="input" /></div>
        <div><label class="label">Base fare (first {{ ui.config.base_km }} km)</label><input v-model.number="cur.base_fare" type="number" step="0.25" min="0" class="input" /></div><div><label class="label">Per km after</label><input v-model.number="cur.per_km_fare" type="number" step="0.1" min="0" class="input" /></div>
        <div class="flex items-center gap-3"><label class="label !mb-0">Color</label><input v-model="cur.color" type="color" class="w-12 h-11 rounded-lg" /><RoutePlate :code="cur.code || 'CODE'" :color="cur.color" /></div>
        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" v-model="cur.is_active" class="w-5 h-5 accent-harbor" />Active (visible to commuters)</label>
      </div>
      <div class="card !p-0 overflow-hidden"><div class="p-3 flex flex-wrap items-center gap-2"><button class="chip" :class="mode === 'line' && 'chip-on'" @click="mode = 'line'; moving = null">Draw line</button><button class="chip" :class="mode === 'stops' && 'chip-on'" @click="mode = 'stops'">Add stops</button><span class="muted text-sm">{{ moving != null ? 'Click the map to move the stop' : mode === 'line' ? 'Click the map to add line points' : 'Click the map to add a stop' }}</span>
        <span class="ml-auto text-sm font-bold">{{ lengthKm.toFixed(2) }} km · {{ cur.points.length }} pts</span><button class="btn-ghost !min-h-[36px]" @click="undo" :disabled="!cur.points.length">Undo point</button><button class="btn-ghost !min-h-[36px]" @click="clearLine">Clear</button></div>
        <div class="h-[420px]"><LiveMap :polylines="polys" :pins="[...pins, ...vertexPins]" :fit="fit" @map-click="onClick" /></div></div>
      <div class="card"><h2 class="text-lg mb-2">Stops <span class="muted text-sm font-normal">(drag to reorder)</span></h2>
        <p v-if="!cur.stops.length" class="muted">Switch to “Add stops” and click along the line.</p>
        <ol class="space-y-2"><li v-for="(s, i) in cur.stops" :key="i" draggable="true" @dragstart="dragIdx = i" @dragover.prevent @drop="drop(i)" class="flex flex-wrap items-center gap-2 rounded-xl border border-ink/15 dark:border-white/15 p-2 bg-paper/50 dark:bg-night">
          <span class="cursor-grab px-1" aria-hidden="true">⠿</span><b class="w-6 text-center">{{ i + 1 }}</b><input v-model="s.name" class="input !w-44 flex-1" aria-label="Stop name" /><input v-model="s.landmark" class="input !w-40 flex-1" placeholder="Landmark" aria-label="Landmark" />
          <button class="btn-ghost !min-h-[36px]" :class="moving === i && 'chip-on'" @click="moving = moving === i ? null : i">Move</button>
          <div class="flex"><button class="btn-ghost !min-h-[36px] !px-2" :disabled="!i" @click="cur.stops.splice(i - 1, 0, ...cur.stops.splice(i, 1))" aria-label="Up">↑</button><button class="btn-ghost !min-h-[36px] !px-2" :disabled="i === cur.stops.length - 1" @click="cur.stops.splice(i + 1, 0, ...cur.stops.splice(i, 1))" aria-label="Down">↓</button></div>
          <button class="btn-ghost !min-h-[36px] !px-2" @click="delStop(i)" aria-label="Delete stop"><Icon name="trash" :size="16" /></button></li></ol></div>
      <div class="flex gap-2"><button class="btn-primary flex-1" :disabled="busy || !cur.name || !cur.code" @click="save">Save route</button><button v-if="cur.id" class="btn-danger" @click="remove">Delete</button></div>
    </section>
    <section v-else class="card grid place-items-center min-h-[300px] text-center muted">Choose a route to edit, or create a new one.</section>
  </div>
</template>
