import { ref } from 'vue'

/** IndexedDB-backed queue for GPS points captured while offline; flushed in batches when back online. */
const DB = 'biyahetrack', STORE = 'gps-queue'
const open = () => new Promise((res, rej) => {
  const r = indexedDB.open(DB, 1)
  r.onupgradeneeded = () => r.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true })
  r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error)
})
const tx = async (mode, fn) => {
  const db = await open()
  return new Promise((res, rej) => {
    const t = db.transaction(STORE, mode); const out = fn(t.objectStore(STORE))
    t.oncomplete = () => { db.close(); res(out?.result) }; t.onerror = () => { db.close(); rej(t.error) }
  })
}

export function useOfflineQueue() {
  const size = ref(0)
  const mem = []                       // fallback when IndexedDB is unavailable (private mode)
  const refresh = async () => { try { size.value = (await tx('readonly', (s) => s.count())) ?? mem.length } catch { size.value = mem.length } }
  const push = async (p) => { try { await tx('readwrite', (s) => s.add(p)) } catch { mem.push(p) } await refresh() }
  const all = async (limit = 150) => {
    try {
      const rows = await new Promise(async (res, rej) => {
        const db = await open(); const out = []
        const r = db.transaction(STORE).objectStore(STORE).openCursor()
        r.onsuccess = () => { const c = r.result; if (c && out.length < limit) { out.push(c.value); c.continue() } else { db.close(); res(out) } }
        r.onerror = () => rej(r.error)
      })
      return rows
    } catch { return mem.slice(0, limit) }
  }
  const remove = async (ids) => {
    try { await tx('readwrite', (s) => ids.forEach((id) => s.delete(id))) } catch { mem.splice(0, ids.length) }
    await refresh()
  }
  const clear = async () => { try { await tx('readwrite', (s) => s.clear()) } catch { mem.length = 0 } await refresh() }
  return { size, push, all, remove, clear, refresh }
}
