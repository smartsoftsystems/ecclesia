import { reactive } from 'vue'
import { api, errorMessage } from './api'
import { deviceId } from './config'
import { clearEntityData, db, ENTITIES, getMeta, setMeta } from './db'
import { useOrgStore } from '../stores/org'

let metaFetched = false
async function fetchMeta() {
  if (metaFetched) return
  const { data } = await api.get('/sync/meta')
  const levels = Object.fromEntries(data.levels.map((l) => [l.rank, l.label]))
  await setMeta('levels', levels)
  await setMeta('currency', data.currency)
  const org = useOrgStore()
  org.levels = levels
  org.currency = data.currency
  metaFetched = true
}

/**
 * Sync engine.
 *
 *  1. PUSH the outbox in order (batches of 100). Each mutation is idempotent
 *     on the server, so a retry after a dropped connection is safe.
 *  2. PULL changes after the stored cursor, page by page, writing them into
 *     IndexedDB. Records with unsent local edits are not overwritten.
 *  3. If the server's access hash changes (roles changed), local data is
 *     cleared and re-downloaded so nothing outside the new scope lingers.
 *
 * Runs on start-up, when connectivity returns, when the tab becomes visible,
 * a few seconds after any local edit, and every 2 minutes.
 */
export const syncState = reactive({
  online: typeof navigator === 'undefined' ? true : navigator.onLine,
  running: false,
  pending: 0,
  failed: 0,
  conflicts: 0,
  lastSync: null,
  lastError: null,
  progress: null,
})

let timer = null
let interval = null
let started = false

async function refreshCounts() {
  syncState.pending = await db.outbox.where('status').anyOf('pending', 'sending').count()
  syncState.failed = await db.outbox.where('status').equals('failed').count()
  syncState.conflicts = await db.conflicts.count()
}

export function scheduleSync(delay = 2500) {
  refreshCounts()
  clearTimeout(timer)
  timer = setTimeout(() => syncNow(), delay)
}

async function hasPendingFor(entity, id) {
  return (await db.outbox.where('[entity+record_id]').equals([entity, id]).filter((o) => o.status !== 'failed').count()) > 0
}

async function pushOutbox() {
  // Reset items stuck in "sending" from an interrupted run.
  await db.outbox.where('status').equals('sending').modify({ status: 'pending' })
  for (;;) {
    const batch = await db.outbox.where('status').equals('pending').sortBy('seq').then((r) => r.slice(0, 100))
    if (!batch.length) return
    await db.outbox.bulkUpdate(batch.map((b) => ({ key: b.seq, changes: { status: 'sending' } })))

    let results
    try {
      const { data } = await api.post('/sync/push', {
        device_id: deviceId(),
        mutations: batch.map(({ id, entity, op, record_id, data, base_version, changed }) => ({ id, entity, op, record_id, data, base_version, changed })),
      })
      results = data.results
    } catch (e) {
      await db.outbox.bulkUpdate(batch.map((b) => ({ key: b.seq, changes: { status: 'pending' } })))
      throw e
    }

    const bySeq = Object.fromEntries(batch.map((b) => [b.id, b]))
    for (const r of results) {
      const item = bySeq[r.id]
      if (!item) continue
      const table = db[item.entity]
      if (r.status === 'applied' || r.status === 'merged') {
        await db.outbox.delete(item.seq)
        if (r.record?._deleted) await table.delete(item.record_id)
        else if (r.record && !(await hasPendingFor(item.entity, item.record_id))) await table.put(r.record)
      } else if (r.status === 'conflict') {
        await db.conflicts.add({ entity: item.entity, record_id: item.record_id, message: r.message, local: item.data, server: r.record, at: new Date().toISOString() })
        await db.outbox.delete(item.seq)
        if (r.record?.id) await table.put(r.record)
      } else if (r.status === 'invalid' || r.status === 'forbidden') {
        await db.outbox.update(item.seq, { status: 'failed', error: r.message || Object.values(r.errors || {}).flat().join(' ') })
        const local = await table.get(item.record_id)
        if (local) await table.update(item.record_id, { _error: 1 })
      } else {
        await db.outbox.update(item.seq, { status: 'pending' }) // transient; retry later
        throw new Error(r.message || 'Server error')
      }
    }
    await refreshCounts()
  }
}

async function pull() {
  let cursor = await getMeta('cursor', 0)
  const knownHash = await getMeta('access_hash')
  let pages = 0
  for (;;) {
    const { data } = await api.get('/sync/pull', { params: { cursor, limit: 1000 } })
    if (knownHash && data.access_hash !== knownHash && cursor > 0) {
      // Permissions changed: start over with a clean slate.
      await clearEntityData()
      await setMeta('access_hash', data.access_hash)
      cursor = 0
      continue
    }
    pages++
    syncState.progress = data.has_more ? `Downloading… (${pages})` : null

    await db.transaction('rw', ENTITIES.map((e) => db[e]).concat(db.meta, db.outbox), async () => {
      // Local edits not yet pushed win until they reach the server.
      const unsent = new Set((await db.outbox.toArray()).filter((o) => o.status !== 'failed').map((o) => `${o.entity}:${o.record_id}`))
      for (const [entity, rows] of Object.entries(data.changes || {})) {
        if (!db[entity]) continue
        await db[entity].bulkPut(rows.filter((r) => !unsent.has(`${entity}:${r.id}`)))
      }
      for (const [entity, ids] of Object.entries(data.deleted || {})) {
        if (db[entity]) await db[entity].bulkDelete(ids)
      }
      await setMeta('cursor', data.cursor)
      await setMeta('access_hash', data.access_hash)
    })
    cursor = data.cursor
    if (!data.has_more) break
  }
  syncState.progress = null
}

export async function syncNow() {
  if (syncState.running) return
  if (!localStorage.getItem('ecclesia.token')) return
  if (!navigator.onLine) { syncState.online = false; return }
  syncState.running = true
  syncState.lastError = null
  try {
    await fetchMeta()
    await pushOutbox()
    await pull()
    syncState.online = true
    syncState.lastSync = new Date().toISOString()
    await setMeta('lastSync', syncState.lastSync)
  } catch (e) {
    syncState.lastError = errorMessage(e)
    if (!e.response) syncState.online = false
  } finally {
    syncState.running = false
    syncState.progress = null
    await refreshCounts()
  }
}

export async function startSync() {
  if (started) return syncNow()
  started = true
  syncState.lastSync = await getMeta('lastSync')
  await refreshCounts()
  window.addEventListener('online', () => { syncState.online = true; syncNow() })
  window.addEventListener('offline', () => { syncState.online = false })
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') syncNow() })
  interval = setInterval(syncNow, 120000)
  return syncNow()
}

export function stopSync() {
  clearInterval(interval)
  started = false
}

/** Drop a failed mutation and restore the server's copy of the record. */
export async function discardFailed(seq) {
  const item = await db.outbox.get(seq)
  if (!item) return
  await db.outbox.delete(seq)
  try {
    const { data } = await api.get(`/entities/${item.entity}/${item.record_id}`)
    await db[item.entity].put(data)
  } catch (e) {
    if (e.response?.status === 404) await db[item.entity].delete(item.record_id)
  }
  await refreshCounts()
}

/** Re-queue a failed mutation (e.g. after the user fixed the record). */
export async function retryFailed(seq) {
  await db.outbox.update(seq, { status: 'pending', error: null })
  scheduleSync(0)
}

export async function dismissConflict(id) {
  await db.conflicts.delete(id)
  await refreshCounts()
}
