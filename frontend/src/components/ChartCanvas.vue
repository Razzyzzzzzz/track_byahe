<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { Chart, registerables } from 'chart.js'
Chart.register(...registerables)
const props = defineProps({ type: { type: String, default: 'bar' }, labels: Array, datasets: Array, options: Object, height: { type: Number, default: 220 } })
const el = ref(null); let chart
const build = () => {
  chart?.destroy()
  const dark = document.documentElement.classList.contains('dark')
  Chart.defaults.color = dark ? '#cbd5d3' : '#10201F'
  chart = new Chart(el.value, { type: props.type, data: { labels: props.labels, datasets: props.datasets },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: props.datasets?.length > 1 } }, ...props.options } })
}
onMounted(build)
watch(() => [props.labels, props.datasets], build, { deep: true })
onBeforeUnmount(() => chart?.destroy())
</script>
<template><div :style="{ height: height + 'px' }"><canvas ref="el"></canvas></div></template>
