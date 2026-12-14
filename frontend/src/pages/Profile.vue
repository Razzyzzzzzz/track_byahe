<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { api } from '@/api'
import { useI18n } from '@/i18n'
const auth = useAuth(), ui = useUi(), router = useRouter(), { t } = useI18n()
const f = ref({ name: auth.user.name, phone: auth.user.phone || '', language: auth.user.language })
const pw = ref({ current_password: '', new_password: '' }), errors = ref({}), busy = ref(false)
async function save() {
  busy.value = true; errors.value = {}
  try { const d = await api.updateMe({ name: f.value.name, phone: f.value.phone || null, language: f.value.language }); auth.user = d.user; ui.setLang(d.user.language); ui.ok('Profile saved.') }
  catch (e) { errors.value = e.errors; ui.err(e) } finally { busy.value = false }
}
async function changePw() {
  try { await api.changePassword(pw.value); pw.value = { current_password: '', new_password: '' }; ui.ok('Password changed.') } catch (e) { ui.err(e) }
}
async function out() { await auth.logout(); router.push('/') }
</script>
<template>
  <div class="page space-y-5">
    <h1 class="text-2xl">{{ t('profile') }}</h1>
    <p class="muted -mt-3">{{ auth.user.email }} · {{ auth.user.role }}<span v-if="auth.pendingDriver" class="text-signal font-bold"> · {{ t('approval_pending') }}</span></p>
    <form class="card space-y-3" @submit.prevent="save">
      <div><label class="label" for="n">{{ t('name') }}</label><input id="n" v-model="f.name" class="input" /></div>
      <div><label class="label" for="p">{{ t('phone') }}</label><input id="p" v-model="f.phone" class="input" inputmode="tel" /><p class="text-signal text-sm">{{ errors.phone?.[0] }}</p></div>
      <div><label class="label" for="l">{{ t('language') }}</label><select id="l" v-model="f.language" class="input"><option value="en">English</option><option value="fil">Filipino</option></select></div>
      <button class="btn-primary w-full" :disabled="busy">{{ t('save') }}</button>
    </form>
    <div class="card flex items-center"><span class="flex-1 font-bold">{{ t('dark_mode') }}</span><button class="btn-ghost" role="switch" :aria-checked="ui.dark" @click="ui.setDark(!ui.dark)">{{ ui.dark ? 'On' : 'Off' }}</button></div>
    <router-link v-if="auth.role === 'commuter'" to="/report" class="card flex items-center font-bold">{{ t('rate_trip') }} · {{ t('report_issue') }} · {{ t('lost_found') }} <span class="ml-auto">›</span></router-link>
    <form class="card space-y-3" @submit.prevent="changePw">
      <h2 class="text-lg">Change password</h2>
      <input v-model="pw.current_password" type="password" class="input" placeholder="Current password" autocomplete="current-password" />
      <input v-model="pw.new_password" type="password" class="input" placeholder="New password (8+ characters)" autocomplete="new-password" />
      <button class="btn-dark w-full" :disabled="!pw.current_password || pw.new_password.length < 8">Update password</button>
    </form>
    <button class="btn-ghost w-full" @click="out">{{ t('logout') }}</button>
  </div>
</template>
