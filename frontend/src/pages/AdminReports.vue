<script setup>
import { ref, onMounted, watch } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import { fmtDateTime } from '@/utils/format'
const ui = useUi()
const reports = ref([]), lost = ref([]), status = ref(''), tab = ref('reports'), notes = ref({}), photos = ref({}), reply = ref({})
async function load() { try { [reports.value, lost.value] = await Promise.all([api.admin.reports(status.value || undefined), api.lostList()]); reports.value.forEach((r) => (notes.value[r.id] ??= r.admin_note || '')) } catch (e) { ui.err(e) } }
onMounted(load); watch(status, load)
async function upd(r, st) { try { await api.admin.updateReport(r.id, { status: st, admin_note: notes.value[r.id] || undefined }); ui.ok('Updated.'); load() } catch (e) { ui.err(e) } }
async function showPhoto(r) { try { const res = await api.admin.photo(r.photo); photos.value[r.id] = URL.createObjectURL(res.data) } catch (e) { ui.err(e) } }
async function respond(l, st) { try { await api.lostRespond(l.id, { status: st, response: reply.value[l.id] || null }); ui.ok('Reply sent.'); load() } catch (e) { ui.err(e) } }
</script>
<template>
  <div class="space-y-4">
    <div class="flex flex-wrap gap-2"><button class="chip" :class="tab === 'reports' && 'chip-on'" @click="tab = 'reports'">Reports inbox</button><button class="chip" :class="tab === 'lost' && 'chip-on'" @click="tab = 'lost'">Lost & found</button>
      <template v-if="tab === 'reports'"><span class="w-4"></span><button v-for="s in ['', 'open', 'investigating', 'resolved']" :key="s" class="chip" :class="status === s && 'chip-on'" @click="status = s">{{ s || 'all' }}</button></template></div>
    <ul v-if="tab === 'reports'" class="space-y-3"><li v-for="r in reports" :key="r.id" class="card space-y-2">
      <div class="flex flex-wrap items-center gap-2"><b class="capitalize">{{ r.type.replace('_', ' ') }}</b><span class="chip !min-h-[26px] text-xs" :class="r.status === 'open' && 'bg-signal text-white border-signal'">{{ r.status }}</span><span class="muted text-sm ml-auto">#{{ r.id }} · {{ r.reporter_name }} · {{ r.plate_no || 'no trip' }} · {{ fmtDateTime(r.created_at) }}</span></div>
      <p>{{ r.description }}</p>
      <div v-if="r.photo"><button v-if="!photos[r.id]" class="btn-ghost !min-h-[34px]" @click="showPhoto(r)">Show photo</button><img v-else :src="photos[r.id]" alt="Report photo" class="rounded-xl max-h-56" /></div>
      <textarea v-model="notes[r.id]" class="input !py-2" rows="2" placeholder="Response / admin note (sent to the reporter)"></textarea>
      <div class="flex gap-2"><button class="btn-ghost" @click="upd(r, 'open')">Open</button><button class="btn-ghost" @click="upd(r, 'investigating')">Investigating</button><button class="btn-primary" @click="upd(r, 'resolved')">Resolve</button></div></li>
      <li v-if="!reports.length" class="muted">Inbox is clear.</li></ul>
    <ul v-else class="space-y-3"><li v-for="l in lost" :key="l.id" class="card space-y-2"><p><b>{{ l.plate_no }}</b> · {{ l.status }} · {{ fmtDateTime(l.created_at) }}</p><p>{{ l.description }}</p><p v-if="l.response" class="muted">Reply: {{ l.response }}</p>
      <input v-model="reply[l.id]" class="input" placeholder="Reply" /><div class="flex gap-2"><button class="btn-primary" @click="respond(l, 'found')">Found</button><button class="btn-ghost" @click="respond(l, 'closed')">Close</button></div></li><li v-if="!lost.length" class="muted">No lost-item reports.</li></ul>
  </div>
</template>
