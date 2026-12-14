<script setup>
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import { TYPES, TYPE_GLYPH } from '@/utils/vehicle'
import EmptyState from '@/components/EmptyState.vue'
const ui = useUi()
const d = ref(null), f = ref({ operator_id: '', plate_no: '', type: 'jeep', capacity: 16, driver_email: '' }), assign = ref({})
async function load() { try { d.value = await api.operatorOverview(); f.value.operator_id = d.value.operators[0]?.id || '' } catch (e) { ui.err(e) } }
onMounted(load)
async function add() { try { const b = { ...f.value }; if (!b.driver_email) delete b.driver_email; await api.operatorAddVehicle(b); ui.ok('Vehicle submitted for verification.'); f.value.plate_no = ''; load() } catch (e) { ui.err(e) } }
async function doAssign(v) { try { await api.operatorAssign(v.id, assign.value[v.id]); ui.ok('Driver assigned.'); load() } catch (e) { ui.err(e) } }
</script>
<template>
  <div class="page space-y-4" v-if="d">
    <h1 class="text-2xl">Fleet</h1>
    <EmptyState v-if="!d.operators.length" icon="users" title="No cooperative linked" text="Ask an admin to add you as a member of your TODA or cooperative." />
    <template v-else>
      <p class="muted">{{ d.operators.map((o) => o.name).join(', ') }} · {{ d.vehicles.length }} vehicles · {{ d.drivers.length }} drivers</p>
      <form class="card grid grid-cols-2 gap-3" @submit.prevent="add"><h2 class="col-span-2 text-lg">Add a vehicle</h2>
        <input v-model="f.plate_no" class="input uppercase" placeholder="Plate no." required /><select v-model="f.type" class="input"><option v-for="x in TYPES" :key="x" :value="x">{{ x }}</option></select>
        <input v-model.number="f.capacity" type="number" min="1" class="input" placeholder="Capacity" /><input v-model="f.driver_email" type="email" class="input" placeholder="Driver email (optional)" />
        <button class="btn-primary col-span-2">Submit for verification</button></form>
      <ul class="space-y-2"><li v-for="v in d.vehicles" :key="v.id" class="card !py-3 space-y-2">
        <div class="flex items-center gap-2"><span class="text-2xl">{{ TYPE_GLYPH[v.type] }}</span><b class="flex-1">{{ v.plate_no }}</b><span class="chip !min-h-[28px] text-xs">{{ v.status }}</span><span v-if="v.on_trip" class="chip chip-on !min-h-[28px] text-xs">on trip</span></div>
        <p class="text-sm muted">Driver: {{ v.driver_name || 'unassigned' }}</p>
        <div class="flex gap-2"><input v-model="assign[v.id]" type="email" class="input" placeholder="Assign driver by email" /><button class="btn-dark" :disabled="!assign[v.id]" @click="doAssign(v)">Assign</button></div></li></ul>
    </template>
  </div>
  <div v-else class="page"><div class="skeleton h-40"></div></div>
</template>
