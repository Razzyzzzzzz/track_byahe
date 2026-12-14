import { defineStore } from 'pinia'
import { api } from '@/api'

export const useRoutes = defineStore('routes', {
  state: () => ({ list: [], loaded: false, loading: false, details: {} }),
  actions: {
    async load(force = false) {
      if ((this.loaded && !force) || this.loading) return
      this.loading = true
      try { this.list = await api.routes(); this.loaded = true } finally { this.loading = false }
    },
    async detail(id) {
      if (!this.details[id]) this.details[id] = await api.route(id)
      return this.details[id]
    },
  },
})
