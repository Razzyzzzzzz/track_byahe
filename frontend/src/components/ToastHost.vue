<script setup>
import { useUi } from '@/stores/ui'
const ui = useUi()
</script>
<template>
  <div class="fixed top-3 inset-x-3 z-[3000] flex flex-col items-center gap-2 pointer-events-none safe-t" aria-live="polite">
    <button v-for="t in ui.toasts" :key="t.id" @click="ui.dismiss(t.id)"
      class="pointer-events-auto max-w-md w-full text-left rounded-xl px-4 py-3 font-semibold shadow-lg border-2"
      :class="t.kind === 'err' ? 'bg-signal text-white border-ink' : t.kind === 'ok' ? 'bg-harbor text-white border-ink' : 'bg-white text-ink border-ink'">
      {{ t.message }}
    </button>
  </div>
</template>
