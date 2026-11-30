<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import FormModal from '../components/FormModal.vue'
import PendingDot from '../components/PendingDot.vue'
import { db } from '../lib/db'
import { age, date, fullName, money, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { remove, save } from '../lib/repo'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const route = useRoute()
const router = useRouter()
const org = useOrgStore()
const auth = useAuthStore()
const editing = ref(false)
const addGroup = ref('')

const d = useLive(async () => {
  const m = await db.members.get(route.params.id)
  if (!m) return { m: null }
  const [family, scc, memberships, groups, positions, donors] = await Promise.all([
    m.family_id ? db.families.get(m.family_id) : null, m.scc_id ? db.sccs.get(m.scc_id) : null,
    db.group_members.where('member_id').equals(m.id).toArray(), db.groups.toArray(),
    db.leadership_positions.where('member_id').equals(m.id).toArray(), db.donors.where('member_id').equals(m.id).toArray(),
  ])
  const contributions = donors.length ? await db.contributions.where('donor_id').anyOf(donors.map((x) => x.id)).toArray() : []
  const campaigns = Object.fromEntries((await db.campaigns.toArray()).map((c) => [c.id, c]))
  const relatives = m.family_id ? (await db.members.where('family_id').equals(m.family_id).toArray()).filter((x) => x.id !== m.id) : []
  return { m, family, scc, memberships, groups, positions, contributions, campaigns, relatives }
}, [() => route.params.id], { m: undefined })

const groupsById = computed(() => Object.fromEntries((d.value.groups || []).map((g) => [g.id, g])))
const canWrite = computed(() => d.value.m && auth.canWrite('members', d.value.m.unit_id))
const availableGroups = computed(() => {
  const m = d.value.m
  if (!m) return []
  const mine = new Set(d.value.memberships.map((x) => x.group_id))
  const lineage = org.trail(m.unit_id).map((u) => u.id)
  return (d.value.groups || []).filter((g) => !mine.has(g.id) && lineage.includes(g.unit_id))
})
const sacraments = computed(() => d.value.m ? [
  ['Baptism', d.value.m.baptism_date, d.value.m.baptism_place], ['First Holy Communion', d.value.m.first_communion_date],
  ['Confirmation', d.value.m.confirmation_date], ['Marriage', d.value.m.marriage_date],
] : [])

async function joinGroup() {
  if (!addGroup.value) return
  await save('group_members', { group_id: addGroup.value, member_id: d.value.m.id, joined_on: new Date().toISOString().slice(0, 10), status: 'active' })
  addGroup.value = ''
}
async function del() {
  if (confirm('Delete this member record?')) { await remove('members', d.value.m.id); router.push('/members') }
}
</script>

<template>
  <div v-if="d.m" class="space-y-4">
    <RouterLink to="/members" class="text-sm text-brand-700 hover:underline">← Membership</RouterLink>
    <div class="card flex flex-wrap items-start justify-between gap-4 p-5">
      <div class="flex items-center gap-4">
        <div class="flex h-14 w-14 items-center justify-center rounded-full bg-brand-100 text-lg font-semibold text-brand-800">{{ d.m.first_name[0] }}{{ d.m.last_name[0] }}</div>
        <div>
          <h1 class="text-xl font-semibold">{{ fullName(d.m) }} <PendingDot :record="d.m" /></h1>
          <p class="text-sm text-slate-500">{{ d.m.member_no || 'Number assigned on sync' }} · {{ org.name(d.m.unit_id) }} · <span class="capitalize">{{ d.m.status || 'active' }}</span></p>
          <p class="text-sm text-slate-500">{{ d.m.baptismal_name ? `Baptismal name: ${d.m.baptismal_name} · ` : '' }}{{ age(d.m.date_of_birth) != null ? `${age(d.m.date_of_birth)} yrs` : '' }} {{ d.m.gender ? '· ' + d.m.gender : '' }}</p>
        </div>
      </div>
      <div v-if="canWrite" class="flex gap-2"><button class="btn-secondary" @click="editing = true">Edit</button><button class="btn-ghost text-rose-600" @click="del">Delete</button></div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
      <div class="card p-5 text-sm">
        <h2 class="mb-3 font-semibold">Contact & household</h2>
        <dl class="space-y-2">
          <div><dt class="text-xs text-slate-500">Phone</dt><dd>{{ d.m.phone || '—' }}</dd></div>
          <div><dt class="text-xs text-slate-500">Email</dt><dd>{{ d.m.email || '—' }}</dd></div>
          <div><dt class="text-xs text-slate-500">Occupation</dt><dd>{{ d.m.occupation || '—' }}</dd></div>
          <div><dt class="text-xs text-slate-500">Family</dt><dd><RouterLink v-if="d.family" :to="`/families/${d.family.id}`" class="text-brand-700 hover:underline">{{ d.family.name }}</RouterLink><span v-else>—</span> <span v-if="d.m.relationship_to_head" class="text-slate-500">({{ d.m.relationship_to_head }})</span></dd></div>
          <div><dt class="text-xs text-slate-500">Small Christian Community</dt><dd><RouterLink v-if="d.scc" :to="`/groups/scc/${d.scc.id}`" class="text-brand-700 hover:underline">{{ d.scc.name }}</RouterLink><span v-else>—</span></dd></div>
        </dl>
        <div v-if="d.relatives.length" class="mt-4"><p class="mb-1 text-xs text-slate-500">Household members</p>
          <RouterLink v-for="r in d.relatives" :key="r.id" :to="`/members/${r.id}`" class="block text-brand-700 hover:underline">{{ fullName(r) }} <span class="text-slate-400">· {{ r.relationship_to_head }}</span></RouterLink></div>
      </div>
      <div class="card p-5 text-sm">
        <h2 class="mb-3 font-semibold">Sacraments</h2>
        <ul class="space-y-2.5">
          <li v-for="[name, when, where] in sacraments" :key="name" class="flex items-start justify-between gap-3">
            <span class="flex shrink-0 items-center gap-2"><span :class="['h-2 w-2 rounded-full', when ? 'bg-emerald-500' : 'bg-slate-300']" />{{ name }}</span>
            <span class="text-right text-slate-500">{{ when ? date(when) : 'Not recorded' }}<span v-if="where" class="block text-xs">{{ where }}</span></span>
          </li>
        </ul>
      </div>
      <div class="card p-5 text-sm">
        <h2 class="mb-3 font-semibold">Groups & offices</h2>
        <ul class="space-y-1.5">
          <li v-for="p in d.positions.filter((p) => p.is_current)" :key="p.id" class="font-medium text-brand-800">★ {{ titleCase(p.role) }} · {{ groupsById[p.owner_id]?.name || 'SCC' }}</li>
          <li v-for="gm in d.memberships" :key="gm.id"><RouterLink :to="`/groups/group/${gm.group_id}`" class="text-brand-700 hover:underline">{{ groupsById[gm.group_id]?.name || 'Group' }}</RouterLink> <span class="text-slate-400">since {{ date(gm.joined_on) }}</span></li>
          <li v-if="!d.memberships.length" class="text-slate-500">Not in any group.</li>
        </ul>
        <div v-if="auth.canAnywhere('groups.write')" class="mt-3 flex gap-2">
          <select v-model="addGroup" class="input"><option value="">Add to group…</option><option v-for="g in availableGroups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
          <button class="btn-secondary" :disabled="!addGroup" @click="joinGroup">Add</button>
        </div>
      </div>
    </div>

    <div v-if="d.contributions.length" class="card p-5 text-sm">
      <h2 class="mb-3 font-semibold">Giving history</h2>
      <table class="table-base"><thead><tr><th>Date</th><th>Cause</th><th>Receipt</th><th class="text-right">Amount</th></tr></thead>
        <tbody class="divide-y divide-slate-100"><tr v-for="c in d.contributions" :key="c.id"><td>{{ date(c.contribution_date) }}</td><td>{{ d.campaigns[c.campaign_id]?.name }}</td><td>{{ c.receipt_no }}</td><td class="text-right tabular-nums">{{ money(c.amount) }}</td></tr></tbody></table>
    </div>
    <FormModal :open="editing" title="Edit member" entity="members" :record="d.m" size="xl" @close="editing = false" />
  </div>
  <p v-else-if="d.m === null" class="text-slate-500">Member not found on this device.</p>
</template>
