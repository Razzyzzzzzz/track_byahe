<script setup>
import { computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import { useI18n } from '@/i18n'
import { api } from '@/api'
import Icon from '@/components/Icon.vue'
import AnnouncementBanner from '@/components/AnnouncementBanner.vue'

const auth = useAuth(), ui = useUi(), route = useRoute(), router = useRouter()
const { t } = useI18n()

const nav = computed(() => {
  const r = auth.role
  if (r === 'driver') return [['/driver', 'drive', 'drive'], ['/map', 'map', 'map'], ['/driver/history', 'history', 'clock'], ['/profile', 'profile', 'user']]
  if (r === 'operator') return [['/operator', 'fleet', 'users'], ['/map', 'map', 'map'], ['/find', 'find', 'search'], ['/profile', 'profile', 'user']]
  if (r === 'admin') return [['/admin', 'admin', 'shield'], ['/map', 'map', 'map'], ['/find', 'find', 'search'], ['/profile', 'profile', 'user']]
  if (r === 'commuter') return [['/map', 'map', 'map'], ['/find', 'find', 'search'], ['/favorites', 'favorites', 'star'], ['/profile', 'profile', 'user']]
  return [['/map', 'map', 'map'], ['/find', 'find', 'search'], ['/login', 'login', 'user']]
})

let timer, seen = 0
async function pollNotes() {
  if (!auth.user || document.hidden) return
  try {
    const d = await api.notifications()
    auth.unread = d.unread
    const fresh = d.items.filter((n) => n.id > seen && !n.is_read)
    if (seen && 'Notification' in window && Notification.permission === 'granted') {
      fresh.slice(0, 3).forEach((n) => new Notification(n.title, { body: n.body, icon: '/icon.svg', tag: n.type }))
    }
    if (d.items.length) seen = Math.max(seen, ...d.items.map((n) => n.id))
  } catch { /* ignore */ }
}
onMounted(() => { pollNotes(); timer = setInterval(pollNotes, 20000) })
onBeforeUnmount(() => clearInterval(timer))
watch(() => auth.user?.id, () => { seen = 0; pollNotes() })
const toggleLang = () => ui.setLang(ui.lang === 'en' ? 'fil' : 'en')
</script>

<template>
  <div class="h-dvh flex flex-col">
    <header class="safe-t bg-enamel text-ink border-b-2 border-ink shrink-0">
      <div class="h-14 px-3 flex items-center gap-2 max-w-5xl mx-auto w-full">
        <router-link :to="auth.user ? auth.home : '/'" class="flex items-center gap-2 font-extrabold text-xl tracking-tight mr-auto">
          <img src="/icon.svg" alt="" class="w-8 h-8 rounded-lg border-2 border-ink" />BiyaheTrack
        </router-link>
        <button class="w-11 h-11 grid place-items-center rounded-xl font-extrabold text-sm hover:bg-ink/10" @click="toggleLang" :aria-label="t('language')">{{ ui.lang === 'en' ? 'EN' : 'FIL' }}</button>
        <button class="w-11 h-11 grid place-items-center rounded-xl hover:bg-ink/10" @click="ui.setDark(!ui.dark)" :aria-label="t('dark_mode')"><Icon :name="ui.dark ? 'sun' : 'moon'" /></button>
        <router-link v-if="auth.user" to="/notifications" class="relative w-11 h-11 grid place-items-center rounded-xl hover:bg-ink/10" :aria-label="t('alerts')">
          <Icon name="bell" /><span v-if="auth.unread" class="absolute top-1.5 right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-signal text-white text-[11px] font-bold grid place-items-center">{{ auth.unread > 9 ? '9+' : auth.unread }}</span>
        </router-link>
      </div>
    </header>
    <AnnouncementBanner />
    <main class="flex-1 min-h-0 relative" :class="route.meta.full ? 'overflow-hidden' : 'overflow-y-auto'">
      <router-view v-slot="{ Component }"><component :is="Component" /></router-view>
    </main>
    <nav class="shrink-0 bg-white dark:bg-night2 border-t border-ink/15 dark:border-white/10 safe-b" aria-label="Main">
      <ul class="flex max-w-xl mx-auto">
        <li v-for="[to, label, icon] in nav" :key="to" class="flex-1">
          <router-link :to="to" class="flex flex-col items-center justify-center gap-0.5 h-16 text-xs font-bold muted" active-class="" exact-active-class="!text-ink dark:!text-enamel">
            <Icon :name="icon" /><span>{{ t(label) }}</span>
          </router-link>
        </li>
      </ul>
    </nav>
  </div>
</template>
