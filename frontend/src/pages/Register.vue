<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { TYPES } from '@/utils/vehicle'
import { useI18n } from '@/i18n'
const auth = useAuth(), ui = useUi(), route = useRoute(), router = useRouter(), { t } = useI18n()
const f = ref({ role: route.query.role === 'driver' ? 'driver' : 'commuter', name: '', email: '', phone: '', password: '', plate_no: '', vehicle_type: 'jeep', capacity: 16 })
const busy = ref(false), errors = ref({}), msg = ref('')
async function submit() {
  busy.value = true; errors.value = {}; msg.value = ''
  try {
    const body = { ...f.value }
    if (body.role !== 'driver') { delete body.plate_no; delete body.vehicle_type; delete body.capacity }
    if (!body.phone) delete body.phone
    await auth.register(body)
    ui.ok(body.role === 'driver' ? 'Application sent. An admin will review it.' : 'Welcome to BiyaheTrack!')
    router.replace(auth.home)
  } catch (e) { msg.value = e.message; errors.value = e.errors || {} } finally { busy.value = false }
}
const err = (k) => errors.value[k]?.[0]
</script>
<template>
  <div class="min-h-dvh grid place-items-center p-4 bg-enamel/30">
    <form class="card w-full max-w-md space-y-3" @submit.prevent="submit" novalidate>
      <h1 class="text-2xl">Create account</h1>
      <div class="flex gap-2" role="radiogroup"><button type="button" class="chip flex-1 justify-center" :class="f.role === 'commuter' && 'chip-on'" @click="f.role = 'commuter'">I'm a commuter</button><button type="button" class="chip flex-1 justify-center" :class="f.role === 'driver' && 'chip-on'" @click="f.role = 'driver'">I'm a driver</button></div>
      <p v-if="msg" class="rounded-xl bg-signal/10 text-signal font-semibold px-3 py-2" role="alert">{{ msg }}</p>
      <div><label class="label" for="n">{{ t('name') }}</label><input id="n" v-model="f.name" class="input" autocomplete="name" /><p class="text-signal text-sm">{{ err('name') }}</p></div>
      <div><label class="label" for="e">{{ t('email') }}</label><input id="e" v-model="f.email" type="email" class="input" autocomplete="email" /><p class="text-signal text-sm">{{ err('email') }}</p></div>
      <div><label class="label" for="p">{{ t('phone') }} (optional)</label><input id="p" v-model="f.phone" inputmode="tel" class="input" placeholder="09XX XXX XXXX" /><p class="text-signal text-sm">{{ err('phone') }}</p></div>
      <div><label class="label" for="pw">{{ t('password') }} (8+ characters)</label><input id="pw" v-model="f.password" type="password" class="input" autocomplete="new-password" /><p class="text-signal text-sm">{{ err('password') }}</p></div>
      <template v-if="f.role === 'driver'">
        <div class="grid grid-cols-2 gap-3">
          <div><label class="label" for="pl">{{ t('plate') }}</label><input id="pl" v-model="f.plate_no" class="input uppercase" placeholder="ABC 1234" /><p class="text-signal text-sm">{{ err('plate_no') }}</p></div>
          <div><label class="label" for="vt">{{ t('type') }}</label><select id="vt" v-model="f.vehicle_type" class="input"><option v-for="x in TYPES" :key="x" :value="x">{{ t(x) }}</option></select></div>
        </div>
        <div><label class="label" for="cp">Passenger capacity</label><input id="cp" v-model.number="f.capacity" type="number" min="1" max="80" class="input" /></div>
        <p class="text-sm muted">An admin verifies your plate before you can start trips.</p>
      </template>
      <button class="btn-primary w-full" :disabled="busy">{{ busy ? 'Creating…' : t('register') }}</button>
      <p class="text-center muted text-sm">Already registered? <router-link to="/login" class="font-bold underline">Log in</router-link></p>
    </form>
  </div>
</template>
