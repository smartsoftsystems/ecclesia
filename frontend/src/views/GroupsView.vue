<script setup>
import { computed, ref } from 'vue'
import FormModal from '../components/FormModal.vue'
import { db } from '../lib/db'
import { titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const modal = ref(false)
const q = ref('')
const category = ref('')

const d = useLive(async () => {
  const lineage = new Set([...org.scopeIds, ...org.trail(org.scope?.id).map((u) => u.id)])
  const [groups, sccs, gm, positions] = await Promise.all([db.groups.toArray(), db.sccs.where('unit_id').anyOf(org.scopeIds).toArray(), db.group_members.toArray(), db.leadership_positions.toArray()])
  const memberIds = positions.map((p) => p.member_id)
  const members = Object.fromEntries((await db.members.bulkGet(memberIds)).filter(Boolean).map((m) => [m.id, m]))
  return { groups: groups.filter((g) => lineage.has(g.unit_id) || auth.officialRefs.includes(`group:${g.id}`)), sccs, gm, positions, members }
}, [() => org.scopeIds], { groups: [], sccs: [], gm: [], positions: [], members: {} })

const officials = (type, id) => ['moderator', 'chairperson', 'secretary', 'treasurer']
  .map((r) => d.value.positions.find((p) => p.owner_type === type && p.owner_id === id && p.role === r && p.is_current))
  .filter(Boolean).map((p) => ({ role: p.role, name: d.value.members[p.member_id] ? `${d.value.members[p.member_id].first_name} ${d.value.members[p.member_id].last_name}` : 'Member' }))

const byLevel = computed(() => {
  const rows = d.value.groups
    .filter((g) => !q.value || g.name.toLowerCase().includes(q.value.toLowerCase()))
    .filter((g) => !category.value || g.category === category.value)
    .map((g) => ({ ...g, level: org.byId[g.unit_id]?.level || 0, count: d.value.gm.filter((x) => x.group_id === g.id).length }))
  const out = {}
  rows.forEach((g) => (out[g.level] ||= []).push(g))
  return Object.entries(out).sort(([a], [b]) => a - b).map(([lvl, groups]) => ({ label: org.levelLabel(+lvl), groups: groups.sort((a, b) => a.name.localeCompare(b.name)) }))
})
const categories = computed(() => [...new Set(d.value.groups.map((g) => g.category).filter(Boolean))].sort())
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Groups & Small Christian Communities</h1><p class="text-sm text-slate-500">Groups can exist at every level, each with its own officials and books.</p></div>
      <button v-if="auth.canAnywhere('groups.write')" class="btn-primary" @click="modal = true">+ New group</button>
    </div>
    <div class="flex flex-wrap gap-2">
      <input v-model="q" class="input max-w-xs" placeholder="Search groups…" />
      <select v-model="category" class="input w-auto"><option value="">All categories</option><option v-for="c in categories" :key="c">{{ c }}</option></select>
    </div>

    <section v-for="lvl in byLevel" :key="lvl.label">
      <h2 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">{{ lvl.label }} groups</h2>
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <RouterLink v-for="g in lvl.groups" :key="g.id" :to="`/groups/group/${g.id}`" class="card p-4 hover:ring-brand-200">
          <div class="flex items-start justify-between gap-2"><p class="font-medium text-slate-900">{{ g.name }}</p><span v-if="g.category" class="badge shrink-0 bg-brand-50 text-brand-800">{{ g.category }}</span></div>
          <p class="text-xs text-slate-500">{{ org.name(g.unit_id) }} · {{ g.count }} members</p>
          <ul class="mt-2 space-y-0.5 text-xs text-slate-600"><li v-for="o in officials('group', g.id)" :key="o.role"><span class="text-slate-400">{{ titleCase(o.role) }}:</span> {{ o.name }}</li></ul>
        </RouterLink>
      </div>
    </section>

    <section v-if="d.sccs.length">
      <h2 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Small Christian Communities</h2>
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <RouterLink v-for="s in d.sccs" :key="s.id" :to="`/groups/scc/${s.id}`" class="card p-4 hover:ring-brand-200">
          <p class="font-medium text-slate-900">{{ s.name }}</p>
          <p class="text-xs text-slate-500">{{ org.name(s.unit_id) }} · meets {{ s.meeting_day || '—' }}</p>
          <ul class="mt-2 space-y-0.5 text-xs text-slate-600"><li v-for="o in officials('scc', s.id)" :key="o.role"><span class="text-slate-400">{{ titleCase(o.role) }}:</span> {{ o.name }}</li></ul>
        </RouterLink>
      </div>
    </section>
    <FormModal :open="modal" title="New group" entity="groups" @close="modal = false" />
  </div>
</template>
