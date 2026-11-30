<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import FormModal from '../components/FormModal.vue'
import HBarList from '../components/HBarList.vue'
import IncomeExpenseChart from '../components/IncomeExpenseChart.vue'
import Modal from '../components/Modal.vue'
import PendingDot from '../components/PendingDot.vue'
import { db } from '../lib/db'
import { balances, byCategory, monthly, totals, yearStart } from '../lib/finance'
import { date, money, titleCase, today } from '../lib/format'
import { useLive } from '../lib/live'
import { save, uuid } from '../lib/repo'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const tab = ref(route.query.tab || 'overview')
watch(tab, (t) => router.replace({ query: { tab: t } }))
const period = reactive({ from: yearStart(), to: today() })
const modal = ref(null)
const ownerFilter = ref('')
const q = ref('')
const limit = ref(50)

const d = useLive(async () => {
  const ids = org.scopeIds
  const [accounts, txns, categories, groups, sccs, projects] = await Promise.all([
    db.accounts.where('unit_id').anyOf(ids).toArray(), db.transactions.where('unit_id').anyOf(ids).toArray(), db.finance_categories.toArray(),
    db.groups.toArray(), db.sccs.toArray(), db.projects.toArray(),
  ])
  const owners = Object.fromEntries([...groups, ...sccs, ...projects, ...org.units].map((x) => [x.id, x.name]))
  return { accounts, txns, categories, owners }
}, [() => org.scopeIds], { accounts: [], txns: [], categories: [], owners: {} })

const inPeriod = computed(() => d.value.txns.filter((t) => t.txn_date >= period.from && t.txn_date <= period.to))
const accountById = computed(() => Object.fromEntries(d.value.accounts.map((a) => [a.id, a])))
const catById = computed(() => Object.fromEntries(d.value.categories.map((c) => [c.id, c])))
const bal = computed(() => balances(d.value.accounts, d.value.txns.filter((t) => t.txn_date <= period.to)))
const total = computed(() => totals(inPeriod.value))
const totalBalance = computed(() => Object.values(bal.value).reduce((a, b) => a + b, 0))

const OWNER_LABEL = { org_unit: 'Church / unit books', group: 'Groups', scc: 'SCCs', project: 'Project funds' }
function summarise(unitIds) {
  const set = new Set(unitIds)
  const accts = d.value.accounts.filter((a) => set.has(a.unit_id))
  const out = { income: 0, expense: 0, balance: 0, byOwner: {} }
  for (const a of accts) {
    const t = totals(inPeriod.value.filter((x) => x.account_id === a.id))
    const o = (out.byOwner[a.owner_type] ||= { income: 0, expense: 0, balance: 0 })
    o.income += t.income; o.expense += t.expense; o.balance += bal.value[a.id] || 0
    out.income += t.income; out.expense += t.expense; out.balance += bal.value[a.id] || 0
  }
  return out
}
const rollup = computed(() => {
  const s = org.scope
  if (!s) return []
  const rows = [{ unit: s, own: true, ...summarise([s.id]) }]
  for (const c of org.children(s.id)) rows.push({ unit: c, ...summarise(org.descendants(c.id).map((u) => u.id)) })
  return rows
})
const ownerSplit = computed(() => summarise(org.scopeIds).byOwner)

const txnRows = computed(() => inPeriod.value
  .filter((t) => !ownerFilter.value || accountById.value[t.account_id]?.owner_type === ownerFilter.value)
  .filter((t) => !q.value || [t.description, t.reference, t.party_name].join(' ').toLowerCase().includes(q.value.toLowerCase()))
  .sort((a, b) => b.txn_date.localeCompare(a.txn_date) || (b.created_at || '').localeCompare(a.created_at || '')))

const canWrite = computed(() => auth.canOnUnit('finance.write', org.scope?.id) || d.value.accounts.some((a) => auth.canWrite('accounts', a.unit_id, ['group', 'scc'].includes(a.owner_type) ? `${a.owner_type}:${a.owner_id}` : null)))

