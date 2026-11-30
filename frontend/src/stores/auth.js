import { defineStore } from 'pinia'
import { api } from '../lib/api'
import { wipeAll } from '../lib/db'
import { grants, MODULE_OF } from '../lib/permissions'
import { startSync, stopSync } from '../lib/sync'
import { useOrgStore } from './org'

const load = (k, fallback = null) => {
  try { return JSON.parse(localStorage.getItem(k)) ?? fallback } catch { return fallback }
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: localStorage.getItem('ecclesia.token'),
    user: load('ecclesia.user'),
  }),
  getters: {
    isAuthenticated: (s) => !!s.token && !!s.user,
    access: (s) => s.user?.access || { assignments: [], official_refs: {}, is_super_admin: false },
    isSuperAdmin() { return !!this.access.is_super_admin },
    /** true if the user holds only the self-service "member" role and no offices */
    isFaithfulOnly() {
      return !this.isSuperAdmin && this.access.assignments.every((a) => a.role === 'member') && !Object.keys(this.access.official_refs || {}).length
    },
    officialRefs() { return Object.keys(this.access.official_refs || {}) },
  },
  actions: {
    persist(token, user) {
      this.token = token
      this.user = user
      localStorage.setItem('ecclesia.token', token)
      localStorage.setItem('ecclesia.user', JSON.stringify(user))
    },
    async login(login, password) {
      const { data } = await api.post('/auth/login', { login, password, device_name: navigator.userAgent.slice(0, 90) })
      await this.switchUserIfNeeded(data.user)
      this.persist(data.token, data.user)
      startSync()
    },
    async register(payload) {
      const { data } = await api.post('/auth/register', { ...payload, device_name: navigator.userAgent.slice(0, 90) })
      await this.switchUserIfNeeded(data.user)
      this.persist(data.token, data.user)
      startSync()
    },
    async switchUserIfNeeded(newUser) {
      // Different person on this device: never leak the previous user's data.
      const prev = load('ecclesia.lastUserId')
      if (prev && prev !== newUser.id) await wipeAll()
      localStorage.setItem('ecclesia.lastUserId', JSON.stringify(newUser.id))
    },
    async refreshProfile() {
      try {
        const { data } = await api.get('/auth/me')
        this.persist(this.token, data)
      } catch { /* offline: keep cached profile */ }
    },
    async logout() {
      try { await api.post('/auth/logout') } catch { /* offline logout still clears the session */ }
      stopSync()
      this.token = null
      this.user = null
      localStorage.removeItem('ecclesia.token')
      localStorage.removeItem('ecclesia.user')
    },

    // ---- permissions (offline) -------------------------------------------
    canOnUnit(ability, unitId) {
      if (this.isSuperAdmin) return true
      if (!unitId) return false
      const unit = useOrgStore().byId[unitId]
      if (!unit) return false
      return this.access.assignments.some((a) => unit.path.includes(`/${a.unit_id}/`) && grants(a.abilities, ability))
    },
    canAnywhere(ability) {
      return this.isSuperAdmin || this.access.assignments.some((a) => grants(a.abilities, ability))
        || Object.values(this.access.official_refs || {}).some((ab) => grants(ab, ability))
    },
    canViaOfficial(ability, ref) {
      const ab = ref && this.access.official_refs?.[ref]
      return !!ab && grants(ab, ability)
    },
    /** Can the user write `entity` records at unitId, or for the given owner ref? */
    canWrite(entity, unitId, ownerRef = null) {
      const ability = `${MODULE_OF[entity]}.write`
      return this.canOnUnit(ability, unitId) || this.canViaOfficial(ability, ownerRef)
    },
    canRead(module, unitId, ownerRef = null) {
      return this.canOnUnit(`${module}.read`, unitId) || this.canViaOfficial(`${module}.read`, ownerRef)
    },
  },
})
