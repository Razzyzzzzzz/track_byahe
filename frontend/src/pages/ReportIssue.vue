<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/api'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import StarInput from '@/components/StarInput.vue'
import { fmtDateTime } from '@/utils/format'
import { useI18n } from '@/i18n'

const auth = useAuth(), ui = useUi(), route = useRoute(), { t } = useI18n()
const tab = ref(route.query.tab || 'rate')
const trips = ref([]), mine = ref({ reports: [], lost: [] }), busy = ref(false)
const TAGS = ['Safe driving', 'Correct fare', 'Clean', 'Friendly', 'On time']
const rate = ref({ trip_id: route.query.trip ? +route.query.trip : '', stars: 0, tags: [], comment: '' })
const rep = ref({ type: 'overcharging', description: '', trip_id: '' }), photo = ref(null), photoUrl = ref('')
const lost = ref({ trip_id: '', description: '' })
const rateable = computed(() => trips.value.filter((x) => !x.rated))

async function load() {
  try { trips.value = await api.recentTrips(); const [reports, l] = await Promise.all([api.myReports(), api.lostList()]); mine.value = { reports, lost: l } } catch (e) { ui.err(e) }
}
onMounted(load)
const toggleTag = (g) => (rate.value.tags = rate.value.tags.includes(g) ? rate.value.tags.filter((x) => x !== g) : [...rate.value.tags, g])
async function sendRate() {
  busy.value = true
  try { await api.rate({ ...rate.value }); ui.ok('Thanks for rating!'); rate.value = { trip_id: '', stars: 0, tags: [], comment: '' }; load() } catch (e) { ui.err(e) } finally { busy.value = false }
}
function pick(e) {
  const f = e.target.files[0]; photo.value = null; photoUrl.value = ''
  if (!f) return
  if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return ui.err('Use a JPG, PNG or WEBP photo.')
  if (f.size > 3 * 1024 * 1024) return ui.err('Photo must be under 3 MB.')
  photo.value = f; photoUrl.value = URL.createObjectURL(f)
}
async function sendReport() {
  busy.value = true
  try {
    const fd = new FormData(); fd.append('type', rep.value.type); fd.append('description', rep.value.description)
    if (rep.value.trip_id) fd.append('trip_id', rep.value.trip_id); if (photo.value) fd.append('photo', photo.value)
    await api.report(fd); ui.ok('Report sent.'); rep.value = { type: 'overcharging', description: '', trip_id: '' }; photo.value = null; photoUrl.value = ''; load()
  } catch (e) { ui.err(e.errors?.description?.[0] || e) } finally { busy.value = false }
}
async function sendLost() {
  busy.value = true
  try { await api.lostCreate(lost.value); ui.ok('Reported. The driver and admin were notified.'); lost.value = { trip_id: '', description: '' }; load() } catch (e) { ui.err(e) } finally { busy.value = false }
}
</script>

<template>
  <div class="page space-y-4">
    <div class="flex gap-2 overflow-x-auto" role="tablist">
      <button v-for="[k, l] in [['rate', t('rate_trip')], ['report', t('report_issue')], ['lost', t('lost_found')]]" :key="k" role="tab" class="chip" :class="tab === k && 'chip-on'" @click="tab = k">{{ l }}</button>
    </div>
    <p v-if="auth.role !== 'commuter' && tab === 'rate'" class="card text-sm">Only commuter accounts can rate trips.</p>

    <form v-if="tab === 'rate'" class="card space-y-4" @submit.prevent="sendRate">
      <p v-if="!rateable.length" class="muted">No trips to rate yet. Trips finished in the last 24 hours appear here.</p>
      <template v-else>
        <div><label class="label" for="tr">Trip</label><select id="tr" v-model="rate.trip_id" class="input" required><option value="" disabled>Choose a trip</option><option v-for="x in rateable" :key="x.id" :value="x.id">{{ x.route_code }} · {{ x.plate_no }} · {{ x.driver_name }} · {{ fmtDateTime(x.ended_at) }}</option></select></div>
        <div><p class="label">How was it?</p><StarInput v-model="rate.stars" /></div>
        <div class="flex flex-wrap gap-2"><button v-for="g in TAGS" :key="g" type="button" class="chip" :class="rate.tags.includes(g) && 'chip-on'" @click="toggleTag(g)">{{ g }}</button></div>
        <textarea v-model="rate.comment" class="input !py-2" rows="3" maxlength="500" placeholder="Comment (optional)"></textarea>
        <button class="btn-primary w-full" :disabled="busy || !rate.trip_id || !rate.stars">{{ t('send') }}</button>
      </template>
    </form>

    <form v-if="tab === 'report'" class="card space-y-3" @submit.prevent="sendReport">
      <div><label class="label" for="rt">What happened?</label><select id="rt" v-model="rep.type" class="input"><option value="overcharging">Overcharging</option><option value="reckless">Reckless driving</option><option value="harassment">Harassment</option><option value="lost_item">Lost item</option><option value="other">Other</option></select></div>
      <div><label class="label" for="rtr">Trip (optional)</label><select id="rtr" v-model="rep.trip_id" class="input"><option value="">Not linked to a trip</option><option v-for="x in trips" :key="x.id" :value="x.id">{{ x.route_code }} · {{ x.plate_no }} · {{ fmtDateTime(x.ended_at) }}</option></select></div>
      <div><label class="label" for="rd">Details (10+ characters)</label><textarea id="rd" v-model="rep.description" class="input !py-2" rows="4" maxlength="2000"></textarea></div>
      <div><label class="label" for="ph">Photo (optional, JPG/PNG/WEBP, max 3 MB)</label><input id="ph" type="file" accept="image/jpeg,image/png,image/webp" class="input !py-2" @change="pick" /><img v-if="photoUrl" :src="photoUrl" alt="Selected photo" class="mt-2 rounded-xl max-h-40" /></div>
      <button class="btn-primary w-full" :disabled="busy || rep.description.length < 10">{{ t('send') }}</button>
    </form>

    <form v-if="tab === 'lost'" class="card space-y-3" @submit.prevent="sendLost">
      <div><label class="label" for="lt">Which trip?</label><select id="lt" v-model="lost.trip_id" class="input" required><option value="" disabled>Choose a trip</option><option v-for="x in trips" :key="x.id" :value="x.id">{{ x.route_code }} · {{ x.plate_no }} · {{ fmtDateTime(x.ended_at) }}</option></select></div>
      <div><label class="label" for="ld">What did you lose?</label><textarea id="ld" v-model="lost.description" class="input !py-2" rows="3" maxlength="500"></textarea></div>
      <button class="btn-primary w-full" :disabled="busy || !lost.trip_id || lost.description.length < 5">{{ t('send') }}</button>
    </form>

    <section v-if="mine.reports.length || mine.lost.length"><h2 class="text-lg mb-2">Your reports</h2>
      <ul class="space-y-2">
        <li v-for="r in mine.reports" :key="'r' + r.id" class="card !py-3 text-sm"><b>{{ r.type.replace('_', ' ') }}</b> · <span class="font-bold" :class="r.status === 'resolved' ? 'text-harbor' : ''">{{ r.status }}</span><p>{{ r.description }}</p><p v-if="r.admin_note" class="muted">Admin: {{ r.admin_note }}</p></li>
        <li v-for="l in mine.lost" :key="'l' + l.id" class="card !py-3 text-sm"><b>Lost item</b> · {{ l.plate_no }} · <span class="font-bold">{{ l.status }}</span><p>{{ l.description }}</p><p v-if="l.response" class="muted">Reply: {{ l.response }}</p></li>
      </ul></section>
  </div>
</template>
