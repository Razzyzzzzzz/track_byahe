<script setup>
import { SEAT_COLOR } from '@/utils/vehicle'
import { useI18n } from '@/i18n'
defineProps({ status: String })
const { t } = useI18n()
</script>
<template>
  <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold border border-ink/15 dark:border-white/20">
    <span class="w-2.5 h-2.5 rounded-full" :style="{ background: SEAT_COLOR[status] }"></span>{{ t(status) }}
  </span>
</template>
