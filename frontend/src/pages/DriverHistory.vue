<script setup>
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import RoutePlate from '@/components/RoutePlate.vue'
import EmptyState from '@/components/EmptyState.vue'
import { fmtDateTime } from '@/utils/format'
const ui = useUi()
const d = ref(null), ratings = ref([]), lost = ref([]), tab = ref('trips'), reply = ref({})
async function load() { try { [d.value, ratings.value, lost.value] = await Promise.all([api.driverHistory(), api.driverRatings(), api.lostList()]) } catch (e) { ui.err(e) } }
onMounted(load)
async function respond(l, status) { try { await api.lostRespond(l.id, { status, response: reply.value[l.id] || null }); ui.ok('Reply sent.'); load() } catch (e) { ui.err(e) } }
const stars = (n) => '★'.repeat(n) + '☆'.repeat(5 - n)
</script>
<template>
  <div class="page space-y-4" v-if="d">
    <h1 class="text-2xl">History</h1>
    <div class="grid grid-cols-3 gap-2 text-center">
      <div class="card !p-3"><p class="muted text-xs">Rating</p><p class="text-2xl font-extrabold">{{ d.rating.average ?? '—' }}<span class="text-enamel">★</span></p><p class="muted text-xs">{{ d.rating.count }} reviews</p></div>
      <div class="card !p-3"><p class="muted text-xs">This month</p><p class="text-2xl font-extrabold">{{ d.monthly[0]?.trips ?? 0 }}</p><p class="muted text-xs">trips</p></div>
      <div class="card !p-3"><p class="muted text-xs">Distance</p><p class="text-2xl font-extrabold">{{ d.monthly[0]?.km ?? 0 }}</p><p class="muted text-xs">km</p></div>
    </div>
    <div class="flex gap-2"><button v-for="k in ['trips', 'monthly', 'ratings', 'lost']" :key="k" class="chip capitalize" :class="tab === k && 'chip-on'" @click="tab = k">{{ k === 'lost' ? 'Lost & found' : k }}</button></div>
    <EmptyState v-if="tab === 'trips' && !d.trips.length" icon="clock" title="No trips yet" text="Your completed trips show up here." />
    <ul v-if="tab === 'trips'" class="space-y-2"><li v-for="t in d.trips" :key="t.id" class="card !py-3 flex items-center gap-3"><RoutePlate :code="t.route_code" small /><div class="flex-1 text-sm"><b>{{ t.plate_no }}</b> · {{ fmtDateTime(t.started_at) }}<br /><span class="muted">{{ t.minutes }} min · {{ Number(t.distance_km).toFixed(1) }} km</span></div><b>{{ t.rating ? t.rating + ' ★' : '—' }}</b></li></ul>
    <table v-if="tab === 'monthly'" class="tbl w-full text-sm"><thead><tr><th>Month</th><th>Trips</th><th>Distance</th><th>Hours</th></tr></thead><tbody><tr v-for="m in d.monthly" :key="m.month"><td>{{ m.month }}</td><td>{{ m.trips }}</td><td>{{ m.km }} km</td><td>{{ (m.minutes / 60).toFixed(1) }}</td></tr></tbody></table>
    <ul v-if="tab === 'ratings'" class="space-y-2"><li v-for="(r, i) in ratings" :key="i" class="card !py-3"><p class="text-enamel text-lg">{{ stars(r.stars) }}</p><p v-if="r.comment">{{ r.comment }}</p><p class="mt-1 flex flex-wrap gap-1"><span v-for="g in r.tags" :key="g" class="chip !min-h-[26px] text-xs">{{ g }}</span></p><p class="muted text-xs mt-1">{{ fmtDateTime(r.created_at) }}</p></li><li v-if="!ratings.length" class="muted">No ratings yet.</li></ul>
    <ul v-if="tab === 'lost'" class="space-y-2"><li v-for="l in lost" :key="l.id" class="card space-y-2"><p><b>{{ l.plate_no }}</b> · {{ l.status }}</p><p>{{ l.description }}</p>
      <input v-model="reply[l.id]" class="input" placeholder="Reply to passenger" /><div class="flex gap-2"><button class="btn-primary flex-1" @click="respond(l, 'found')">Item found</button><button class="btn-ghost flex-1" @click="respond(l, 'closed')">Close</button></div></li><li v-if="!lost.length" class="muted">No lost-item reports.</li></ul>
  </div>
  <div v-else class="page"><div class="skeleton h-40"></div></div>
</template>
