<script setup>
import { computed, ref } from 'vue'
import FormModal from '../components/FormModal.vue'
import PendingDot from '../components/PendingDot.vue'
import ProgressBar from '../components/ProgressBar.vue'
import { db } from '../lib/db'
import { date, money, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const tab = ref('campaigns')
const modal = ref(null)
const q = ref('')
const showClosed = ref(false)

const d = useLive(async () => {
  const visible = new Set([...org.scopeIds, ...org.trail(org.scope?.id).map((u) => u.id)])
  const [campaigns, contributions, pledges, donors] = await Promise.all([db.campaigns.toArray(), db.contributions.toArray(), db.pledges.toArray(), db.donors.toArray()])
  const camp = campaigns.filter((c) => visible.has(c.unit_id))
  const ids = new Set(camp.map((c) => c.id))
  return {
    campaigns: camp.map((c) => ({ ...c, raised: contributions.filter((x) => x.campaign_id === c.id).reduce((s, x) => s + Number(x.amount), 0),
      pledged: pledges.filter((p) => p.campaign_id === c.id && p.status !== 'cancelled').reduce((s, p) => s + Number(p.amount), 0),
      givers: new Set(contributions.filter((x) => x.campaign_id === c.id).map((x) => x.donor_id)).size })),
    contributions: contributions.filter((c) => ids.has(c.campaign_id)),
    donors: donors.filter((x) => org.scopeIds.includes(x.unit_id)).map((x) => ({ ...x, total: contributions.filter((c) => c.donor_id === x.id).reduce((s, c) => s + Number(c.amount), 0), count: contributions.filter((c) => c.donor_id === x.id).length })),
  }
}, [() => org.scopeIds], { campaigns: [], contributions: [], donors: [] })

const campById = computed(() => Object.fromEntries(d.value.campaigns.map((c) => [c.id, c])))
const donorById = computed(() => Object.fromEntries(d.value.donors.map((c) => [c.id, c])))
const ytd = computed(() => d.value.contributions.filter((c) => c.contribution_date >= `${new Date().getFullYear()}-01-01`).reduce((s, c) => s + Number(c.amount), 0))
const canWrite = computed(() => auth.canAnywhere('contributions.write'))
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Giving & Donors</h1><p class="text-sm text-slate-500">Contributions, pledges and donors for projects, harambees, tithe and other causes</p></div>
      <div v-if="canWrite" class="flex gap-2">
        <button class="btn-secondary" @click="modal = { entity: 'donors', title: 'New donor' }">+ Donor</button>
        <button class="btn-primary" @click="modal = { entity: 'campaigns', record: { owner_type: 'org_unit', owner_id: org.scope?.id, status: 'active', type: 'general' }, fixed: { owner_type: 'org_unit', owner_id: org.scope?.id }, title: 'New campaign / cause' }">+ Campaign</button>
      </div>
    </div>
    <div class="grid grid-cols-3 gap-3">
      <div class="card p-4"><p class="text-xs text-slate-500">Given this year</p><p class="text-lg font-semibold tabular-nums">{{ money(ytd) }}</p></div>
      <div class="card p-4"><p class="text-xs text-slate-500">Active campaigns</p><p class="text-lg font-semibold">{{ d.campaigns.filter((c) => c.status === 'active').length }}</p></div>
      <div class="card p-4"><p class="text-xs text-slate-500">Donors</p><p class="text-lg font-semibold">{{ d.donors.length }}</p></div>
    </div>
    <div class="flex gap-6 border-b border-slate-200">
      <button v-for="[k, l] in [['campaigns', 'Campaigns'], ['contributions', 'Recent contributions'], ['donors', 'Donors']]" :key="k" :class="['tab', tab === k && 'tab-active']" @click="tab = k">{{ l }}</button>
    </div>

    <template v-if="tab === 'campaigns'">
      <label class="flex items-center gap-2 text-sm text-slate-600"><input v-model="showClosed" type="checkbox" class="rounded border-slate-300" /> Show closed</label>
      <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        <RouterLink v-for="c in d.campaigns.filter((c) => showClosed || c.status === 'active')" :key="c.id" :to="`/giving/${c.id}`" class="card block p-4 hover:ring-brand-200">
          <div class="flex items-start justify-between gap-2"><p class="font-medium text-slate-900">{{ c.name }}</p><span class="badge shrink-0 bg-brand-50 text-brand-800">{{ titleCase(c.type) }}</span></div>
          <p class="mb-3 text-xs text-slate-500">{{ org.name(c.unit_id) }} · {{ c.givers }} givers{{ c.end_date ? ' · ends ' + date(c.end_date) : '' }}</p>
          <ProgressBar v-if="Number(c.target_amount) > 0" :label="`${money(c.raised)} of ${money(c.target_amount)}`" :value="c.raised" :max="Number(c.target_amount)" />
          <p v-else class="text-sm font-medium tabular-nums">{{ money(c.raised) }} received</p>
          <p v-if="c.pledged" class="mt-1 text-xs text-slate-500">Pledged: {{ money(c.pledged) }}</p>
        </RouterLink>
      </div>
    </template>

    <div v-if="tab === 'contributions'" class="card overflow-x-auto">
      <table class="table-base"><thead><tr><th>Date</th><th>Donor</th><th>Cause</th><th class="hidden sm:table-cell">Method</th><th class="hidden md:table-cell">Receipt</th><th class="text-right">Amount</th></tr></thead>
        <tbody class="divide-y divide-slate-100"><tr v-for="c in [...d.contributions].sort((a, b) => b.contribution_date.localeCompare(a.contribution_date)).slice(0, 100)" :key="c.id">
          <td>{{ date(c.contribution_date) }}</td><td>{{ donorById[c.donor_id]?.is_anonymous ? 'Anonymous' : donorById[c.donor_id]?.name || '—' }} <PendingDot :record="c" /></td>
          <td>{{ campById[c.campaign_id]?.name }}</td><td class="hidden capitalize sm:table-cell">{{ c.payment_method === 'mpesa' ? 'M-Pesa' : c.payment_method }}</td><td class="hidden md:table-cell">{{ c.receipt_no || 'on sync' }}</td>
          <td class="text-right tabular-nums">{{ money(c.amount) }}</td></tr></tbody></table>
    </div>

    <div v-if="tab === 'donors'" class="card overflow-x-auto">
      <div class="p-3"><input v-model="q" class="input max-w-xs" placeholder="Search donors…" /></div>
      <table class="table-base"><thead><tr><th>Donor</th><th>Type</th><th class="hidden sm:table-cell">Phone</th><th class="text-right">Gifts</th><th class="text-right">Total given</th><th /></tr></thead>
        <tbody class="divide-y divide-slate-100"><tr v-for="x in d.donors.filter((x) => !q || x.name.toLowerCase().includes(q.toLowerCase())).sort((a, b) => b.total - a.total)" :key="x.id">
          <td class="font-medium">{{ x.name }} <span v-if="x.is_anonymous" class="badge bg-slate-100">anonymous</span></td><td class="capitalize">{{ x.type }}</td><td class="hidden sm:table-cell">{{ x.phone || '—' }}</td>
          <td class="text-right">{{ x.count }}</td><td class="text-right tabular-nums">{{ money(x.total) }}</td>
          <td class="text-right"><button v-if="canWrite" class="btn-ghost btn-sm" @click="modal = { entity: 'donors', record: x, title: 'Edit donor' }">Edit</button></td></tr></tbody></table>
    </div>
    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" @close="modal = null" />
  </div>
</template>
