import { defineStore } from 'pinia'
import { api } from '@/api'
import { setCsrf } from '@/api/http'
import { useUi } from './ui'

export const HOME = { admin: '/admin', driver: '/driver', operator: '/operator', commuter: '/map' }

export const useAuth = defineStore('auth', {
  state: () => ({ user: null, ready: false, unread: 0 }),
  getters: {
    role: (s) => s.user?.role || 'guest',
    isAdmin() { return this.role === 'admin' },
    isDriver() { return this.role === 'driver' },
    pendingDriver: (s) => s.user?.role === 'driver' && s.user?.status === 'pending',
    home() { return HOME[this.role] || '/map' },
  },
  actions: {
    async init() {
      if (this.ready) return
      try {
        const d = await api.csrf()
        setCsrf(d.csrf_token); this.user = d.user
        if (d.user?.language) useUi().setLang(d.user.language)
      } catch { /* offline: stay guest */ }
      this.ready = true
    },
    async login(email, password) {
      const d = await api.login({ email, password })
      setCsrf(d.csrf_token); this.user = d.user
      if (d.user.language) useUi().setLang(d.user.language)
      return d.user
    },
    async register(payload) {
      const d = await api.register(payload)
      setCsrf(d.csrf_token); this.user = d.user
      return d.user
    },
    async logout() {
      try { await api.logout() } catch { /* ignore */ }
      this.user = null; this.unread = 0
      try { const d = await api.csrf(); setCsrf(d.csrf_token) } catch { /* ignore */ }
    },
  },
})
