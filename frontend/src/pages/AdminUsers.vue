<script setup>
import { ref, onMounted, watch } from 'vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
import { TYPES } from '@/utils/vehicle'
import { fmtDate } from '@/utils/format'
const ui = useUi()
const tab = ref('drivers'), drivers = ref([]), users = ref({ items: [], total: 0 }), vehicles = ref([]), operators = ref([])
const q = ref(''), role = ref(''), page = ref(1)
const nv = ref({ plate_no: '', type: 'jeep', capacity: 16, driver_id: '', operator_id: '' }), nu = ref({ name: '', email: '', password: '', role: 'commuter' }), no = ref({ name: '', type: 'TODA', contact: '', member_user_id: '' })
const load = async () => {
  try {
    if (tab.value === 'drivers') drivers.value = await api.admin.drivers()
    else if (tab.value === 'users') users.value = await api.admin.users({ q: q.value || undefined, role: role.value || undefined, page: page.value })
    else if (tab.value === 'vehicles') [vehicles.value, drivers.value, operators.value] = await Promise.all([api.admin.vehicles(), api.admin.drivers(), api.admin.operators()])
    else [operators.value, users.value] = await Promise.all([api.admin.operators(), api.admin.users({ role: 'operator' })])
  } catch (e) { ui.err(e) }
}
onMounted(load); watch([tab, role, page], load)
const act = async (fn, msg) => { try { await fn(); ui.ok(msg); load() } catch (e) { ui.err(e) } }
const approve = (u) => act(() => api.admin.approve(u.id), 'Driver approved.')
const reject = (u) => confirm(`Reject ${u.name}?`) && act(() => api.admin.reject(u.id), 'Rejected.')
const setStatus = (u, status) => act(() => api.admin.saveUser(u.id, { status }), status === 'suspended' ? 'Suspended.' : 'Reactivated.')
const delUser = (u) => confirm(`Delete ${u.name}?`) && act(() => api.admin.delUser(u.id), 'Deleted.')
const setRole = (u, r) => act(() => api.admin.saveUser(u.id, { role: r }), 'Role updated.')
const setVeh = (v, status) => act(() => api.admin.saveVehicle(v.id, { status }), 'Vehicle updated.')
const delVeh = (v) => confirm(`Remove ${v.plate_no}?`) && act(() => api.admin.delVehicle(v.id), 'Done.')
const addVeh = () => act(() => api.admin.saveVehicle(null, { ...nv.value, driver_id: nv.value.driver_id || undefined, operator_id: nv.value.operator_id || undefined }), 'Vehicle added.')
const addUser = () => act(() => api.admin.saveUser(null, nu.value), 'User created.')
const addOp = () => act(() => api.admin.addOperator({ ...no.value, member_user_id: no.value.member_user_id || undefined }), 'Operator created.')
</script>
<template>
  <div class="space-y-4">
    <div class="flex gap-2 overflow-x-auto"><button v-for="k in ['drivers', 'users', 'vehicles', 'operators']" :key="k" class="chip capitalize" :class="tab === k && 'chip-on'" @click="tab = k; page = 1">{{ k }}</button></div>

    <div v-if="tab === 'drivers'" class="card overflow-x-auto"><table class="tbl w-full text-sm"><thead><tr><th>Driver</th><th>Plate(s)</th><th>Rating</th><th>Status</th><th>Joined</th><th></th></tr></thead><tbody>
      <tr v-for="u in drivers" :key="u.id"><td><b>{{ u.name }}</b><br /><span class="muted text-xs">{{ u.email }}</span></td><td>{{ u.plates }}</td><td>{{ u.rating ?? '—' }}</td><td><span class="chip !min-h-[26px] text-xs" :class="u.status === 'pending' && 'bg-enamel border-enamel'">{{ u.status }}</span></td><td>{{ fmtDate(u.created_at) }}</td>
        <td class="whitespace-nowrap space-x-1"><template v-if="u.status === 'pending'"><button class="btn-primary !min-h-[34px]" @click="approve(u)">Approve</button><button class="btn-ghost !min-h-[34px]" @click="reject(u)">Reject</button></template>
          <button v-else-if="u.status === 'active'" class="btn-ghost !min-h-[34px]" @click="setStatus(u, 'suspended')">Suspend</button><button v-else class="btn-ghost !min-h-[34px]" @click="setStatus(u, 'active')">Unsuspend</button></td></tr></tbody></table></div>

    <template v-if="tab === 'users'">
      <div class="flex flex-wrap gap-2"><input v-model="q" class="input !w-64" placeholder="Search name or email" @keyup.enter="page = 1; load()" /><select v-model="role" class="input !w-40"><option value="">All roles</option><option>commuter</option><option>driver</option><option>operator</option><option>admin</option></select><button class="btn-dark" @click="page = 1; load()">Search</button></div>
      <div class="card overflow-x-auto"><table class="tbl w-full text-sm"><thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Joined</th><th></th></tr></thead><tbody>
        <tr v-for="u in users.items" :key="u.id"><td><b>{{ u.name }}</b><br /><span class="muted text-xs">{{ u.email }}</span></td><td><select class="input !min-h-[34px] !w-32" :value="u.role" @change="setRole(u, $event.target.value)"><option>commuter</option><option>driver</option><option>operator</option><option>admin</option></select></td><td>{{ u.status }}</td><td>{{ fmtDate(u.created_at) }}</td>
          <td class="whitespace-nowrap space-x-1"><button class="btn-ghost !min-h-[34px]" @click="setStatus(u, u.status === 'suspended' ? 'active' : 'suspended')">{{ u.status === 'suspended' ? 'Unsuspend' : 'Suspend' }}</button><button class="btn-ghost !min-h-[34px]" @click="delUser(u)">Delete</button></td></tr></tbody></table>
        <div class="flex items-center gap-2 mt-2"><button class="btn-ghost !min-h-[34px]" :disabled="page === 1" @click="page--">Prev</button><span class="text-sm muted">Page {{ page }} · {{ users.total }} users</span><button class="btn-ghost !min-h-[34px]" :disabled="page * 25 >= users.total" @click="page++">Next</button></div></div>
      <form class="card grid sm:grid-cols-5 gap-2" @submit.prevent="addUser"><input v-model="nu.name" class="input" placeholder="Name" required /><input v-model="nu.email" type="email" class="input" placeholder="Email" required /><input v-model="nu.password" type="password" class="input" placeholder="Password (8+)" required /><select v-model="nu.role" class="input"><option>commuter</option><option>driver</option><option>operator</option><option>admin</option></select><button class="btn-primary">Add user</button></form>
    </template>

    <template v-if="tab === 'vehicles'">
      <form class="card grid sm:grid-cols-6 gap-2" @submit.prevent="addVeh"><input v-model="nv.plate_no" class="input uppercase" placeholder="Plate" required /><select v-model="nv.type" class="input"><option v-for="x in TYPES" :key="x">{{ x }}</option></select><input v-model.number="nv.capacity" type="number" class="input" /><select v-model="nv.driver_id" class="input"><option value="">No driver</option><option v-for="d in drivers.filter((x) => x.status === 'active')" :key="d.id" :value="d.id">{{ d.name }}</option></select><select v-model="nv.operator_id" class="input"><option value="">No operator</option><option v-for="o in operators" :key="o.id" :value="o.id">{{ o.name }}</option></select><button class="btn-primary">Add vehicle</button></form>
      <div class="card overflow-x-auto"><table class="tbl w-full text-sm"><thead><tr><th>Plate</th><th>Type</th><th>Driver</th><th>Operator</th><th>Status</th><th></th></tr></thead><tbody>
        <tr v-for="v in vehicles" :key="v.id"><td><b>{{ v.plate_no }}</b></td><td>{{ v.type }} · {{ v.capacity }}</td><td>{{ v.driver_name || '—' }}</td><td>{{ v.operator_name || '—' }}</td><td>{{ v.status }}</td>
          <td class="whitespace-nowrap space-x-1"><button v-if="v.status !== 'verified'" class="btn-primary !min-h-[34px]" @click="setVeh(v, 'verified')">Verify</button><button v-else class="btn-ghost !min-h-[34px]" @click="setVeh(v, 'suspended')">Suspend</button><button class="btn-ghost !min-h-[34px]" @click="delVeh(v)">Remove</button></td></tr></tbody></table></div>
    </template>

    <template v-if="tab === 'operators'">
      <form class="card grid sm:grid-cols-5 gap-2" @submit.prevent="addOp"><input v-model="no.name" class="input" placeholder="TODA / cooperative name" required /><select v-model="no.type" class="input"><option>TODA</option><option>cooperative</option><option>company</option></select><input v-model="no.contact" class="input" placeholder="Contact" /><select v-model="no.member_user_id" class="input"><option value="">Manager (operator user)</option><option v-for="u in users.items" :key="u.id" :value="u.id">{{ u.name }}</option></select><button class="btn-primary">Add operator</button></form>
      <ul class="space-y-2"><li v-for="o in operators" :key="o.id" class="card !py-3"><b>{{ o.name }}</b> · {{ o.type }} · {{ o.vehicle_count }} vehicles <span class="muted">{{ o.contact }}</span></li></ul>
    </template>
  </div>
</template>
