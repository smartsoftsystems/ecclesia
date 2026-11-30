<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import EmptyState from '../components/EmptyState.vue'
import FormModal from '../components/FormModal.vue'
import PendingDot from '../components/PendingDot.vue'
import { db } from '../lib/db'
import { balances, totals, yearStart } from '../lib/finance'
import { date, dateTime, fullName, money, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { remove, save } from '../lib/repo'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

/** Detail page shared by groups and SCCs: officials, members, own books, projects. */
const route = useRoute()
const org = useOrgStore()
const auth = useAuthStore()
const type = computed(() => route.params.type) // group | scc
const tab = ref('members')
const modal = ref(null)
const addMember = ref('')
const q = ref('')

const d = useLive(async () => {
  const id = route.params.id
  const entity = type.value === 'scc' ? db.sccs : db.groups
  const g = await entity.get(id)
  if (!g) return { g: null }
  const [positions, accounts, projects, unitMembers] = await Promise.all([
    db.leadership_positions.where('owner_id').equals(id).toArray(), db.accounts.where('owner_id').equals(id).toArray(),
    db.projects.where('owner_id').equals(id).toArray(), db.members.where('unit_id').anyOf(org.descendants(g.unit_id).map((u) => u.id)).toArray(),
  ])
  let memberships = []
  let members = []
  if (type.value === 'group') {
    memberships = await db.group_members.where('group_id').equals(id).toArray()
    const byId = Object.fromEntries((await db.members.bulkGet(memberships.map((m) => m.member_id))).filter(Boolean).map((m) => [m.id, m]))
    members = memberships.map((gm) => ({ ...gm, member: byId[gm.member_id] }))
  } else {
    members = (await db.members.where('scc_id').equals(id).toArray()).map((m) => ({ id: m.id, member: m }))
  }
  const txns = accounts.length ? await db.transactions.where('account_id').anyOf(accounts.map((a) => a.id)).toArray() : []
  const officialMembers = Object.fromEntries((await db.members.bulkGet(positions.map((p) => p.member_id))).filter(Boolean).map((m) => [m.id, m]))
  const events = type.value === 'group' ? await db.events.where('group_id').equals(id).toArray() : []
  const announcements = type.value === 'group' ? await db.announcements.where('group_id').equals(id).toArray() : []
  return { g, positions, accounts, projects, members, memberships, txns, officialMembers, unitMembers, events, announcements }
}, [() => route.params.id], { g: undefined })

const ref_ = computed(() => `${type.value}:${route.params.id}`)
const canManage = computed(() => d.value.g && (auth.canOnUnit(type.value === 'scc' ? 'members.write' : 'groups.write', d.value.g.unit_id) || auth.canViaOfficial('groups.write', ref_.value)))
const canFinanceRead = computed(() => d.value.g && (auth.canOnUnit('finance.read', d.value.g.unit_id) || auth.canViaOfficial('finance.read', ref_.value)))
const canFinanceWrite = computed(() => d.value.g && (auth.canOnUnit('finance.write', d.value.g.unit_id) || auth.canViaOfficial('finance.write', ref_.value)))
const bal = computed(() => (d.value.accounts ? balances(d.value.accounts, d.value.txns) : {}))
const ytd = computed(() => (d.value.txns ? totals(d.value.txns, { from: yearStart() }) : { income: 0, expense: 0 }))
const current = computed(() => (d.value.positions || []).filter((p) => p.is_current).sort((a, b) => ['moderator', 'chairperson', 'vice_moderator', 'secretary', 'treasurer'].indexOf(a.role) - ['moderator', 'chairperson', 'vice_moderator', 'secretary', 'treasurer'].indexOf(b.role)))
const past = computed(() => (d.value.positions || []).filter((p) => !p.is_current))
const candidates = computed(() => {
  const inGroup = new Set((d.value.memberships || []).map((m) => m.member_id))
  return (d.value.unitMembers || []).filter((m) => !inGroup.has(m.id) && (!q.value || fullName(m).toLowerCase().includes(q.value.toLowerCase()))).slice(0, 50)
})
const memberList = computed(() => (d.value.members || []).filter((x) => x.member).sort((a, b) => fullName(a.member).localeCompare(fullName(b.member))))

async function join() {
  if (!addMember.value) return
  await save('group_members', { group_id: d.value.g.id, member_id: addMember.value, joined_on: new Date().toISOString().slice(0, 10), status: 'active' })
  addMember.value = ''
}
async function leave(gm) { if (confirm('Remove this member from the group?')) await remove('group_members', gm.id) }
async function endTerm(p) { await save('leadership_positions', { id: p.id, is_current: false, end_date: new Date().toISOString().slice(0, 10) }) }
</script>

<template>
  <div v-if="d.g" class="space-y-4">
    <RouterLink to="/groups" class="text-sm text-brand-700 hover:underline">← Groups & SCCs</RouterLink>
    <div class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ type === 'scc' ? 'Small Christian Community' : d.g.category || 'Group' }} · {{ org.name(d.g.unit_id) }}</p>
          <h1 class="text-xl font-semibold">{{ d.g.name }} <PendingDot :record="d.g" /></h1>
          <p class="text-sm text-slate-500">{{ d.g.meeting_schedule || (d.g.meeting_day ? `Meets ${d.g.meeting_day} · ${d.g.meeting_place || ''}` : '') }}</p>
          <p v-if="d.g.description" class="mt-1 text-sm text-slate-600">{{ d.g.description }}</p>
        </div>
        <button v-if="canManage" class="btn-secondary" @click="modal = { entity: type === 'scc' ? 'sccs' : 'groups', record: d.g, title: 'Edit' }">Edit</button>
      </div>

      <!-- Management structure -->
      <div class="mt-5 grid gap-3 sm:grid-cols-3">
        <div v-for="role in ['moderator', 'secretary', 'treasurer']" :key="role" class="rounded-lg bg-slate-50 p-3">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ titleCase(role) }}</p>
          <template v-if="current.find((p) => p.role === role)">
            <p class="font-medium text-slate-900">{{ fullName(d.officialMembers[current.find((p) => p.role === role).member_id]) }}</p>
            <p class="text-xs text-slate-500">since {{ date(current.find((p) => p.role === role).start_date) }}
              <button v-if="canManage" class="ml-2 text-rose-600 hover:underline" @click="endTerm(current.find((p) => p.role === role))">End term</button></p>
          </template>
          <button v-else-if="canManage" class="mt-1 text-sm text-brand-700 hover:underline" @click="modal = { entity: 'leadership_positions', fixed: { owner_type: type, owner_id: d.g.id, role }, title: `Appoint ${titleCase(role)}` }">+ Appoint</button>
          <p v-else class="text-sm text-slate-400">Vacant</p>
        </div>
      </div>
      <p v-if="current.filter((p) => !['moderator', 'secretary', 'treasurer'].includes(p.role)).length" class="mt-2 text-sm text-slate-600">
        Also: <span v-for="p in current.filter((p) => !['moderator', 'secretary', 'treasurer'].includes(p.role))" :key="p.id">{{ titleCase(p.role) }} – {{ fullName(d.officialMembers[p.member_id]) }}; </span></p>
    </div>

    <div class="flex gap-6 overflow-x-auto border-b border-slate-200">
      <button :class="['tab', tab === 'members' && 'tab-active']" @click="tab = 'members'">Members ({{ memberList.length }})</button>
      <button v-if="canFinanceRead" :class="['tab', tab === 'finance' && 'tab-active']" @click="tab = 'finance'">Finances</button>
      <button :class="['tab', tab === 'projects' && 'tab-active']" @click="tab = 'projects'">Projects ({{ d.projects.length }})</button>
      <button v-if="type === 'group'" :class="['tab', tab === 'news' && 'tab-active']" @click="tab = 'news'">Notices & events</button>
      <button v-if="past.length" :class="['tab', tab === 'history' && 'tab-active']" @click="tab = 'history'">Past officials</button>
    </div>

    <div v-if="tab === 'members'" class="card p-4">
      <div v-if="type === 'group' && canManage" class="mb-4 flex flex-wrap gap-2">
        <input v-model="q" class="input max-w-[14rem]" placeholder="Find member…" />
        <select v-model="addMember" class="input max-w-xs"><option value="">Select member to add…</option><option v-for="m in candidates" :key="m.id" :value="m.id">{{ fullName(m) }} · {{ org.name(m.unit_id) }}</option></select>
        <button class="btn-primary" :disabled="!addMember" @click="join">Add to group</button>
      </div>
      <p v-if="type === 'scc'" class="mb-3 text-sm text-slate-500">SCC membership is set on each member's or family's record.</p>
      <ul class="divide-y divide-slate-100 text-sm">
        <li v-for="x in memberList" :key="x.id" class="flex items-center justify-between py-2">
          <div><RouterLink :to="`/members/${x.member.id}`" class="font-medium text-slate-800 hover:text-brand-700">{{ fullName(x.member) }}</RouterLink>
            <span class="ml-2 text-xs text-slate-500">{{ org.name(x.member.unit_id) }}{{ x.joined_on ? ' · joined ' + date(x.joined_on) : '' }}</span> <PendingDot :record="x" /></div>
          <button v-if="type === 'group' && canManage" class="btn-ghost btn-sm text-rose-600" @click="leave(x)">Remove</button>
        </li>
      </ul>
      <EmptyState v-if="!memberList.length" title="No members yet" />
    </div>

    <div v-if="tab === 'finance'" class="space-y-4">
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="card p-4"><p class="text-xs text-slate-500">Balance</p><p class="text-lg font-semibold tabular-nums">{{ money(Object.values(bal).reduce((a, b) => a + b, 0)) }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Income YTD</p><p class="text-lg font-semibold tabular-nums">{{ money(ytd.income) }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Expense YTD</p><p class="text-lg font-semibold tabular-nums">{{ money(ytd.expense) }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Accounts</p><p class="text-lg font-semibold">{{ d.accounts.length }}</p></div>
      </div>
      <div class="card p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Accounts</h2>
          <div v-if="canFinanceWrite" class="flex gap-2">
            <button class="btn-secondary btn-sm" @click="modal = { entity: 'accounts', fixed: { owner_type: type, owner_id: d.g.id }, title: 'New account' }">+ Account</button>
            <button v-if="d.accounts.length" class="btn-primary btn-sm" @click="modal = { entity: 'transactions', fixed: d.accounts.length === 1 ? { account_id: d.accounts[0].id } : {}, record: { type: 'income', txn_date: new Date().toISOString().slice(0, 10), payment_method: 'cash' }, title: 'Record transaction' }">+ Transaction</button>
          </div></div>
        <ul class="divide-y divide-slate-100 text-sm"><li v-for="a in d.accounts" :key="a.id" class="flex justify-between py-2"><RouterLink :to="`/finance/accounts/${a.id}`" class="text-brand-700 hover:underline">{{ a.name }}</RouterLink><span class="tabular-nums font-medium">{{ money(bal[a.id]) }}</span></li></ul>
      </div>
      <div class="card overflow-x-auto">
        <table class="table-base"><thead><tr><th>Date</th><th>Description</th><th class="text-right">In</th><th class="text-right">Out</th></tr></thead>
          <tbody class="divide-y divide-slate-100"><tr v-for="t in [...d.txns].sort((a, b) => b.txn_date.localeCompare(a.txn_date)).slice(0, 30)" :key="t.id">
            <td>{{ date(t.txn_date) }}</td><td>{{ t.description || '—' }} <PendingDot :record="t" /></td>
            <td class="text-right tabular-nums">{{ t.type.endsWith('in') || t.type === 'income' ? money(t.amount) : '' }}</td><td class="text-right tabular-nums">{{ t.type === 'expense' || t.type === 'transfer_out' ? money(t.amount) : '' }}</td></tr></tbody></table>
      </div>
    </div>

    <div v-if="tab === 'projects'" class="space-y-3">
      <button v-if="canManage || canFinanceWrite" class="btn-primary" @click="modal = { entity: 'projects', fixed: { owner_type: type, owner_id: d.g.id }, title: 'New project' }">+ Project</button>
      <RouterLink v-for="p in d.projects" :key="p.id" :to="`/projects/${p.id}`" class="card block p-4 hover:ring-brand-200"><p class="font-medium">{{ p.name }}</p><p class="text-sm capitalize text-slate-500">{{ p.status.replace('_', ' ') }} · {{ p.progress }}% complete</p></RouterLink>
      <EmptyState v-if="!d.projects.length" title="No projects yet" />
    </div>

    <div v-if="tab === 'news'" class="space-y-3">
      <div v-if="canManage" class="flex gap-2"><button class="btn-secondary" @click="modal = { entity: 'announcements', fixed: { group_id: d.g.id, unit_id: d.g.unit_id }, title: 'Group notice' }">+ Notice</button>
        <button class="btn-secondary" @click="modal = { entity: 'events', fixed: { group_id: d.g.id, unit_id: d.g.unit_id }, title: 'Group event' }">+ Event</button></div>
      <div v-for="a in d.announcements" :key="a.id" class="card p-4"><p class="font-medium">{{ a.title }}</p><p class="whitespace-pre-line text-sm text-slate-600">{{ a.body }}</p></div>
      <div v-for="e in d.events" :key="e.id" class="card p-4"><p class="font-medium">{{ e.title }}</p><p class="text-sm text-slate-500">{{ dateTime(e.starts_at) }} · {{ e.location }} {{ e.recurrence !== 'none' ? '· repeats ' + e.recurrence : '' }}</p></div>
    </div>

    <div v-if="tab === 'history'" class="card p-4 text-sm">
      <ul class="divide-y divide-slate-100"><li v-for="p in past" :key="p.id" class="py-2">{{ titleCase(p.role) }} · {{ fullName(d.officialMembers[p.member_id]) }} <span class="text-slate-500">({{ date(p.start_date) }} – {{ date(p.end_date) }})</span></li></ul>
    </div>

    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" @close="modal = null" />
  </div>
  <p v-else-if="d.g === null" class="text-slate-500">Not found on this device.</p>
</template>
