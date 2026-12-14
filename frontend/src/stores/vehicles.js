import { defineStore } from 'pinia'

export const useVehicles = defineStore('vehicles', {
  state: () => ({
    items: [], mode: 'connecting', lastUpdate: 0,
    filters: { type: '', route_id: '', only_available: false },
  }),
  getters: {
    filtered(s) {
      return s.items.filter((v) =>
        (!s.filters.type || v.type === s.filters.type) &&
        (!s.filters.route_id || String(v.route_id) === String(s.filters.route_id)) &&
        (!s.filters.only_available || v.seat_status !== 'full'))
    },
  },
  actions: {
    set(list) { this.items = list; this.lastUpdate = Date.now() },
  },
})
