<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
const auth = useAuth(), ui = useUi(), route = useRoute(), router = useRouter()
const f = ref({ email: '', password: '' }), busy = ref(false), errors = ref({}), msg = ref('')
async function submit() {
  busy.value = true; errors.value = {}; msg.value = ''
  try {
    const u = await auth.login(f.value.email, f.value.password)
    router.replace(route.query.next || auth.home)
    if (u.role === 'driver' && u.status === 'pending') ui.toast('Your application is still waiting for approval.')
  } catch (e) { msg.value = e.message; errors.value = e.errors || {} } finally { busy.value = false }
}
</script>
<template>
  <div class="min-h-dvh grid place-items-center p-4 bg-enamel/30">
    <form class="card w-full max-w-sm space-y-4" @submit.prevent="submit" novalidate>
      <router-link to="/" class="flex items-center gap-2 font-extrabold text-xl"><img src="/icon.svg" class="w-9 h-9 rounded-xl border-2 border-ink" alt="" />BiyaheTrack</router-link>
      <h1 class="text-2xl">Log in</h1>
      <p v-if="msg" class="rounded-xl bg-signal/10 text-signal font-semibold px-3 py-2" role="alert">{{ msg }}</p>
      <div><label class="label" for="em">Email</label><input id="em" v-model="f.email" type="email" autocomplete="email" class="input" required /><p v-if="errors.email" class="text-signal text-sm mt-1">{{ errors.email[0] }}</p></div>
      <div><label class="label" for="pw">Password</label><input id="pw" v-model="f.password" type="password" autocomplete="current-password" class="input" required /></div>
      <button class="btn-primary w-full" :disabled="busy || !f.email || !f.password">{{ busy ? 'Logging in…' : 'Log in' }}</button>
      <p class="text-center muted text-sm">New here? <router-link to="/register" class="font-bold underline">Create an account</router-link> · <router-link to="/map" class="font-bold underline">Continue as guest</router-link></p>
      <details class="text-xs muted"><summary class="cursor-pointer">Demo accounts (password: password123)</summary>
        admin@biyahetrack.test · operator@… · driver1@… · commuter1@… (all @biyahetrack.test)</details>
    </form>
  </div>
</template>
