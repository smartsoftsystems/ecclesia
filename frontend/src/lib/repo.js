import { db } from './db'
import { scheduleSync } from './sync'

/**
 * Offline-first writes: the record is saved to IndexedDB immediately and a
 * mutation is queued in the outbox. The sync engine pushes it when online.
 *
 * The server derives unit_id from parent records; we mirror that rule locally
 * so the record shows up in the right place before it is synced.
 */
const UNIT_FROM_PARENT = {
  families: ['scc_id', 'sccs'],
  members: ['family_id', 'families'],
  group_members: ['group_id', 'groups'],
  transactions: ['account_id', 'accounts'],
  project_budget_items: ['project_id', 'projects'],
  project_milestones: ['project_id', 'projects'],
  project_funding_sources: ['project_id', 'projects'],
  campaigns: ['project_id', 'projects'],
  pledges: ['campaign_id', 'campaigns'],
  contributions: ['campaign_id', 'campaigns'],
  announcements: ['group_id', 'groups'],
  events: ['group_id', 'groups'],
}
const OWNER_TABLE = { org_unit: 'org_units', group: 'groups', scc: 'sccs', project: 'projects' }

async function deriveUnit(entity, rec) {
  if (entity === 'org_units') {
    const parent = rec.parent_id ? await db.org_units.get(rec.parent_id) : null
    rec.unit_id = rec.parent_id ?? null
    rec.level = parent ? parent.level + 1 : 1
    rec.path = (parent ? parent.path : '/') + rec.id + '/'
    return
  }
  const rule = UNIT_FROM_PARENT[entity]
  if (rule && rec[rule[0]]) {
    const parent = await db[rule[1]].get(rec[rule[0]])
    if (parent) { rec.unit_id = parent.unit_id; return }
  }
  if (rec.owner_type && rec.owner_id) {
    const owner = await db[OWNER_TABLE[rec.owner_type]]?.get(rec.owner_id)
    if (owner) rec.unit_id = rec.owner_type === 'org_unit' ? owner.id : owner.unit_id
  }
}

const LOCAL_FIELDS = ['_pending', '_error']
const strip = (r) => Object.fromEntries(Object.entries(r).filter(([k]) => !LOCAL_FIELDS.includes(k)))
const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null)

export function uuid() {
  return crypto.randomUUID()
}

export async function save(entity, data) {
  const id = data.id || uuid()
  const now = new Date().toISOString()
  let saved
  await db.transaction('rw', [db[entity], db.outbox, db.org_units, db.groups, db.sccs, db.families, db.accounts, db.projects, db.campaigns], async () => {
    const existing = await db[entity].get(id)
    const record = { ...(existing || {}), ...data, id, updated_at: now, _pending: 1 }
    if (!existing) record.created_at = now
    await deriveUnit(entity, record)
    const changed = Object.keys(data).filter((k) => k !== 'id' && !LOCAL_FIELDS.includes(k) && (!existing || !same(data[k], existing[k])))
    if (existing && changed.length === 0) { saved = existing; return }

    await db[entity].put(record)
    saved = record

    // Coalesce with an unsent mutation for the same record.
    const prev = await db.outbox.where('[entity+record_id]').equals([entity, id]).filter((o) => o.status === 'pending' && o.op === 'upsert').first()
    if (prev) {
      await db.outbox.update(prev.seq, { data: strip(record), changed: [...new Set([...(prev.changed || []), ...changed])] })
    } else {
      await db.outbox.add({
        id: uuid(), entity, op: 'upsert', record_id: id, data: strip(record),
        base_version: existing?.version ?? null, changed: existing ? changed : null, status: 'pending', created_at: now,
      })
    }
  })
  scheduleSync()
  return saved
}

export async function remove(entity, id) {
  const existing = await db[entity].get(id)
  await db.transaction('rw', db[entity], db.outbox, async () => {
    await db[entity].delete(id)
    const pending = await db.outbox.where('[entity+record_id]').equals([entity, id]).filter((o) => o.status === 'pending').toArray()
    const neverSynced = existing && !existing.version
    await db.outbox.bulkDelete(pending.map((p) => p.seq))
    if (!neverSynced) {
      await db.outbox.add({ id: uuid(), entity, op: 'delete', record_id: id, data: null, base_version: existing?.version ?? null, status: 'pending', created_at: new Date().toISOString() })
    }
  })
  scheduleSync()
}

export async function get(entity, id) {
  return id ? db[entity].get(id) : null
}

export async function byIds(entity, ids) {
  const rows = await db[entity].bulkGet([...new Set(ids.filter(Boolean))])
  return Object.fromEntries(rows.filter(Boolean).map((r) => [r.id, r]))
}
