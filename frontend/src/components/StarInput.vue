<script setup>
defineProps({ modelValue: Number })
defineEmits(['update:modelValue'])
</script>
<template>
  <div class="flex gap-1" role="radiogroup" aria-label="Stars">
    <button v-for="n in 5" :key="n" type="button" role="radio" :aria-checked="modelValue === n" :aria-label="n + ' stars'" @click="$emit('update:modelValue', n)"
      class="w-11 h-11 grid place-items-center rounded-xl text-3xl leading-none" :class="n <= modelValue ? 'text-enamel' : 'text-ink/25 dark:text-white/25'">★</button>
  </div>
</template>
