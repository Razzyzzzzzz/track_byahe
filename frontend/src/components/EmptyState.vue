<script setup>
import Icon from './Icon.vue'
defineProps({ icon: { type: String, default: 'map' }, title: String, text: String })
</script>
<template>
  <div class="text-center py-10 px-4">
    <div class="mx-auto w-14 h-14 rounded-2xl bg-enamel/30 grid place-items-center mb-3"><Icon :name="icon" :size="28" /></div>
    <p class="font-extrabold text-lg">{{ title }}</p>
    <p class="muted mt-1 max-w-xs mx-auto">{{ text }}</p>
    <div class="mt-4"><slot /></div>
  </div>
</template>
