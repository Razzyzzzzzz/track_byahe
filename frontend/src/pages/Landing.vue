<script setup>
import RoutePlate from '@/components/RoutePlate.vue'
import { useUi } from '@/stores/ui'
const ui = useUi()
</script>
<template>
  <div class="min-h-dvh flex flex-col bg-enamel text-ink">
    <header class="max-w-3xl mx-auto w-full px-4 h-16 flex items-center gap-2 safe-t">
      <img src="/icon.svg" alt="" class="w-9 h-9 rounded-xl border-2 border-ink" /><b class="text-xl mr-auto">BiyaheTrack</b>
      <button class="w-11 h-11 rounded-xl font-extrabold text-sm hover:bg-ink/10" @click="ui.setLang(ui.lang === 'en' ? 'fil' : 'en')">{{ ui.lang === 'en' ? 'EN' : 'FIL' }}</button>
      <router-link to="/login" class="btn-dark">Log in</router-link>
    </header>
    <main class="flex-1 max-w-3xl mx-auto w-full px-4 pt-6 pb-10">
      <h1 class="text-5xl sm:text-7xl leading-[.95] max-w-xl">Alamin kung nasaan na ang sasakyan mo.</h1>
      <p class="mt-5 text-lg max-w-lg font-medium">Live jeepney, tricycle, van and bus positions for towns without a ride-hailing app. See seats, fare and arrival time before you leave the house.</p>
      <div class="mt-7 flex flex-wrap gap-3">
        <router-link to="/map" class="btn-dark text-lg !px-6">Open live map</router-link>
        <router-link to="/register" class="btn border-2 border-ink text-lg !px-6">Create account</router-link>
      </div>
      <ul class="mt-12 space-y-5 max-w-lg">
        <li class="flex gap-4 items-start"><RoutePlate code="LIVE" color="#10201F" class="mt-1 shrink-0" /><p><b>Moving markers, not guesses.</b> Vehicles glide along their route and show how many seconds ago they reported.</p></li>
        <li class="flex gap-4 items-start"><RoutePlate code="UPUAN" color="#D7263D" class="mt-1 shrink-0" /><p><b>Empty, few seats or full.</b> Drivers tap one big button; you skip the packed ones.</p></li>
        <li class="flex gap-4 items-start"><RoutePlate code="₱ + ETA" color="#0B6E6E" class="mt-1 shrink-0" /><p><b>Fare and wait time up front.</b> Student, senior and PWD discount included.</p></li>
      </ul>
      <p class="mt-12 font-semibold">Driver or TODA officer? <router-link to="/register?role=driver" class="underline">Apply to broadcast your trips</router-link>.</p>
    </main>
  </div>
</template>
