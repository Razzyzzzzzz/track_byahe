<script setup>
import Icon from './Icon.vue'
defineProps({ modelValue: Boolean, title: String })
defineEmits(['update:modelValue'])
</script>
<template>
  <Transition name="sheet">
    <section v-if="modelValue" class="absolute inset-x-0 bottom-0 z-[1100] md:left-4 md:right-auto md:bottom-4 md:w-[400px] bg-white dark:bg-night2 rounded-t-3xl md:rounded-2xl border border-ink/10 dark:border-white/10 shadow-2xl max-h-[72%] overflow-y-auto safe-b" role="dialog" :aria-label="title">
      <div class="sticky top-0 bg-white dark:bg-night2 z-10 pt-2 px-4 pb-1 flex items-center justify-between">
        <div class="mx-auto md:hidden w-10 h-1.5 rounded-full bg-ink/20 dark:bg-white/20 absolute left-1/2 -translate-x-1/2 top-2"></div>
        <h2 class="text-lg pt-3">{{ title }}</h2>
        <button class="btn-ghost !min-h-[36px] !px-2 mt-2" @click="$emit('update:modelValue', false)" aria-label="Close"><Icon name="x" :size="18" /></button>
      </div>
      <div class="px-4 pb-4"><slot /></div>
    </section>
  </Transition>
</template>
<style scoped>
.sheet-enter-active, .sheet-leave-active { transition: transform .22s ease, opacity .22s ease; }
.sheet-enter-from, .sheet-leave-to { transform: translateY(24px); opacity: 0; }
</style>
