<script setup>
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import { fmtDateTime } from '@/utils/format'
const ui = useUi()
const s = ref(null), audit = ref([])
const FIELDS = [
  ['location_interval_sec', 'Driver GPS update interval (seconds)', '2–30'], ['offline_threshold_sec', 'Hide vehicles after no update (seconds)', '15–600'],
  ['default_base_fare', 'Default base fare (₱)', ''], ['default_per_km_fare', 'Default per-km fare (₱)', ''], ['base_km', 'Kilometers covered by base fare', ''],
  ['discount_percent', 'Student / senior / PWD discount (%)', '0–100'], ['avg_speed_kmh', 'Fallback vehicle speed for ETA (km/h)', ''], ['min_speed_kmh', 'Minimum speed used in ETA (km/h)', ''],
  ['history_retention_days', 'Keep GPS history for (days)', '1–365'],
]
async function load() { try { [s.value, audit.value] = await Promise.all([api.admin.settings(), api.admin.audit()]) } catch (e) { ui.err(e) } }
onMounted(load)
async function save() { try { const body = Object.fromEntries(FIELDS.map(([k]) => [k, +s.value[k]])); s.value = await api.admin.saveSettings(body); ui.config = { ...ui.config, location_interval_sec: +s.value.location_interval_sec, offline_threshold_sec: +s.value.offline_threshold_sec, discount_percent: +s.value.discount_percent, base_km: +s.value.base_km }; ui.ok('Settings saved.'); load() } catch (e) { ui.err(e.errors && Object.values(e.errors)[0]?.[0] || e) } }
</script>
<template>
  <div v-if="s" class="grid lg:grid-cols-2 gap-4">
    <form class="card space-y-3 self-start" @submit.prevent="save"><h2 class="text-lg">System settings</h2>
      <div v-for="[k, l, h] in FIELDS" :key="k"><label class="label" :for="k">{{ l }} <span class="muted font-normal">{{ h }}</span></label><input :id="k" v-model="s[k]" type="number" step="any" class="input" /></div><button class="btn-primary w-full">Save settings</button></form>
    <section class="card overflow-x-auto"><h2 class="text-lg mb-2">Audit log</h2><table class="tbl w-full text-sm"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>IP</th></tr></thead><tbody>
      <tr v-for="a in audit" :key="a.id"><td>{{ fmtDateTime(a.created_at) }}</td><td>{{ a.user_name || '—' }}</td><td>{{ a.action }} {{ a.entity }}<span v-if="a.entity_id"> #{{ a.entity_id }}</span></td><td class="muted">{{ a.ip }}</td></tr></tbody></table></section>
  </div>
  <div v-else class="skeleton h-72"></div>
</template>
