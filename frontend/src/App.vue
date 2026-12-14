<script setup>
import { onMounted } from 'vue'
import ToastHost from '@/components/ToastHost.vue'
import { api } from '@/api'
import { useUi } from '@/stores/ui'
const ui = useUi()
onMounted(async () => { try { ui.config = { ...ui.config, ...(await api.config()) } } catch { /* defaults */ } })
</script>
<template>
  <router-view />
  <ToastHost />
</template>
