<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import FormModal from '../components/FormModal.vue'
import Modal from '../components/Modal.vue'
import PendingDot from '../components/PendingDot.vue'
import ProgressBar from '../components/ProgressBar.vue'
import { db } from '../lib/db'
import { date, money, pct, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { ownerRefOf } from '../lib/permissions'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const route = useRoute()
const org = useOrgStore()
const auth = useAuthStore()
const tab = ref('contributions')
const modal = ref(null)
const receipt = ref(null)

const d = useLive(async () => {
  const c = await db.campaigns.get(route.params.id)
  if (!c) return { c: null }
  const [contributions, pledges, donors] = await Promise.all([db.contributions.where('campaign_id').equals(c.id).toArray(), db.pledges.where('campaign_id').equals(c.id).toArray(), db.donors.toArray()])
  const project = c.project_id ? await db.projects.get(c.project_id) : null
  const account = c.account_id ? await db.accounts.get(c.account_id) : null
  return { c, contributions, pledges, donors: Object.fromEntries(donors.map((x) => [x.id, x])), project, account }
}, [() => route.params.id], { c: undefined })

const raised = computed(() => (d.value.contributions || []).reduce((s, x) => s + Number(x.amount), 0))
const paidOn = (p) => d.value.contributions.filter((x) => x.pledge_id === p.id).reduce((s, x) => s + Number(x.amount), 0)
const canWrite = computed(() => d.value.c && auth.canWrite('contributions', d.value.c.unit_id, ownerRefOf('campaigns', d.value.c)))
const printNow = () => window.print()
const donorName = (id) => (d.value.donors[id]?.is_anonymous ? 'Anonymous' : d.value.donors[id]?.name || 'Unnamed')
</script>

<template>
  <div v-if="d.c" class="space-y-4">
    <RouterLink to="/giving" class="text-sm text-brand-700 hover:underline">← Giving</RouterLink>
    <div class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div><p class="text-xs uppercase tracking-wide text-slate-500">{{ titleCase(d.c.type) }} · {{ org.name(d.c.unit_id) }}</p>
          <h1 class="text-xl font-semibold">{{ d.c.name }}</h1>
          <p class="text-sm text-slate-500"><RouterLink v-if="d.project" :to="`/projects/${d.project.id}`" class="text-brand-700 hover:underline">Project: {{ d.project.name }}</RouterLink>
            {{ d.account ? ` · Posts to ${d.account.name}` : ' · No receiving account (not posted to the books)' }}</p></div>
        <div v-if="canWrite" class="flex gap-2">
          <button class="btn-secondary" @click="modal = { entity: 'campaigns', record: d.c, title: 'Edit campaign' }">Edit</button>
          <button class="btn-secondary" @click="modal = { entity: 'pledges', fixed: { campaign_id: d.c.id }, title: 'Record pledge' }">+ Pledge</button>
          <button class="btn-primary" @click="modal = { entity: 'contributions', fixed: { campaign_id: d.c.id }, title: 'Record contribution' }">+ Contribution</button>
        </div>
      </div>
      <p v-if="d.c.description" class="mt-2 text-sm text-slate-600">{{ d.c.description }}</p>
      <div class="mt-4 grid gap-4 sm:grid-cols-3">
        <div><p class="text-xs text-slate-500">Raised</p><p class="text-lg font-semibold tabular-nums">{{ money(raised) }}</p></div>
        <div><p class="text-xs text-slate-500">Target</p><p class="text-lg font-semibold tabular-nums">{{ Number(d.c.target_amount) ? money(d.c.target_amount) : 'Open' }}</p></div>
        <div><p class="text-xs text-slate-500">Pledged</p><p class="text-lg font-semibold tabular-nums">{{ money(d.pledges.filter((p) => p.status !== 'cancelled').reduce((s, p) => s + Number(p.amount), 0)) }}</p></div>
      </div>
      <ProgressBar v-if="Number(d.c.target_amount)" class="mt-3" label="Towards target" :value="raised" :max="Number(d.c.target_amount)" />
    </div>

    <div class="flex gap-6 border-b border-slate-200">
      <button :class="['tab', tab === 'contributions' && 'tab-active']" @click="tab = 'contributions'">Contributions ({{ d.contributions.length }})</button>
      <button :class="['tab', tab === 'pledges' && 'tab-active']" @click="tab = 'pledges'">Pledges ({{ d.pledges.length }})</button>
    </div>
    <div v-if="tab === 'contributions'" class="card overflow-x-auto">
      <table class="table-base"><thead><tr><th>Date</th><th>Donor</th><th class="hidden sm:table-cell">Method</th><th class="hidden sm:table-cell">Reference</th><th class="text-right">Amount</th><th /></tr></thead>
        <tbody class="divide-y divide-slate-100"><tr v-for="x in [...d.contributions].sort((a, b) => b.contribution_date.localeCompare(a.contribution_date))" :key="x.id">
          <td>{{ date(x.contribution_date) }}</td><td>{{ donorName(x.donor_id) }} <PendingDot :record="x" /></td><td class="hidden capitalize sm:table-cell">{{ x.payment_method }}</td><td class="hidden sm:table-cell">{{ x.reference || '—' }}</td>
          <td class="text-right tabular-nums">{{ money(x.amount) }}</td><td class="text-right"><button class="btn-ghost btn-sm" @click="receipt = x">Receipt</button></td></tr></tbody></table>
    </div>
    <div v-if="tab === 'pledges'" class="card overflow-x-auto">
      <table class="table-base"><thead><tr><th>Donor</th><th>Pledged</th><th>Paid</th><th class="w-40">Progress</th><th>Due</th><th>Status</th></tr></thead>
        <tbody class="divide-y divide-slate-100"><tr v-for="p in d.pledges" :key="p.id">
          <td>{{ donorName(p.donor_id) }} <PendingDot :record="p" /></td><td class="tabular-nums">{{ money(p.amount) }}</td><td class="tabular-nums">{{ money(paidOn(p)) }}</td>
          <td><ProgressBar :value="paidOn(p)" :max="Number(p.amount)" /></td><td>{{ date(p.due_date) }}</td><td class="capitalize">{{ p.status }} ({{ pct(paidOn(p), p.amount) }}%)</td></tr></tbody></table>
    </div>

    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" @close="modal = null" />
    <Modal :open="!!receipt" title="Contribution receipt" size="sm" @close="receipt = null">
      <div v-if="receipt" id="receipt" class="space-y-1 text-sm">
        <p class="text-center font-semibold">{{ org.name(d.c.unit_id) }}</p>
        <p class="text-center text-xs text-slate-500">Official receipt · {{ receipt.receipt_no || 'number issued on sync' }}</p>
        <hr class="my-2" />
        <p><span class="text-slate-500">Received from:</span> {{ donorName(receipt.donor_id) }}</p>
        <p><span class="text-slate-500">Amount:</span> <b>{{ money(receipt.amount) }}</b></p>
        <p><span class="text-slate-500">Towards:</span> {{ d.c.name }}</p>
        <p><span class="text-slate-500">Date:</span> {{ date(receipt.contribution_date) }} · {{ receipt.payment_method }} {{ receipt.reference || '' }}</p>
        <p class="pt-3 text-center text-xs italic text-slate-500">“God loves a cheerful giver.” 2 Cor 9:7</p>
        <div class="pt-3 text-right"><button class="btn-primary btn-sm" @click="printNow">Print</button></div>
      </div>
    </Modal>
  </div>
</template>
