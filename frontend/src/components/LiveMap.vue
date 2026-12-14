<script setup>
import { onMounted, onBeforeUnmount, watch, ref } from 'vue'
import L from 'leaflet'
import 'leaflet.markercluster'
import { TYPE_GLYPH, SEAT_COLOR, ROUTE_CENTER } from '@/utils/vehicle'

const props = defineProps({
  vehicles: { type: Array, default: () => [] },
  polylines: { type: Array, default: () => [] },   // [{ id, points:[[lat,lng]], color, weight, dashed }]
  stops: { type: Array, default: () => [] },       // [{ id, name, lat, lng, color }]
  pins: { type: Array, default: () => [] },        // [{ key, lat, lng, label, color }]
  me: Object,
  selectedId: [Number, String],
  fit: { type: Array, default: () => [] },
})
const emit = defineEmits(['select', 'map-click', 'stop-click', 'ready'])
const el = ref(null)
let map, routeLayer, stopLayer, vehLayer, pinLayer, meMarker, ro, raf = 0
const markers = new Map()   // trip_id -> { m, anim, rot, lastHeading }

const iconFor = (v) => L.divIcon({
  className: '', iconSize: [44, 44], iconAnchor: [22, 22],
  html: `<div class="vm"><div class="arrow"></div><div class="badge">${TYPE_GLYPH[v.type] || '🚐'}</div><span class="seat"></span></div>`,
})
const shortest = (from, to) => ((((to - from) % 360) + 540) % 360) - 180

