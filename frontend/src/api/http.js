import axios from 'axios'

let csrf = ''
export const setCsrf = (t) => { csrf = t || '' }

export const http = axios.create({ baseURL: import.meta.env.VITE_API_BASE || '/api', withCredentials: true, timeout: 20000 })
export const API_BASE = http.defaults.baseURL

http.interceptors.request.use((c) => {
  if (c.method && c.method.toLowerCase() !== 'get' && csrf) c.headers['X-CSRF-Token'] = csrf
  return c
})
http.interceptors.response.use(
  (r) => r,
  async (err) => {
    const res = err.response
    if (res?.status === 419 && !err.config._retried) {            // CSRF token rotated/expired: refresh once and retry
      err.config._retried = true
      const r = await http.get('/csrf')
      setCsrf(r.data.data.csrf_token)
      return http(err.config)
    }
    const e = new Error(res?.data?.message || (err.code === 'ECONNABORTED' ? 'The request timed out.' : 'Cannot reach the server. Check your connection.'))
    e.status = res?.status
    e.errors = res?.data?.errors || {}
    e.network = !res
    return Promise.reject(e)
  }
)
const unwrap = (r) => r.data.data
export const get = (u, params) => http.get(u, { params }).then(unwrap)
export const post = (u, body, cfg) => http.post(u, body, cfg).then(unwrap)
export const patch = (u, body) => http.patch(u, body).then(unwrap)
export const del = (u) => http.delete(u).then(unwrap)
export const blob = (u, params) => http.get(u, { params, responseType: 'blob' }).then((r) => r)
