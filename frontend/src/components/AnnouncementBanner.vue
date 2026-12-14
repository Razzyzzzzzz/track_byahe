<script setup>
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import Icon from './Icon.vue'
const props = defineProps({ routeId: [Number, String] })
const items = ref([]); const hidden = ref(new Set())
onMounted(async () => { try { items.value = await api.announcements(props.routeId || undefined) } catch { /* optional */ } })
</script>
<template>
  <div v-for="a in items.filter((x) => !hidden.has(x.id))" :key="a.id" class="bg-enamel text-ink px-4 py-2 flex items-start gap-2 border-b-2 border-ink" role="status">
    <Icon name="mega" :size="20" class="mt-0.5 shrink-0" />
    <p class="flex-1 text-sm"><b>{{ a.title }}</b> <span v-if="a.route_code" class="font-bold">({{ a.route_code }})</span> — {{ a.body }}</p>
    <button class="shrink-0 w-8 h-8 grid place-items-center" aria-label="Dismiss" @click="hidden = new Set([...hidden, a.id])"><Icon name="x" :size="16" /></button>
  </div>
</template>