function paint(rec, v) {
  const root = rec.m.getElement()?.querySelector('.vm'); if (!root) return
  root.style.setProperty('--c', v.route_color || '#F5B700')
  root.querySelector('.seat').style.background = SEAT_COLOR[v.seat_status] || '#999'
  rec.rot += shortest(rec.lastHeading, v.heading || 0); rec.lastHeading = v.heading || 0
  root.querySelector('.arrow').style.transform = `rotate(${rec.rot}deg)`
  root.classList.toggle('sel', String(v.trip_id) === String(props.selectedId))
  root.classList.toggle('stale', v.conn === 'offline')
}
function loop(now) {
  let active = false
  for (const rec of markers.values()) {
    if (!rec.anim) continue
    const k = Math.min(1, (now - rec.anim.start) / rec.anim.dur)
    rec.m.setLatLng([rec.anim.from[0] + (rec.anim.to[0] - rec.anim.from[0]) * k, rec.anim.from[1] + (rec.anim.to[1] - rec.anim.from[1]) * k])
    if (k >= 1) rec.anim = null; else active = true
  }
  raf = active ? requestAnimationFrame(loop) : 0
}
function syncVehicles() {
  if (!map) return
  const seen = new Set()
  for (const v of props.vehicles) {
    seen.add(v.trip_id)
    let rec = markers.get(v.trip_id)
    if (!rec) {
      const m = L.marker([v.lat, v.lng], { icon: iconFor(v), zIndexOffset: 500, keyboard: true, title: v.plate_no }).addTo(vehLayer)
      m.on('click', () => emit('select', markers.get(v.trip_id)?.v || v))
      rec = { m, anim: null, rot: v.heading || 0, lastHeading: v.heading || 0, v }
      markers.set(v.trip_id, rec)
    } else {
      const cur = rec.m.getLatLng()
      if (Math.abs(cur.lat - v.lat) > 1e-7 || Math.abs(cur.lng - v.lng) > 1e-7) {
        rec.anim = { from: [cur.lat, cur.lng], to: [v.lat, v.lng], start: performance.now(), dur: 2800 }   // smooth glide between GPS fixes
        if (!raf) raf = requestAnimationFrame(loop)
      }
    }
    rec.v = v; paint(rec, v)
  }
  for (const [id, rec] of markers) if (!seen.has(id)) { vehLayer.removeLayer(rec.m); markers.delete(id) }
}
function drawRoutes() {
  if (!map) return
  routeLayer.clearLayers()
  for (const p of props.polylines) {
    if (!p.points?.length) continue
    L.polyline(p.points, { color: '#10201F', weight: (p.weight || 5) + 3, opacity: .25 }).addTo(routeLayer)
    L.polyline(p.points, { color: p.color || '#F5B700', weight: p.weight || 5, opacity: .95, dashArray: p.dashed ? '8 8' : null }).addTo(routeLayer)
  }
}
function drawStops() {
  if (!map) return
  stopLayer.clearLayers()
  for (const s of props.stops) {
    const m = L.marker([s.lat, s.lng], { icon: L.divIcon({ className: '', iconSize: [14, 14], iconAnchor: [7, 7], html: `<div class="stop-pin" style="--c:${s.color || '#10201F'}"></div>` }) })
    m.bindTooltip(s.name, { direction: 'top', offset: [0, -6] })
    m.on('click', () => emit('stop-click', s))
    stopLayer.addLayer(m)
  }
}
function drawPins() {
  if (!map) return
  pinLayer.clearLayers()
  for (const p of props.pins) {
    const m = L.marker([p.lat, p.lng], { zIndexOffset: 900, icon: L.divIcon({ className: '', iconSize: [34, 42], iconAnchor: [17, 40],
      html: `<svg width="34" height="42" viewBox="0 0 34 42"><path d="M17 41C17 41 2 26 2 15a15 15 0 0 1 30 0c0 11-15 26-15 26z" fill="${p.color || '#D7263D'}" stroke="#10201F" stroke-width="2.5"/><text x="17" y="21" text-anchor="middle" font-size="13" font-weight="800" fill="#fff" font-family="sans-serif">${p.label || ''}</text></svg>` }) })
    pinLayer.addLayer(m)
  }
}
function drawMe() {
  if (!map) return
  if (!props.me) { if (meMarker) { map.removeLayer(meMarker); meMarker = null } return }
  const ll = [props.me.lat, props.me.lng]
  if (!meMarker) meMarker = L.marker(ll, { icon: L.divIcon({ className: '', iconSize: [16, 16], iconAnchor: [8, 8], html: '<div class="me-dot"></div>' }), interactive: false, zIndexOffset: 1000 }).addTo(map)
  else meMarker.setLatLng(ll)
}
function doFit() {
  if (!map || !props.fit?.length) return
  map.fitBounds(L.latLngBounds(props.fit), { padding: [48, 48], maxZoom: 16 })
}
onMounted(() => {
  map = L.map(el.value, { zoomControl: false, attributionControl: true, tap: true }).setView(ROUTE_CENTER, 14)
  L.control.zoom({ position: 'topright' }).addTo(map)
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap contributors' }).addTo(map)
  routeLayer = L.layerGroup().addTo(map)
  stopLayer = L.markerClusterGroup({ showCoverageOnHover: false, disableClusteringAtZoom: 15, maxClusterRadius: 40 }).addTo(map)
  vehLayer = L.layerGroup().addTo(map)
  pinLayer = L.layerGroup().addTo(map)
  map.on('click', (e) => emit('map-click', e.latlng))
  ro = new ResizeObserver(() => map.invalidateSize()); ro.observe(el.value)
  drawRoutes(); drawStops(); drawPins(); drawMe(); syncVehicles(); doFit()
  emit('ready', map)
})
onBeforeUnmount(() => { cancelAnimationFrame(raf); ro?.disconnect(); map?.remove(); markers.clear() })
watch(() => props.vehicles, syncVehicles)
watch(() => props.selectedId, () => { for (const r of markers.values()) paint(r, r.v) })
watch(() => props.polylines, drawRoutes, { deep: true })
watch(() => props.stops, drawStops, { deep: true })
watch(() => props.pins, drawPins, { deep: true })
watch(() => props.me, drawMe, { deep: true })
watch(() => props.fit, doFit, { deep: true })
defineExpose({ getMap: () => map, flyTo: (lat, lng, z = 16) => map?.flyTo([lat, lng], z, { duration: .6 }), L })
</script>
<template><div ref="el" class="w-full h-full min-h-[240px]" role="application" aria-label="Map"></div></template>
