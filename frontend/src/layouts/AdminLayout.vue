<script setup>
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { useRouter } from 'vue-router'
import Icon from '@/components/Icon.vue'
const auth = useAuth(), ui = useUi(), router = useRouter()
const tabs = [['/admin', 'Dashboard', 'home', true], ['/admin/routes', 'Routes', 'route'], ['/admin/people', 'People', 'users'], ['/admin/reports', 'Reports', 'flag'], ['/admin/analytics', 'Analytics', 'chart'], ['/admin/trips', 'Trips', 'list'], ['/admin/announcements', 'Announcements', 'mega'], ['/admin/settings', 'Settings', 'gear']]
const out = async () => { await auth.logout(); router.push('/login') }
</script>
<template>
  <div class="min-h-dvh flex flex-col">
    <header class="bg-ink text-white safe-t">
      <div class="max-w-6xl mx-auto px-3 h-14 flex items-center gap-2">
        <img src="/icon.svg" class="w-8 h-8 rounded-lg" alt="" /><b class="text-lg mr-auto">BiyaheTrack Admin</b>
        <router-link to="/map" class="btn-ghost !text-white !border-white/30 !min-h-[36px] text-sm">Live map</router-link>
        <button class="w-10 h-10 grid place-items-center" @click="ui.setDark(!ui.dark)" aria-label="Toggle dark mode"><Icon :name="ui.dark ? 'sun' : 'moon'" /></button>
        <button class="btn-ghost !text-white !border-white/30 !min-h-[36px] text-sm" @click="out">Log out</button>
      </div>
      <nav class="max-w-6xl mx-auto overflow-x-auto flex gap-1 px-2 pb-2" aria-label="Admin">
        <router-link v-for="[to, label] in tabs" :key="to" :to="to" class="px-3 min-h-[40px] flex items-center rounded-lg text-sm font-bold whitespace-nowrap text-white/70" active-class="" exact-active-class="!bg-enamel !text-ink">{{ label }}</router-link>
      </nav>
    </header>
    <main class="flex-1 max-w-6xl mx-auto w-full p-3 sm:p-4"><router-view /></main>
  </div>
</template>
