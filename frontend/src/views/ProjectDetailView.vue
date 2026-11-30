<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import FormModal from '../components/FormModal.vue'
import HBarList from '../components/HBarList.vue'
import PendingDot from '../components/PendingDot.vue'
import ProgressBar from '../components/ProgressBar.vue'
import { db } from '../lib/db'
import { date, fullName, money, titleCase, today } from '../lib/format'
import { useLive } from '../lib/live'
import { ownerRefOf } from '../lib/permissions'
import { remove, save } from '../lib/repo'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const route = useRoute()
const org = useOrgStore()
const auth = useAuthStore()
const tab = ref('overview')
const modal = ref(null)

const d = useLive(async () => {
  const p = await db.projects.get(route.params.id)
  if (!p) return { p: null }
  const [items, milestones, sources, campaigns, txns] = await Promise.all([
    db.project_budget_items.where('project_id').equals(p.id).toArray(), db.project_milestones.where('project_id').equals(p.id).toArray(),
    db.project_funding_sources.where('project_id').equals(p.id).toArray(), db.campaigns.where('project_id').equals(p.id).toArray(),
    db.transactions.where('project_id').equals(p.id).toArray(),
  ])
  const contributions = campaigns.length ? await db.contributions.where('campaign_id').anyOf(campaigns.map((c) => c.id)).toArray() : []
  const owner = p.owner_type === 'org_unit' ? org.byId[p.owner_id] : await db[p.owner_type === 'group' ? 'groups' : 'sccs'].get(p.owner_id)
  const manager = p.manager_member_id ? await db.members.get(p.manager_member_id) : null
  const cats = Object.fromEntries((await db.finance_categories.toArray()).map((c) => [c.id, c.name]))
  return { p, items, milestones, sources, campaigns, contributions, txns, owner, manager, cats }
}, [() => route.params.id], { p: undefined })

const ref_ = computed(() => d.value.p && ownerRefOf('projects', d.value.p))
const canWrite = computed(() => d.value.p && auth.canWrite('projects', d.value.p.unit_id, ref_.value))
const seesMoney = computed(() => d.value.p && auth.canRead('projects', d.value.p.unit_id, ref_.value))
const canSpend = computed(() => d.value.p && auth.canWrite('transactions', d.value.p.unit_id, ref_.value))
const budget = computed(() => d.value.items?.reduce((s, b) => s + b.quantity * b.unit_cost, 0) || Number(d.value.p?.budget_amount || 0))
const contributed = computed(() => (d.value.contributions || []).reduce((s, c) => s + Number(c.amount), 0))
const otherReceived = computed(() => (d.value.sources || []).reduce((s, f) => s + Number(f.amount_received), 0))
const committed = computed(() => (d.value.sources || []).reduce((s, f) => s + Number(f.amount_committed), 0))
const raised = computed(() => contributed.value + otherReceived.value)
const expenses = computed(() => (d.value.txns || []).filter((t) => t.type === 'expense' && t.status !== 'void'))
const spent = computed(() => expenses.value.reduce((s, t) => s + Number(t.amount), 0))
const byBudgetCat = computed(() => {
  const m = {}
  ;(d.value.items || []).forEach((b) => { m[b.category || 'General'] = (m[b.category || 'General'] || 0) + b.quantity * b.unit_cost })
  return Object.entries(m).map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value)
})
const overdue = (m) => m.status !== 'done' && m.due_date && m.due_date < today()

async function setMilestone(m, status) { await save('project_milestones', { id: m.id, status, completed_on: status === 'done' ? today() : null }) }
async function del(entity, id) { if (confirm('Delete this item?')) await remove(entity, id) }
const STEPS = ['proposed', 'planning', 'approved', 'fundraising', 'in_progress', 'completed']
</script>

