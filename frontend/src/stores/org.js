import { liveQuery } from 'dexie'
import { defineStore } from 'pinia'
import { db, getMeta } from '../lib/db'

const DEFAULT_LEVELS = { 1: 'Diocese', 2: 'Deanery', 3: 'Parish', 4: 'Church / Outstation' }

/** The church hierarchy (from IndexedDB) and the current working scope. */
export const useOrgStore = defineStore('org', {
  state: () => ({
    units: [],
    levels: DEFAULT_LEVELS,
    currency: 'KES',
    scopeId: localStorage.getItem('ecclesia.scope') || null,
    _sub: null,
  }),
  getters: {
    byId: (s) => Object.fromEntries(s.units.map((u) => [u.id, u])),
    scope() { return this.byId[this.scopeId] || this.roots[0] || null },
    roots() {
      const ids = new Set(this.units.map((u) => u.id))
      return this.units.filter((u) => !u.parent_id || !ids.has(u.parent_id)).sort((a, b) => a.level - b.level || a.name.localeCompare(b.name))
    },
    /** Unit ids in the current scope (scope unit + all descendants). */
    scopeIds() {
      const s = this.scope
      return s ? this.units.filter((u) => u.path?.startsWith(s.path)).map((u) => u.id) : []
    },
  },
  actions: {
    start() {
      if (this._sub) return
      this._sub = liveQuery(() => db.org_units.toArray()).subscribe((rows) => {
        this.units = rows.filter((u) => !u.deleted_at).sort((a, b) => a.name.localeCompare(b.name))
      })
      getMeta('levels').then((l) => { if (l) this.levels = l })
      getMeta('currency').then((c) => { if (c) this.currency = c })
    },
    stop() {
      this._sub?.unsubscribe()
      this._sub = null
      this.units = []
    },
    setScope(id) {
      this.scopeId = id
      localStorage.setItem('ecclesia.scope', id || '')
    },
    defaultScope(assignments) {
      if (this.byId[this.scopeId]) return
      const top = [...(assignments || [])].sort((a, b) => a.unit_path.split('/').length - b.unit_path.split('/').length)[0]
      if (top) this.setScope(top.unit_id)
      else if (this.roots[0]) this.setScope(this.roots[0].id)
    },
    children(id) { return this.units.filter((u) => u.parent_id === id) },
    descendants(id) {
      const u = this.byId[id]
      return u ? this.units.filter((x) => x.path?.startsWith(u.path)) : []
    },
    inScope(unitId) { return this.scopeIds.includes(unitId) },
    levelLabel(level) { return this.levels[level] || `Level ${level}` },
    trail(id) {
      const u = this.byId[id]
      if (!u) return []
      return u.path.split('/').filter(Boolean).map((x) => this.byId[x]).filter(Boolean)
    },
    name(id) { return this.byId[id]?.name || '—' },
  },
})
