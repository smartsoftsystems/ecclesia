// Mirror of backend config/church.php so the UI can decide offline what to show.
export const MODULE_OF = {
  org_units: 'structure', sccs: 'members', families: 'members', members: 'members',
  groups: 'groups', group_members: 'groups', leadership_positions: 'groups',
  finance_categories: 'finance', accounts: 'finance', transactions: 'finance',
  projects: 'projects', project_budget_items: 'projects', project_milestones: 'projects', project_funding_sources: 'projects',
  campaigns: 'contributions', donors: 'contributions', pledges: 'contributions', contributions: 'contributions',
  announcements: 'communications', events: 'communications', liturgical_days: 'pastoral',
  service_types: 'bookings', service_slots: 'bookings', bookings: 'bookings',
}

const cache = new Map()
export function grants(abilities = [], required) {
  return abilities.some((pattern) => {
    let re = cache.get(pattern)
    if (!re) {
      re = new RegExp('^' + pattern.split('*').map((p) => p.replace(/[.+?^${}()|[\]\\]/g, '\\$&')).join('.*') + '$')
      cache.set(pattern, re)
    }
    return re.test(required)
  })
}

/** Owner reference used for group/SCC officials (mirrors Syncable::syncOwnerRef). */
export function ownerRefOf(entity, record, lookup = {}) {
  if (!record) return null
  if (entity === 'groups') return `group:${record.id}`
  if (entity === 'sccs') return `scc:${record.id}`
  if (entity === 'group_members') return `group:${record.group_id}`
  if (['announcements', 'events'].includes(entity)) return record.group_id ? `group:${record.group_id}` : null
  if (entity === 'bookings') return record.requested_by ? `user:${record.requested_by}` : null
  if (['group', 'scc'].includes(record.owner_type)) return `${record.owner_type}:${record.owner_id}`
  if (entity === 'transactions') return ownerRefOf('accounts', lookup.account)
  if (['project_budget_items', 'project_milestones', 'project_funding_sources'].includes(entity)) return ownerRefOf('projects', lookup.project)
  if (['pledges', 'contributions'].includes(entity)) return ownerRefOf('campaigns', lookup.campaign)
  return null
}
