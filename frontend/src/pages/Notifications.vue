<script setup>
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import { useAuth } from '@/stores/auth'
import { useUi } from '@/stores/ui'
import EmptyState from '@/components/EmptyState.vue'
import Icon from '@/components/Icon.vue'
import { fmtDateTime } from '@/utils/format'
import { useI18n } from '@/i18n'
const auth = useAuth(), ui = useUi(), { t } = useI18n()
const items = ref([]), loading = ref(true), perm = ref('Notification' in window ? Notification.permission : 'unsupported')
async function load() { try { const d = await api.notifications(); items.value = d.items; auth.unread = d.unread } catch (e) { ui.err(e) } finally { loading.value = false } }
onMounted(load)
async function readAll() { try { await api.readNotifications(); auth.unread = 0; items.value = items.value.map((n) => ({ ...n, is_read: 1 })) } catch (e) { ui.err(e) } }
async function ask() { perm.value = await Notification.requestPermission() }
</script>
<template>
  <div class="page space-y-4">
    <div class="flex items-center"><h1 class="text-2xl flex-1">{{ t('alerts') }}</h1><button class="btn-ghost" @click="readAll" :disabled="!auth.unread">{{ t('mark_read') }}</button></div>
    <div v-if="perm === 'default'" class="card flex items-center gap-3"><Icon name="bell" /><p class="flex-1 text-sm">Get arrival alerts as phone notifications while the app is open.</p><button class="btn-dark" @click="ask">Allow</button></div>
    <div v-if="loading" class="space-y-2"><div class="skeleton h-16"></div><div class="skeleton h-16"></div></div>
    <EmptyState v-else-if="!items.length" icon="bell" :title="t('nothing_yet')" text="Arrival alerts, report updates and approvals will appear here." />
    <ul v-else class="space-y-2">
      <li v-for="n in items" :key="n.id" class="card !py-3 flex gap-3" :class="!n.is_read && 'border-enamel border-2'">
        <Icon :name="n.type === 'sos' ? 'alert' : n.type.startsWith('arrival') ? 'clock' : 'bell'" class="mt-0.5 shrink-0" />
        <div class="flex-1"><p class="font-bold">{{ n.title }}</p><p class="text-sm">{{ n.body }}</p><p class="muted text-xs mt-1">{{ fmtDateTime(n.created_at) }}</p></div>
      </li>
    </ul>
  </div>
</template>
