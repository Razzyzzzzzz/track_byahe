<script setup>
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import { useRoutes } from '@/stores/routes'
import { toLocalInput, fmtDateTime } from '@/utils/format'
const ui = useUi(), routes = useRoutes()
const list = ref([]), editing = ref(null)
const blank = () => ({ id: null, title: '', body: '', route_id: '', starts_at: toLocalInput(), ends_at: toLocalInput(new Date(Date.now() + 86400000)) })
const f = ref(blank())
const load = async () => { try { list.value = await api.admin.announcements() } catch (e) { ui.err(e) } }
onMounted(() => { load(); routes.load() })
const edit = (a) => (f.value = { id: a.id, title: a.title, body: a.body, route_id: a.route_id || '', starts_at: a.starts_at.replace(' ', 'T').slice(0, 16), ends_at: a.ends_at.replace(' ', 'T').slice(0, 16) })
async function save() {
  try { await api.admin.saveAnnouncement(f.value.id, { ...f.value, route_id: f.value.route_id || undefined }); ui.ok('Announcement saved.'); f.value = blank(); load() } catch (e) { ui.err(e.errors && Object.values(e.errors)[0]?.[0] || e) }
}
async function del(a) { if (!confirm('Delete this announcement?')) return; try { await api.admin.delAnnouncement(a.id); load() } catch (e) { ui.err(e) } }
const live = (a) => { const n = Date.now(), s = new Date(a.starts_at.replace(' ', 'T')), e = new Date(a.ends_at.replace(' ', 'T')); return n >= s && n <= e }
</script>
<template>
  <div class="grid lg:grid-cols-[360px_1fr] gap-4">
    <form class="card space-y-3 self-start" @submit.prevent="save"><h2 class="text-lg">{{ f.id ? 'Edit' : 'New' }} announcement</h2>
      <input v-model="f.title" class="input" placeholder="Title (e.g. Route 2 closed)" maxlength="150" required /><textarea v-model="f.body" class="input !py-2" rows="3" maxlength="600" placeholder="What commuters should know" required></textarea>
      <div><label class="label" for="ar">Affected route</label><select id="ar" v-model="f.route_id" class="input"><option value="">All routes</option><option v-for="r in routes.list" :key="r.id" :value="r.id">{{ r.code }}</option></select></div>
      <div class="grid grid-cols-2 gap-2"><div><label class="label" for="as">Starts</label><input id="as" v-model="f.starts_at" type="datetime-local" class="input" required /></div><div><label class="label" for="ae">Ends</label><input id="ae" v-model="f.ends_at" type="datetime-local" class="input" required /></div></div>
      <div class="flex gap-2"><button class="btn-primary flex-1">Publish</button><button v-if="f.id" type="button" class="btn-ghost" @click="f = blank()">Cancel</button></div></form>
    <ul class="space-y-2"><li v-for="a in list" :key="a.id" class="card !py-3"><div class="flex items-center gap-2"><b class="flex-1">{{ a.title }}</b><span class="chip !min-h-[26px] text-xs" :class="live(a) && 'chip-on'">{{ live(a) ? 'showing now' : 'scheduled / ended' }}</span></div><p class="text-sm">{{ a.body }}</p><p class="muted text-xs mt-1">{{ a.route_code || 'All routes' }} · {{ fmtDateTime(a.starts_at) }} → {{ fmtDateTime(a.ends_at) }}</p>
      <div class="flex gap-2 mt-2"><button class="btn-ghost !min-h-[34px]" @click="edit(a)">Edit</button><button class="btn-ghost !min-h-[34px]" @click="del(a)">Delete</button></div></li><li v-if="!list.length" class="muted">No announcements yet.</li></ul>
  </div>
</template>
