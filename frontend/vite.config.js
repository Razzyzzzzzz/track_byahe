import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  // Dev proxy: the browser talks to http://localhost:5173/api/... so cookies are same-site and no CORS is needed.
  const target = env.VITE_PROXY_TARGET || 'http://localhost/biyahetrack-backend/public'
  return {
    plugins: [vue()],
    resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
    server: { port: 5173, allowedHosts: true, proxy: { '/api': { target, changeOrigin: true, cookieDomainRewrite: '' } } },
    build: { chunkSizeWarningLimit: 900 },
  }
})