<template>
  <div v-if="d.p" class="space-y-4">
    <RouterLink to="/projects" class="text-sm text-brand-700 hover:underline">← Projects</RouterLink>
    <div class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="text-xs uppercase tracking-wide text-slate-500">{{ d.p.code ? d.p.code + ' · ' : '' }}{{ titleCase(d.p.category) }} · {{ d.owner?.name }}</p>
          <h1 class="text-xl font-semibold">{{ d.p.name }} <PendingDot :record="d.p" /></h1>
          <p class="text-sm text-slate-500">Lead: {{ d.manager ? fullName(d.manager) : '—' }} · {{ date(d.p.planned_start) }} → {{ date(d.p.planned_end) }} · priority {{ d.p.priority }}</p>
        </div>
        <button v-if="canWrite" class="btn-secondary" @click="modal = { entity: 'projects', record: d.p, title: 'Edit project' }">Edit</button>
      </div>
      <!-- lifecycle -->
      <ol class="mt-4 flex flex-wrap gap-1 text-xs">
        <li v-for="(s, i) in STEPS" :key="s" :class="['rounded-full px-2.5 py-1', STEPS.indexOf(d.p.status) >= i ? 'bg-brand-800 text-white' : 'bg-slate-100 text-slate-500']">{{ i + 1 }}. {{ titleCase(s) }}</li>
        <li v-if="['on_hold', 'cancelled'].includes(d.p.status)" class="rounded-full bg-orange-100 px-2.5 py-1 text-orange-800">{{ titleCase(d.p.status) }}</li>
      </ol>
      <div v-if="seesMoney" class="mt-5 grid grid-cols-2 gap-4 md:grid-cols-5">
        <div><p class="text-xs text-slate-500">Budget</p><p class="font-semibold tabular-nums">{{ money(budget) }}</p></div>
        <div><p class="text-xs text-slate-500">Committed (pledged sources)</p><p class="font-semibold tabular-nums">{{ money(committed) }}</p></div>
        <div><p class="text-xs text-slate-500">Raised</p><p class="font-semibold tabular-nums">{{ money(raised) }}</p></div>
        <div><p class="text-xs text-slate-500">Spent</p><p class="font-semibold tabular-nums">{{ money(spent) }}</p></div>
        <div><p class="text-xs text-slate-500">Funding gap</p><p :class="['font-semibold tabular-nums', budget - raised > 0 && 'text-rose-700']">{{ money(Math.max(0, budget - raised)) }}</p></div>
      </div>
      <div class="mt-4 grid gap-3 md:grid-cols-3">
        <template v-if="seesMoney"><ProgressBar label="Funded" :value="raised" :max="budget" /><ProgressBar label="Budget used" :value="spent" :max="budget" tone="orange" /></template><ProgressBar label="Work complete (milestones)" :value="d.p.progress" />
      </div>
    </div>

    <div class="flex gap-6 overflow-x-auto border-b border-slate-200">
      <button v-for="[k, l] in (seesMoney ? [['overview', 'Overview'], ['budget', `Budget (${d.items.length})`], ['milestones', `Milestones (${d.milestones.length})`], ['funding', 'Funding'], ['expenses', `Expenses (${expenses.length})`]] : [['overview', 'Overview']])" :key="k" :class="['tab', tab === k && 'tab-active']" @click="tab = k">{{ l }}</button>
    </div>

    <div v-if="tab === 'overview'" class="grid gap-4 md:grid-cols-2">
      <div class="card p-5 text-sm"><h2 class="mb-2 font-semibold">Description</h2><p class="whitespace-pre-line text-slate-600">{{ d.p.description || '—' }}</p>
        <h2 class="mb-2 mt-4 font-semibold">Objectives</h2><p class="whitespace-pre-line text-slate-600">{{ d.p.objectives || '—' }}</p></div>
      <div v-if="seesMoney" class="card p-5"><h2 class="mb-3 font-semibold">Budget by category</h2><HBarList :rows="byBudgetCat" :format="(v) => money(v)" /></div>
    </div>

    <div v-if="tab === 'budget'" class="card overflow-x-auto">
      <div v-if="canWrite" class="p-3"><button class="btn-primary btn-sm" @click="modal = { entity: 'project_budget_items', fixed: { project_id: d.p.id }, title: 'Add budget line' }">+ Budget line</button></div>
      <table class="table-base"><thead><tr><th>Item</th><th>Category</th><th class="text-right">Qty</th><th class="text-right">Unit cost</th><th class="text-right">Amount</th><th /></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="b in d.items" :key="b.id"><td>{{ b.item }} <PendingDot :record="b" /></td><td>{{ b.category }}</td><td class="text-right tabular-nums">{{ b.quantity }}</td><td class="text-right tabular-nums">{{ money(b.unit_cost) }}</td><td class="text-right font-medium tabular-nums">{{ money(b.quantity * b.unit_cost) }}</td>
            <td class="whitespace-nowrap text-right"><template v-if="canWrite"><button class="btn-ghost btn-sm" @click="modal = { entity: 'project_budget_items', record: b, title: 'Edit budget line' }">Edit</button><button class="btn-ghost btn-sm text-rose-600" @click="del('project_budget_items', b.id)">✕</button></template></td></tr>
          <tr class="bg-slate-50 font-semibold"><td colspan="4">Total</td><td class="text-right tabular-nums">{{ money(budget) }}</td><td /></tr>
        </tbody></table>
    </div>

    <div v-if="tab === 'milestones'" class="space-y-2">
      <button v-if="canWrite" class="btn-primary btn-sm" @click="modal = { entity: 'project_milestones', fixed: { project_id: d.p.id }, title: 'Add milestone' }">+ Milestone</button>
      <div v-for="m in [...d.milestones].sort((a, b) => (a.due_date || '9').localeCompare(b.due_date || '9'))" :key="m.id" class="card flex flex-wrap items-center justify-between gap-3 p-4">
        <div class="flex items-start gap-3">
          <span :class="['mt-1 h-3 w-3 shrink-0 rounded-full', { done: 'bg-emerald-500', in_progress: 'bg-blue-500', blocked: 'bg-rose-500', pending: 'bg-slate-300' }[m.status]]" />
          <div><p :class="['font-medium', m.status === 'done' && 'text-slate-500 line-through']">{{ m.title }} <PendingDot :record="m" /></p>
            <p class="text-xs text-slate-500">{{ titleCase(m.status) }} · due {{ date(m.due_date) }} · weight {{ m.weight }} {{ m.responsible ? '· ' + m.responsible : '' }}<span v-if="overdue(m)" class="ml-1 font-medium text-rose-600">· overdue</span></p></div>
        </div>
        <div v-if="canWrite" class="flex gap-1">
          <button v-if="m.status !== 'in_progress' && m.status !== 'done'" class="btn-secondary btn-sm" @click="setMilestone(m, 'in_progress')">Start</button>
          <button v-if="m.status !== 'done'" class="btn-secondary btn-sm" @click="setMilestone(m, 'done')">Mark done</button>
          <button class="btn-ghost btn-sm" @click="modal = { entity: 'project_milestones', record: m, title: 'Edit milestone' }">Edit</button>
        </div>
      </div>
    </div>

    <div v-if="tab === 'funding'" class="grid gap-4 lg:grid-cols-2">
      <div class="card p-4">
        <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Funding sources</h2><button v-if="canWrite" class="btn-secondary btn-sm" @click="modal = { entity: 'project_funding_sources', fixed: { project_id: d.p.id }, title: 'Add funding source' }">+ Source</button></div>
        <ul class="divide-y divide-slate-100 text-sm">
          <li v-for="f in d.sources" :key="f.id" class="flex items-center justify-between py-2">
            <div><p class="font-medium">{{ f.source_name }} <span class="badge bg-slate-100">{{ f.source_type }}</span></p><p class="text-xs text-slate-500">expected {{ date(f.expected_on) }}</p></div>
            <div class="text-right"><p class="tabular-nums">{{ money(f.amount_received) }} <span class="text-slate-400">/ {{ money(f.amount_committed) }}</span></p>
              <button v-if="canWrite" class="text-xs text-brand-700 hover:underline" @click="modal = { entity: 'project_funding_sources', record: f, title: 'Update funding source' }">Update</button></div>
          </li>
          <li v-if="!d.sources.length" class="py-2 text-slate-500">No grants or other sources recorded.</li>
        </ul>
      </div>
      <div class="card p-4">
        <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Giving campaigns</h2>
          <button v-if="auth.canWrite('campaigns', d.p.unit_id, ref_)" class="btn-secondary btn-sm" @click="modal = { entity: 'campaigns', fixed: { project_id: d.p.id, owner_type: d.p.owner_type, owner_id: d.p.owner_id }, record: { name: d.p.name + ' Fundraiser', type: 'project', target_amount: Math.max(0, budget - raised), account_id: d.p.account_id, status: 'active' }, title: 'Launch fundraising campaign' }">+ Campaign</button></div>
        <ul class="divide-y divide-slate-100 text-sm">
          <li v-for="c in d.campaigns" :key="c.id" class="py-2"><RouterLink :to="`/giving/${c.id}`" class="font-medium text-brand-700 hover:underline">{{ c.name }}</RouterLink>
            <ProgressBar class="mt-1" :label="money(d.contributions.filter((x) => x.campaign_id === c.id).reduce((s, x) => s + Number(x.amount), 0)) + ' raised'" :value="d.contributions.filter((x) => x.campaign_id === c.id).reduce((s, x) => s + Number(x.amount), 0)" :max="Number(c.target_amount)" /></li>
          <li v-if="!d.campaigns.length" class="py-2 text-slate-500">No campaigns. Launch one to collect pledges and contributions.</li>
        </ul>
      </div>
    </div>

    <div v-if="tab === 'expenses'" class="card overflow-x-auto">
      <div v-if="canSpend && d.p.account_id" class="p-3"><button class="btn-primary btn-sm" @click="modal = { entity: 'transactions', fixed: { project_id: d.p.id, type: 'expense' }, record: { account_id: d.p.account_id, txn_date: today(), payment_method: 'bank' }, title: 'Record project expense' }">+ Expense</button></div>
      <p v-else-if="canSpend" class="p-3 text-sm text-slate-500">Set a project account (Edit project) to record expenses from here.</p>
      <table class="table-base"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th class="text-right">Amount</th></tr></thead>
        <tbody class="divide-y divide-slate-100"><tr v-for="t in [...expenses].sort((a, b) => b.txn_date.localeCompare(a.txn_date))" :key="t.id"><td>{{ date(t.txn_date) }}</td><td>{{ t.description }} <PendingDot :record="t" /></td><td>{{ d.cats[t.category_id] }}</td><td class="text-right tabular-nums">{{ money(t.amount) }}</td></tr></tbody></table>
    </div>

    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" size="xl" @close="modal = null" />
  </div>
</template>