// Transfers between accounts: two linked transactions.
const transfer = reactive({ open: false, from: '', to: '', amount: null, date: today(), description: '' })
async function doTransfer() {
  if (!transfer.from || !transfer.to || transfer.from === transfer.to || !(transfer.amount > 0)) return
  const id = uuid()
  const base = { amount: Number(transfer.amount), txn_date: transfer.date, transfer_id: id, payment_method: 'bank', description: transfer.description || 'Transfer' }
  await save('transactions', { ...base, account_id: transfer.from, type: 'transfer_out', party_name: accountById.value[transfer.to]?.name })
  await save('transactions', { ...base, account_id: transfer.to, type: 'transfer_in', party_name: accountById.value[transfer.from]?.name })
  Object.assign(transfer, { open: false, amount: null, description: '' })
}
const accountLabel = (a) => `${a.name} · ${d.value.owners[a.owner_id] || ''}`
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Finance</h1><p class="text-sm text-slate-500">{{ org.scope?.name }} and everything below · each unit, group and SCC keeps independent books</p></div>
      <div v-if="canWrite" class="flex flex-wrap gap-2">
        <button class="btn-secondary" @click="transfer.open = true">Transfer</button>
        <button class="btn-secondary" @click="modal = { entity: 'accounts', fixed: { owner_type: 'org_unit' }, record: { owner_id: org.scope?.id, type: 'bank', opening_balance: 0, is_active: true }, title: `New account for ${org.scope?.name}` }">+ Account</button>
        <button class="btn-primary" @click="modal = { entity: 'transactions', record: { type: 'income', txn_date: today(), payment_method: 'cash' }, title: 'Record transaction' }">+ Transaction</button>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-sm">
      <label class="text-slate-500">Period</label>
      <input v-model="period.from" type="date" class="input w-auto" /> <span class="text-slate-400">to</span> <input v-model="period.to" type="date" class="input w-auto" />
    </div>

    <div class="flex gap-6 overflow-x-auto border-b border-slate-200">
      <button v-for="[k, l] in [['overview', 'Consolidated overview'], ['accounts', 'Accounts'], ['transactions', 'Transactions'], ['categories', 'Categories']]" :key="k" :class="['tab', tab === k && 'tab-active']" @click="tab = k">{{ l }}</button>
    </div>

    <template v-if="tab === 'overview'">
      <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="card p-4"><p class="text-xs text-slate-500">Income</p><p class="text-xl font-semibold tabular-nums">{{ money(total.income) }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Expense</p><p class="text-xl font-semibold tabular-nums">{{ money(total.expense) }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Surplus / (deficit)</p><p :class="['text-xl font-semibold tabular-nums', total.net < 0 && 'text-rose-700']">{{ money(total.net) }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Cash & bank at {{ date(period.to) }}</p><p class="text-xl font-semibold tabular-nums">{{ money(totalBalance) }}</p></div>
      </div>

      <div class="card overflow-x-auto">
        <div class="px-4 pt-4"><h2 class="font-semibold">Bird's-eye view by {{ org.levelLabel((org.scope?.level || 0) + 1).toLowerCase() }}</h2><p class="text-xs text-slate-500">Each row totals all books (unit, groups, SCCs, projects) within it. Click a name to drill down.</p></div>
        <table class="table-base mt-3">
          <thead><tr><th>Unit</th><th class="text-right">Income</th><th class="text-right">Expense</th><th class="text-right">Net</th><th class="text-right">Balance</th><th class="hidden text-right md:table-cell">Groups bal.</th><th class="hidden text-right md:table-cell">SCCs bal.</th></tr></thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="r in rollup" :key="r.unit.id" :class="r.own && 'bg-slate-50/60'">
              <td><button class="font-medium text-brand-700 hover:underline" :disabled="r.own" @click="org.setScope(r.unit.id)">{{ r.own ? `${r.unit.name} (own books)` : r.unit.name }}</button></td>
              <td class="text-right tabular-nums">{{ money(r.income) }}</td><td class="text-right tabular-nums">{{ money(r.expense) }}</td>
              <td :class="['text-right tabular-nums', r.income - r.expense < 0 && 'text-rose-700']">{{ money(r.income - r.expense) }}</td>
              <td class="text-right font-medium tabular-nums">{{ money(r.balance) }}</td>
              <td class="hidden text-right tabular-nums md:table-cell">{{ money(r.byOwner.group?.balance || 0) }}</td>
              <td class="hidden text-right tabular-nums md:table-cell">{{ money(r.byOwner.scc?.balance || 0) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="grid gap-4 lg:grid-cols-3">
        <div class="card p-5 lg:col-span-2"><h2 class="mb-3 font-semibold">Monthly trend · last 12 months</h2><IncomeExpenseChart :rows="monthly(d.txns, 12)" /></div>
        <div class="card p-5">
          <h2 class="mb-3 font-semibold">Books by owner</h2>
          <ul class="space-y-3 text-sm">
            <li v-for="(v, k) in ownerSplit" :key="k"><p class="font-medium">{{ OWNER_LABEL[k] || k }}</p>
              <p class="text-xs text-slate-500">In {{ money(v.income) }} · Out {{ money(v.expense) }} · Balance <span class="font-medium text-slate-800">{{ money(v.balance) }}</span></p></li>
          </ul>
        </div>
      </div>
      <div class="grid gap-4 md:grid-cols-2">
        <div class="card p-5"><h2 class="mb-3 font-semibold">Income by category</h2><HBarList :rows="byCategory(inPeriod, d.categories, 'income').slice(0, 8)" :format="(v) => money(v)" color="#257de0" /></div>
        <div class="card p-5"><h2 class="mb-3 font-semibold">Expense by category</h2><HBarList :rows="byCategory(inPeriod, d.categories, 'expense').slice(0, 8)" :format="(v) => money(v)" color="#f47230" /></div>
      </div>
    </template>

    <div v-if="tab === 'accounts'" class="card overflow-x-auto">
      <div class="p-3"><select v-model="ownerFilter" class="input w-auto"><option value="">All owners</option><option v-for="(l, k) in OWNER_LABEL" :key="k" :value="k">{{ l }}</option></select></div>
      <table class="table-base">
        <thead><tr><th>Account</th><th>Owner</th><th class="hidden sm:table-cell">Type</th><th class="hidden md:table-cell">Unit</th><th class="text-right">Balance</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="a in d.accounts.filter((a) => !ownerFilter || a.owner_type === ownerFilter).sort((x, y) => x.owner_type.localeCompare(y.owner_type) || x.name.localeCompare(y.name))" :key="a.id" class="hover:bg-slate-50">
            <td><RouterLink :to="`/finance/accounts/${a.id}`" class="font-medium text-brand-700 hover:underline">{{ a.name }}</RouterLink> <PendingDot :record="a" /></td>
            <td><span class="badge bg-slate-100 text-slate-700">{{ OWNER_LABEL[a.owner_type] }}</span> {{ d.owners[a.owner_id] }}</td>
            <td class="hidden capitalize sm:table-cell">{{ titleCase(a.type) }}</td><td class="hidden md:table-cell">{{ org.name(a.unit_id) }}</td>
            <td class="text-right font-medium tabular-nums">{{ money(bal[a.id]) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="tab === 'transactions'" class="card overflow-x-auto">
      <div class="flex flex-wrap gap-2 p-3"><input v-model="q" class="input max-w-xs" placeholder="Search description, reference…" />
        <select v-model="ownerFilter" class="input w-auto"><option value="">All books</option><option v-for="(l, k) in OWNER_LABEL" :key="k" :value="k">{{ l }}</option></select></div>
      <table class="table-base">
        <thead><tr><th>Date</th><th>Description</th><th class="hidden md:table-cell">Account</th><th class="hidden lg:table-cell">Category</th><th class="text-right">In</th><th class="text-right">Out</th><th /></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="t in txnRows.slice(0, limit)" :key="t.id" :class="t.status === 'void' && 'opacity-50 line-through'">
            <td class="whitespace-nowrap">{{ date(t.txn_date) }}</td>
            <td>{{ t.description || '—' }}<span v-if="t.reference" class="text-xs text-slate-400"> · {{ t.reference }}</span> <PendingDot :record="t" /></td>
            <td class="hidden md:table-cell">{{ accountById[t.account_id]?.name }}</td><td class="hidden lg:table-cell">{{ catById[t.category_id]?.name || (t.type.startsWith('transfer') ? 'Transfer' : '—') }}</td>
            <td class="text-right tabular-nums text-slate-900">{{ ['income', 'transfer_in'].includes(t.type) ? money(t.amount) : '' }}</td>
            <td class="text-right tabular-nums text-slate-900">{{ ['expense', 'transfer_out'].includes(t.type) ? money(t.amount) : '' }}</td>
            <td class="text-right"><button v-if="canWrite && !t.contribution_id && !t.transfer_id" class="btn-ghost btn-sm" @click="modal = { entity: 'transactions', record: t, title: 'Edit transaction' }">Edit</button></td>
          </tr>
        </tbody>
      </table>
      <div v-if="txnRows.length > limit" class="p-3 text-center"><button class="btn-secondary" @click="limit += 100">Show more</button></div>
    </div>

    <div v-if="tab === 'categories'" class="grid gap-4 md:grid-cols-2">
      <div v-for="type in ['income', 'expense']" :key="type" class="card p-4">
        <div class="mb-2 flex justify-between"><h2 class="font-semibold capitalize">{{ type }} categories</h2>
          <button v-if="canWrite" class="btn-ghost btn-sm" @click="modal = { entity: 'finance_categories', fixed: { type, unit_id: org.scope?.id }, title: `New ${type} category` }">+ Add</button></div>
        <ul class="divide-y divide-slate-100 text-sm"><li v-for="c in d.categories.filter((c) => c.type === type)" :key="c.id" class="py-1.5">{{ c.name }} <span v-if="!c.unit_id" class="text-xs text-slate-400">(shared)</span></li></ul>
      </div>
    </div>

    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" @close="modal = null" />
    <Modal :open="transfer.open" title="Transfer between accounts" size="sm" @close="transfer.open = false">
      <div class="space-y-3">
        <div><label class="label">From</label><select v-model="transfer.from" class="input"><option v-for="a in d.accounts" :key="a.id" :value="a.id">{{ accountLabel(a) }} ({{ money(bal[a.id]) }})</option></select></div>
        <div><label class="label">To</label><select v-model="transfer.to" class="input"><option v-for="a in d.accounts.filter((a) => a.id !== transfer.from)" :key="a.id" :value="a.id">{{ accountLabel(a) }}</option></select></div>
        <div class="grid grid-cols-2 gap-3"><div><label class="label">Amount</label><input v-model.number="transfer.amount" type="number" min="0" class="input" /></div><div><label class="label">Date</label><input v-model="transfer.date" type="date" class="input" /></div></div>
        <div><label class="label">Description</label><input v-model="transfer.description" class="input" placeholder="e.g. Banking Sunday collections" /></div>
        <div class="flex justify-end gap-2"><button class="btn-secondary" @click="transfer.open = false">Cancel</button><button class="btn-primary" @click="doTransfer">Transfer</button></div>
      </div>
    </Modal>
  </div>
</template>
