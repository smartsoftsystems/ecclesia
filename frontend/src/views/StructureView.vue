<script setup>
import { computed, ref } from 'vue'
import FormModal from '../components/FormModal.vue'
import { db } from '../lib/db'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'
import PendingDot from '../components/PendingDot.vue'

const org = useOrgStore()
const auth = useAuthStore()
const modal = ref(null)
const expanded = ref(new Set())

const stats = useLive(async () => {
  const [members, groups, sccs] = await Promise.all([db.members.toArray(), db.groups.toArray(), db.sccs.toArray()])
  const c = (rows) => rows.reduce((m, r) => ((m[r.unit_id] = (m[r.unit_id] || 0) + 1), m), {})
  return { members: c(members), groups: c(groups), sccs: c(sccs) }
}, [], { members: {}, groups: {}, sccs: {} })

const flat = computed(() => {
  const out = []
  const walk = (u, depth) => {
    const ids = org.descendants(u.id).map((x) => x.id)
    const sum = (k) => ids.reduce((s, id) => s + (stats.value[k][id] || 0), 0)
    out.push({ ...u, depth, kids: org.children(u.id).length, members: sum('members'), groups: sum('groups'), sccs: sum('sccs') })
    if (depth === 0 || expanded.value.has(u.id)) org.children(u.id).forEach((c) => walk(c, depth + 1))
  }
  const root = org.scope
  if (root) walk(root, 0)
  return out
})
const maxLevel = computed(() => Math.max(...Object.keys(org.levels).map(Number)))
function toggle(id) {
  const s = new Set(expanded.value)
  s.has(id) ? s.delete(id) : s.add(id)
  expanded.value = s
}
function expandAll() { expanded.value = new Set(org.descendants(org.scope?.id).map((u) => u.id)) }
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Church Structure</h1><p class="text-sm text-slate-500">{{ Object.values(org.levels).join(' › ') }}</p></div>
      <div class="flex gap-2"><button class="btn-secondary" @click="expandAll">Expand all</button>
        <button v-if="auth.canWrite('org_units', org.scope?.id) || auth.isSuperAdmin" class="btn-primary" @click="modal = { record: { parent_id: org.scope?.id, is_active: true }, fixed: {}, title: `Add unit under ${org.scope?.name}` }">+ Add unit</button></div>
    </div>
    <div class="card overflow-x-auto">
      <table class="table-base">
        <thead><tr><th>Unit</th><th>Level</th><th class="text-right">Members</th><th class="text-right">SCCs</th><th class="text-right">Groups</th><th /></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="u in flat" :key="u.id" class="hover:bg-slate-50">
            <td :style="{ paddingLeft: 12 + u.depth * 22 + 'px' }">
              <button v-if="u.kids && u.depth > 0" class="mr-1 w-4 text-slate-400" @click="toggle(u.id)">{{ expanded.has(u.id) ? '▾' : '▸' }}</button>
              <span v-else-if="u.depth > 0" class="mr-1 inline-block w-4" />
              <button class="font-medium text-slate-900 hover:text-brand-700" @click="org.setScope(u.id)" title="Work in this unit">{{ u.name }}</button>
              <span v-if="u.code" class="ml-2 text-xs text-slate-400">{{ u.code }}</span> <PendingDot :record="u" />
            </td>
            <td><span class="badge bg-brand-50 text-brand-800">{{ org.levelLabel(u.level) }}</span></td>
            <td class="text-right tabular-nums">{{ u.members }}</td>
            <td class="text-right tabular-nums">{{ u.sccs }}</td>
            <td class="text-right tabular-nums">{{ u.groups }}</td>
            <td class="whitespace-nowrap text-right">
              <button v-if="u.level < maxLevel && auth.canOnUnit('structure.write', u.id)" class="btn-ghost btn-sm" @click="modal = { record: null, fixed: { parent_id: u.id }, title: `Add ${org.levelLabel(u.level + 1)} under ${u.name}` }">+ {{ org.levelLabel(u.level + 1) }}</button>
              <button v-if="auth.canOnUnit('structure.write', u.parent_id) || auth.isSuperAdmin" class="btn-ghost btn-sm" @click="modal = { record: org.byId[u.id] }">Edit</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <FormModal :open="!!modal" :title="modal?.title || (modal?.record ? 'Edit unit' : 'Add unit')" entity="org_units" :record="modal?.record" :fixed="modal?.fixed" @close="modal = null" />
  </div>
</template>
