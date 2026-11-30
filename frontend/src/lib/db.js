import Dexie from 'dexie'

// Local mirror of every syncable entity. Indexes cover the lookups the UI
// does while offline (by unit, parent foreign keys, dates).
export const ENTITY_INDEXES = {
  org_units: 'id, parent_id, level, path',
  sccs: 'id, unit_id',
  families: 'id, unit_id, scc_id',
  members: 'id, unit_id, family_id, scc_id, last_name',
  groups: 'id, unit_id',
  group_members: 'id, group_id, member_id',
  leadership_positions: 'id, owner_id, member_id',
  finance_categories: 'id, type',
  accounts: 'id, unit_id, owner_id',
  transactions: 'id, account_id, unit_id, project_id, txn_date',
  projects: 'id, unit_id, owner_id',
  project_budget_items: 'id, project_id',
  project_milestones: 'id, project_id',
  project_funding_sources: 'id, project_id',
  campaigns: 'id, unit_id, project_id',
  donors: 'id, unit_id, member_id',
  pledges: 'id, campaign_id, donor_id',
  contributions: 'id, campaign_id, donor_id, pledge_id',
  announcements: 'id, unit_id, group_id',
  events: 'id, unit_id, group_id, starts_at',
  liturgical_days: 'id, date',
  service_types: 'id, unit_id',
  service_slots: 'id, unit_id, date',
  bookings: 'id, unit_id, status',
}

export const ENTITIES = Object.keys(ENTITY_INDEXES)

export const db = new Dexie('ecclesia')
db.version(1).stores({
  ...ENTITY_INDEXES,
  // Pending local changes, in order. status: pending | sending | failed
  outbox: '++seq, id, [entity+record_id], status',
  // Server-rejected concurrent edits kept for the user to review.
  conflicts: '++id, entity, record_id',
  meta: 'key',
})

export async function getMeta(key, fallback = null) {
  return (await db.meta.get(key))?.value ?? fallback
}
export async function setMeta(key, value) {
  await db.meta.put({ key, value })
}

export async function clearEntityData() {
  await db.transaction('rw', ENTITIES.map((e) => db[e]).concat(db.meta), async () => {
    await Promise.all(ENTITIES.map((e) => db[e].clear()))
    await db.meta.delete('cursor')
  })
}

export async function wipeAll() {
  await db.delete()
  await db.open()
}
