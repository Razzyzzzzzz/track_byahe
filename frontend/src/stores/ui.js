import { defineStore } from 'pinia'

let toastId = 1
export const useUi = defineStore('ui', {
  state: () => ({
    toasts: [],
    dark: document.documentElement.classList.contains('dark'),
    lang: localStorage.getItem('bt-lang') || 'en',
    config: { location_interval_sec: 4, offline_threshold_sec: 60, discount_percent: 20, base_km: 4 },
  }),
  actions: {
    toast(message, kind = 'info', ms = 3800) {
      const id = toastId++
      this.toasts.push({ id, message, kind })
      setTimeout(() => this.dismiss(id), ms)
    },
    ok(m) { this.toast(m, 'ok') },
    err(e) { this.toast(typeof e === 'string' ? e : e?.message || 'Something went wrong.', 'err', 5200) },
    dismiss(id) { this.toasts = this.toasts.filter((t) => t.id !== id) },
    setDark(v) {
      this.dark = v
      document.documentElement.classList.toggle('dark', v)
      localStorage.setItem('bt-theme', v ? 'dark' : 'light')
    },
    setLang(l) { this.lang = l; localStorage.setItem('bt-lang', l); document.documentElement.lang = l === 'fil' ? 'fil' : 'en' },
  },
})
