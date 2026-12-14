<script setup>
import { computed } from 'vue'
const props = defineProps({ route: Object, code: String, color: String, small: Boolean })
const c = computed(() => props.color || props.route?.color || props.route?.route_color || '#F5B700')
const label = computed(() => props.code || props.route?.code || props.route?.route_code || '—')
const fg = computed(() => {
  const h = c.value.replace('#', ''); const n = parseInt(h, 16)
  const l = (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255
  return l > 0.6 ? '#10201F' : '#FFFFFF'
})
</script>
<template>
  <span class="inline-flex items-center gap-1.5 rounded-md border-2 border-ink dark:border-white/80 font-extrabold tracking-tight leading-none shadow-[2px_2px_0_0_#10201F] dark:shadow-[2px_2px_0_0_rgba(255,255,255,.7)]"
    :class="small ? 'px-1.5 py-1 text-xs' : 'px-2.5 py-1.5 text-sm'" :style="{ background: c, color: fg }">
    <span class="w-1.5 h-1.5 rounded-full" :style="{ background: fg, opacity: .7 }"></span>{{ label }}<span class="w-1.5 h-1.5 rounded-full" :style="{ background: fg, opacity: .7 }"></span>
  </span>
</template>
