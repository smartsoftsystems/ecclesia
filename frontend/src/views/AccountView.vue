<script setup>
import { computed, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import FormModal from '../components/FormModal.vue'
import PendingDot from '../components/PendingDot.vue'
import { db } from '../lib/db'
import { posted } from '../lib/finance'
import { date, money, titleCase, today } from '../lib/format'
import { useLive } from '../lib/live'
import { save } from '../lib/repo'
import { ownerRefOf } from '../lib/permissions'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const route = useRoute()
const org = useOrgStore()
const auth = useAuthStore()
const modal = ref(null)
const period = reactive({ from: `${new Date().getFullYear()}-01-01`, to: today() })

const d = useLive(async () => {
  const a = await db.accounts.get(route.params.id)
  if (!a) return { a: null }
  const [txns, cats] = await Promise.all([db.transactions.where('account_id').equals(a.id).toArray(), db.finance_categories.toArray()])
  const owner = a.owner_type === 'org_unit' ? org.byId[a.owner_id] : await db[{ group: 'groups', scc: 'sccs', project: 'projects' }[a.owner_type]].get(a.owner_id)
  return { a, txns, cats: Object.fromEntries(cats.map((c) => [c.id, c.name])), owner }
}, [() => route.params.id], { a: undefined })

const sign = (t) => (['income', 'transfer_in'].includes(t.type) ? 1 : -1)
const statement = computed(() => {
  if (!d.value.a) return null
  const all = posted(d.value.txns).sort((x, y) => x.txn_date.localeCompare(y.txn_date) || (x.created_at || '').localeCompare(y.created_at || ''))
  let running = Number(d.value.a.opening_balance || 0)
  for (const t of all.filter((t) => t.txn_date < period.from)) running += sign(t) * Number(t.amount)
  const opening = running
  const lines = all.filter((t) => t.txn_date >= period.from && t.txn_date <= period.to).map((t) => ({ ...t, balance: (running += sign(t) * Number(t.amount)) }))
  return { opening, lines, closing: running }
})
const canWrite = computed(() => d.value.a && auth.canWrite('transactions', d.value.a.unit_id, ownerRefOf('accounts', d.value.a)))
async function voidTxn(t) { if (confirm('Void this transaction? It stays on record but no longer counts.')) await save('transactions', { id: t.id, status: 'void' }) }
function print() { window.print() }
</script>

<template>
  <div v-if="d.a && statement" class="space-y-4">
    <RouterLink to="/finance?tab=accounts" class="text-sm text-brand-700 hover:underline print:hidden">← Accounts</RouterLink>
    <div class="card flex flex-wrap items-start justify-between gap-3 p-5">
      <div><p class="text-xs uppercase tracking-wide text-slate-500">{{ titleCase(d.a.owner_type) }} · {{ d.owner?.name }}</p>
        <h1 class="text-xl font-semibold">{{ d.a.name }}</h1>
        <p class="text-sm text-slate-500">{{ titleCase(d.a.type) }} {{ d.a.bank_name ? '· ' + d.a.bank_name : '' }} {{ d.a.account_number ? '· ' + d.a.account_number : '' }} · {{ org.name(d.a.unit_id) }}</p></div>
      <div class="flex gap-2 print:hidden">
        <button class="btn-secondary" @click="print">Print statement</button>
        <button v-if="canWrite" class="btn-secondary" @click="modal = { entity: 'accounts', record: d.a, title: 'Edit account' }">Edit</button>
        <button v-if="canWrite" class="btn-primary" @click="modal = { entity: 'transactions', fixed: { account_id: d.a.id }, record: { type: 'income', txn_date: today(), payment_method: 'cash' }, title: 'Record transaction' }">+ Transaction</button>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-2 text-sm print:hidden"><input v-model="period.from" type="date" class="input w-auto" /> to <input v-model="period.to" type="date" class="input w-auto" /></div>
    <div class="card overflow-x-auto">
      <table class="table-base">
        <thead><tr><th>Date</th><th>Details</th><th class="hidden md:table-cell">Category</th><th class="text-right">Money in</th><th class="text-right">Money out</th><th class="text-right">Balance</th><th class="print:hidden" /></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr class="bg-slate-50"><td>{{ date(period.from) }}</td><td colspan="4" class="font-medium">Opening balance</td><td class="text-right font-medium tabular-nums">{{ money(statement.opening) }}</td><td class="print:hidden" /></tr>
          <tr v-for="t in statement.lines" :key="t.id">
            <td class="whitespace-nowrap">{{ date(t.txn_date) }}</td>
            <td>{{ t.description || titleCase(t.type) }}<span v-if="t.party_name" class="text-slate-500"> · {{ t.party_name }}</span><span v-if="t.reference" class="text-xs text-slate-400"> · {{ t.reference }}</span> <PendingDot :record="t" /></td>
            <td class="hidden md:table-cell">{{ d.cats[t.category_id] || '' }}</td>
            <td class="text-right tabular-nums">{{ sign(t) > 0 ? money(t.amount) : '' }}</td><td class="text-right tabular-nums">{{ sign(t) < 0 ? money(t.amount) : '' }}</td>
            <td class="text-right tabular-nums">{{ money(t.balance) }}</td>
            <td class="text-right print:hidden"><button v-if="canWrite && !t.contribution_id && !t.transfer_id" class="btn-ghost btn-sm" @click="voidTxn(t)">Void</button></td>
          </tr>
          <tr class="bg-slate-50"><td>{{ date(period.to) }}</td><td colspan="4" class="font-semibold">Closing balance</td><td class="text-right font-semibold tabular-nums">{{ money(statement.closing) }}</td><td class="print:hidden" /></tr>
        </tbody>
      </table>
    </div>
    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" @close="modal = null" />
  </div>
</template>
