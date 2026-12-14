export const timeAgo = (sec) => {
  sec = Math.max(0, Math.round(sec))
  if (sec < 60) return `${sec} second${sec === 1 ? '' : 's'} ago`
  const m = Math.floor(sec / 60)
  if (m < 60) return `${m} min ago`
  const h = Math.floor(m / 60)
  return `${h} hr ago`
}
export const fmtEta = (sec) => {
  if (sec == null) return '—'
  if (sec < 45) return 'Arriving'
  const m = Math.round(sec / 60)
  return m < 60 ? `${m} min` : `${Math.floor(m / 60)} hr ${m % 60} min`
}
export const peso = (n) => '₱' + Number(n ?? 0).toFixed(2)
export const km = (n) => `${Number(n ?? 0).toFixed(1)} km`
export const fmtDateTime = (s) => (s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—')
export const fmtDate = (s) => (s ? new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—')
export const toLocalInput = (d = new Date()) => {
  const p = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
}
export function haversine(a, b, c, d) {
  const R = 6371.0088, rad = Math.PI / 180
  const dp = (c - a) * rad, dl = (d - b) * rad
  const x = Math.sin(dp / 2) ** 2 + Math.cos(a * rad) * Math.cos(c * rad) * Math.sin(dl / 2) ** 2
  return 2 * R * Math.asin(Math.min(1, Math.sqrt(x)))
}
export function fareFor(route, kmRide, discount, baseKm = 4, pct = 20) {
  let f = Number(route.base_fare) + Number(route.per_km_fare) * Math.max(0, kmRide - baseKm)
  if (discount) f *= 1 - pct / 100
  return Math.round(f * 100) / 100
}
export const download = (res, fallback) => {
  const cd = res.headers['content-disposition'] || ''
  const name = (cd.match(/filename="?([^"]+)"?/) || [])[1] || fallback
  const url = URL.createObjectURL(res.data)
  const a = document.createElement('a'); a.href = url; a.download = name; a.click()
  setTimeout(() => URL.revokeObjectURL(url), 2000)
}
