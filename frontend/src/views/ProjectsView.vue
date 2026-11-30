<script setup>
import { computed, ref } from 'vue'
import EmptyState from '../components/EmptyState.vue'
import FormModal from '../components/FormModal.vue'
import ProgressBar from '../components/ProgressBar.vue'
import { db } from '../lib/db'
import { date, money, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const status = ref('active')
const owner = ref('')
const modal = ref(false)

const d = useLive(async () => {
  const visible = new Set([...org.scopeIds, ...org.trail(org.scope?.id).map((u) => u.id)])
  const [projects, budget, funding, campaigns, contributions, txns, groups, sccs] = await Promise.all([
    db.projects.toArray(), db.project_budget_items.toArray(), db.project_funding_sources.toArray(), db.campaigns.toArray(),
    db.contributions.toArray(), db.transactions.where('project_id').above('').toArray(), db.groups.toArray(), db.sccs.toArray(),
  ])
  const names = Object.fromEntries([...groups, ...sccs, ...org.units].map((x) => [x.id, x.name]))
  return projects.filter((p) => visible.has(p.unit_id) || auth.officialRefs.includes(`${p.owner_type}:${p.owner_id}`)).map((p) => {
    const budgetTotal = budget.filter((b) => b.project_id === p.id).reduce((s, b) => s + b.quantity * b.unit_cost, 0) || Number(p.budget_amount)
    const camps = new Set(campaigns.filter((c) => c.project_id === p.id).map((c) => c.id))
    const raised = contributions.filter((c) => camps.has(c.campaign_id)).reduce((s, c) => s + Number(c.amount), 0) + funding.filter((f) => f.project_id === p.id).reduce((s, f) => s + Number(f.amount_received), 0)
    const spent = txns.filter((t) => t.project_id === p.id && t.type === 'expense' && t.status !== 'void').reduce((s, t) => s + Number(t.amount), 0)
    return { ...p, budgetTotal, raised, spent, ownerName: names[p.owner_id] }
  })
}, [() => org.scopeIds], [])

const rows = computed(() => d.value
  .filter((p) => status.value === 'all' || (status.value === 'active' ? !['completed', 'cancelled'].includes(p.status) : p.status === status.value))
  .filter((p) => !owner.value || p.owner_type === owner.value)
  .sort((a, b) => b.budgetTotal - a.budgetTotal))
const sums = computed(() => rows.value.reduce((s, p) => ({ budget: s.budget + p.budgetTotal, raised: s.raised + p.raised, spent: s.spent + p.spent }), { budget: 0, raised: 0, spent: 0 }))
const seesMoney = (p) => auth.canRead('projects', p.unit_id, ['group', 'scc'].includes(p.owner_type) ? `${p.owner_type}:${p.owner_id}` : null)
const STATUS_TONE = { proposed: 'bg-slate-100 text-slate-700', planning: 'bg-sky-100 text-sky-800', approved: 'bg-indigo-100 text-indigo-800', fundraising: 'bg-amber-100 text-amber-800', in_progress: 'bg-blue-100 text-blue-800', on_hold: 'bg-orange-100 text-orange-800', completed: 'bg-emerald-100 text-emerald-800', cancelled: 'bg-slate-100 text-slate-500' }
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Development Projects</h1><p class="text-sm text-slate-500">Planning, funding and execution for church, group and SCC projects</p></div>
      <button v-if="auth.canAnywhere('projects.write')" class="btn-primary" @click="modal = true">+ New project</button>
    </div>
    <div class="flex flex-wrap gap-2">
      <select v-model="status" class="input w-auto"><option value="active">Active</option><option value="all">All statuses</option><option v-for="s in Object.keys(STATUS_TONE)" :key="s" :value="s">{{ titleCase(s) }}</option></select>
      <select v-model="owner" class="input w-auto"><option value="">All owners</option><option value="org_unit">Church / unit</option><option value="group">Groups</option><option value="scc">SCCs</option></select>
    </div>
    <div v-if="auth.canAnywhere('projects.read')" class="grid grid-cols-3 gap-3">
      <div class="card p-4"><p class="text-xs text-slate-500">Total budget</p><p class="text-lg font-semibold tabular-nums">{{ money(sums.budget) }}</p></div>
      <div class="card p-4"><p class="text-xs text-slate-500">Raised</p><p class="text-lg font-semibold tabular-nums">{{ money(sums.raised) }}</p></div>
      <div class="card p-4"><p class="text-xs text-slate-500">Spent</p><p class="text-lg font-semibold tabular-nums">{{ money(sums.spent) }}</p></div>
    </div>
    <div class="grid gap-3 md:grid-cols-2">
      <RouterLink v-for="p in rows" :key="p.id" :to="`/projects/${p.id}`" class="card block p-5 hover:ring-brand-200">
        <div class="flex items-start justify-between gap-2"><p class="font-semibold text-slate-900">{{ p.name }}</p><span :class="['badge shrink-0', STATUS_TONE[p.status]]">{{ titleCase(p.status) }}</span></div>
        <p class="mb-3 text-xs text-slate-500">{{ titleCase(p.owner_type === 'org_unit' ? 'church' : p.owner_type) }}: {{ p.ownerName }} · due {{ date(p.planned_end) }}</p>
        <div class="space-y-2"><ProgressBar v-if="seesMoney(p)" :label="`Funded · ${money(p.raised)} of ${money(p.budgetTotal)}`" :value="p.raised" :max="p.budgetTotal" /><ProgressBar label="Work complete" :value="p.progress" /></div>
      </RouterLink>
    </div>
    <EmptyState v-if="!rows.length" title="No projects" text="Create a project for a church, group or SCC." />
    <FormModal :open="modal" title="New project" entity="projects" :record="{ owner_type: 'org_unit', owner_id: org.scope?.id, status: 'proposed', priority: 'medium' }" :fixed="{ owner_type: 'org_unit', owner_id: org.scope?.id }" size="xl" @close="modal = false" />
  </div>
</template>
