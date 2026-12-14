<script setup>
import { ref, onMounted, computed } from 'vue'
import { api } from '@/api'
import RoutePlate from '@/components/RoutePlate.vue'
import EmptyState from '@/components/EmptyState.vue'
import Icon from '@/components/Icon.vue'
import { useUi } from '@/stores/ui'
const ui = useUi()
const items = ref([]), history = ref([]), loading = ref(true)
onMounted(async () => {
  try { [items.value, history.value] = await Promise.all([api.favorites(), api.searchHistory()]) } catch (e) { ui.err(e) } finally { loading.value = false }
})
const stops = computed(() => items.value.filter((f) => f.stop_id))
const rts = computed(() => items.value.filter((f) => !f.stop_id))
async function remove(f) { try { await api.delFavorite(f.id); items.value = items.value.filter((x) => x.id !== f.id) } catch (e) { ui.err(e) } }
</script>
<template>
  <div class="page space-y-6">
    <h1 class="text-2xl">Saved</h1>
    <div v-if="loading" class="space-y-2"><div class="skeleton h-16"></div><div class="skeleton h-16"></div></div>
    <EmptyState v-else-if="!items.length" icon="star" title="Nothing saved yet" text="Save the routes and stops you use every day to see them here.">
      <router-link to="/find" class="btn-primary">Find a ride</router-link></EmptyState>
    <template v-else>
      <section v-if="stops.length"><h2 class="text-lg mb-2">Stops</h2>
        <ul class="space-y-2"><li v-for="f in stops" :key="f.id" class="card flex items-center gap-3 !py-3">
          <RoutePlate :code="f.route_code" :color="f.route_color" small />
          <router-link :to="`/stops/${f.stop_id}`" class="flex-1 font-bold leading-tight">{{ f.stop_name }}<br /><span v-if="f.alert_minutes" class="muted text-xs font-semibold"><Icon name="bell" :size="12" /> alert at {{ f.alert_minutes }} min</span></router-link>
          <button class="btn-ghost !px-3" @click="remove(f)" aria-label="Remove"><Icon name="trash" :size="18" /></button></li></ul></section>
      <section v-if="rts.length"><h2 class="text-lg mb-2">Routes</h2>
        <ul class="space-y-2"><li v-for="f in rts" :key="f.id" class="card flex items-center gap-3 !py-3">
          <RoutePlate :code="f.route_code" :color="f.route_color" /><router-link :to="`/routes/${f.route_id}`" class="flex-1 font-bold leading-tight">{{ f.route_name }}</router-link>
          <button class="btn-ghost !px-3" @click="remove(f)" aria-label="Remove"><Icon name="trash" :size="18" /></button></li></ul></section>
    </template>
    <section v-if="history.length"><h2 class="text-lg mb-2">Recent searches</h2>
      <ul class="space-y-1"><li v-for="h in history" :key="h.id"><router-link :to="{ name: 'find', query: { fl: h.from_lat, fg: h.from_lng, tl: h.to_lat, tg: h.to_lng, fn: h.from_label, tn: h.to_label } }" class="flex items-center min-h-[44px] gap-2 font-semibold">↻ {{ h.from_label || 'Origin' }} → {{ h.to_label || 'Destination' }}</router-link></li></ul></section>
  </div>
</template>
