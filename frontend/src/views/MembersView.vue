<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import EmptyState from '../components/EmptyState.vue'
import FormModal from '../components/FormModal.vue'
import PendingDot from '../components/PendingDot.vue'
import { db } from '../lib/db'
import { age, fullName, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const tab = ref(route.query.tab || 'individuals')
watch(tab, (t) => router.replace({ query: { tab: t } }))
const q = ref('')
const filters = ref({ gender: '', status: 'active', scc: '', sacrament: '' })
const limit = ref(50)
const modal = ref(null)

const data = useLive(async () => {
  const ids = org.scopeIds
  const [members, families, sccs] = await Promise.all([
    db.members.where('unit_id').anyOf(ids).toArray(), db.families.where('unit_id').anyOf(ids).toArray(), db.sccs.where('unit_id').anyOf(ids).toArray(),
  ])
  return { members, families, sccs }
}, [() => org.scopeIds], { members: [], families: [], sccs: [] })

const sccById = computed(() => Object.fromEntries(data.value.sccs.map((s) => [s.id, s])))
const famById = computed(() => Object.fromEntries(data.value.families.map((f) => [f.id, f])))
const term = computed(() => q.value.trim().toLowerCase())

const members = computed(() => data.value.members
  .filter((m) => !term.value || [fullName(m), m.member_no, m.phone, m.baptismal_name].join(' ').toLowerCase().includes(term.value))
  .filter((m) => !filters.value.gender || m.gender === filters.value.gender)
  .filter((m) => !filters.value.status || (m.status || 'active') === filters.value.status)
  .filter((m) => !filters.value.scc || m.scc_id === filters.value.scc)
  .filter((m) => !filters.value.sacrament || (filters.value.sacrament.startsWith('no_') ? !m[filters.value.sacrament.slice(3)] : !!m[filters.value.sacrament]))
  .sort((a, b) => fullName(a).localeCompare(fullName(b))))

const families = computed(() => data.value.families
  .filter((f) => !term.value || f.name.toLowerCase().includes(term.value))
  .map((f) => ({ ...f, size: data.value.members.filter((m) => m.family_id === f.id).length }))
  .sort((a, b) => a.name.localeCompare(b.name)))

const sccs = computed(() => data.value.sccs
  .filter((s) => !term.value || s.name.toLowerCase().includes(term.value))
  .map((s) => ({ ...s, families: data.value.families.filter((f) => f.scc_id === s.id).length, members: data.value.members.filter((m) => m.scc_id === s.id).length }))
  .sort((a, b) => a.name.localeCompare(b.name)))

const canWrite = computed(() => auth.canOnUnit('members.write', org.scope?.id) || org.scopeIds.some((id) => auth.canOnUnit('members.write', id)))

function exportCsv() {
  const cols = ['member_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'phone', 'email', 'status', 'baptism_date', 'first_communion_date', 'confirmation_date']
  const rows = members.value.map((m) => [...cols.map((c) => m[c] ?? ''), famById.value[m.family_id]?.name || '', sccById.value[m.scc_id]?.name || '', org.name(m.unit_id)])
  const csv = [[...cols, 'family', 'scc', 'church'], ...rows].map((r) => r.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(',')).join('\n')
  const a = document.createElement('a')
  a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }))
  a.download = `members-${org.scope?.code || 'export'}.csv`
  a.click()
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Membership</h1><p class="text-sm text-slate-500">{{ data.members.length }} individuals · {{ data.families.length }} families · {{ data.sccs.length }} SCCs in {{ org.scope?.name }}</p></div>
      <div v-if="canWrite" class="flex gap-2">
        <button class="btn-secondary" @click="exportCsv">Export CSV</button>
        <button v-if="tab === 'individuals'" class="btn-primary" @click="modal = { entity: 'members', title: 'Register member' }">+ Member</button>
        <button v-if="tab === 'families'" class="btn-primary" @click="modal = { entity: 'families', title: 'Add family' }">+ Family</button>
        <button v-if="tab === 'sccs'" class="btn-primary" @click="modal = { entity: 'sccs', title: 'Add Small Christian Community' }">+ SCC</button>
      </div>
    </div>

    <div class="flex gap-6 border-b border-slate-200">
      <button v-for="[k, l] in [['individuals', 'Individuals'], ['families', 'Families'], ['sccs', 'Small Christian Communities']]" :key="k" :class="['tab', tab === k && 'tab-active']" @click="tab = k">{{ l }}</button>
    </div>

    <div class="flex flex-wrap gap-2">
      <input v-model="q" class="input max-w-xs" placeholder="Search name, number, phone…" />
      <template v-if="tab === 'individuals'">
        <select v-model="filters.gender" class="input w-auto"><option value="">All genders</option><option value="male">Male</option><option value="female">Female</option></select>
        <select v-model="filters.status" class="input w-auto"><option value="">Any status</option><option v-for="s in ['active', 'inactive', 'transferred', 'deceased']" :key="s" :value="s">{{ titleCase(s) }}</option></select>
        <select v-model="filters.scc" class="input w-auto"><option value="">All SCCs</option><option v-for="s in data.sccs" :key="s.id" :value="s.id">{{ s.name }}</option></select>
        <select v-model="filters.sacrament" class="input w-auto"><option value="">Any sacraments</option><option value="no_baptism_date">Not baptised</option><option value="no_first_communion_date">No First Communion</option><option value="no_confirmation_date">Not confirmed</option><option value="confirmation_date">Confirmed</option></select>
      </template>
    </div>

    <div v-if="tab === 'individuals'" class="card overflow-x-auto">
      <table class="table-base">
        <thead><tr><th>Name</th><th>No.</th><th class="hidden md:table-cell">Family</th><th class="hidden md:table-cell">SCC</th><th class="hidden lg:table-cell">Church</th><th>Age</th><th class="hidden sm:table-cell">Phone</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="m in members.slice(0, limit)" :key="m.id" class="cursor-pointer hover:bg-slate-50" @click="router.push(`/members/${m.id}`)">
            <td class="font-medium text-slate-900">{{ fullName(m) }} <PendingDot :record="m" /></td>
            <td class="text-xs text-slate-500">{{ m.member_no || '—' }}</td>
            <td class="hidden md:table-cell">{{ famById[m.family_id]?.name || '—' }}</td>
            <td class="hidden md:table-cell">{{ sccById[m.scc_id]?.name || '—' }}</td>
            <td class="hidden lg:table-cell">{{ org.name(m.unit_id) }}</td>
            <td>{{ age(m.date_of_birth) ?? '—' }}</td>
            <td class="hidden sm:table-cell">{{ m.phone || '—' }}</td>
          </tr>
        </tbody>
      </table>
      <EmptyState v-if="!members.length" title="No members match" class="m-4" />
      <div v-if="members.length > limit" class="p-3 text-center"><button class="btn-secondary" @click="limit += 100">Show more ({{ members.length - limit }} remaining)</button></div>
    </div>

    <div v-if="tab === 'families'" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <RouterLink v-for="f in families" :key="f.id" :to="`/families/${f.id}`" class="card p-4 hover:ring-brand-200">
        <p class="font-medium text-slate-900">{{ f.name }} <PendingDot :record="f" /></p>
        <p class="text-sm text-slate-500">{{ f.size }} members · {{ sccById[f.scc_id]?.name || 'No SCC' }}</p>
        <p class="text-xs text-slate-400">{{ org.name(f.unit_id) }}</p>
      </RouterLink>
    </div>

    <div v-if="tab === 'sccs'" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <RouterLink v-for="s in sccs" :key="s.id" :to="`/groups/scc/${s.id}`" class="card p-4 hover:ring-brand-200">
        <p class="font-medium text-slate-900">{{ s.name }}</p>
        <p class="text-sm text-slate-500">{{ s.families }} families · {{ s.members }} members</p>
        <p class="text-xs text-slate-400">{{ org.name(s.unit_id) }} · meets {{ s.meeting_day || '—' }}</p>
      </RouterLink>
    </div>

    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" size="xl" @close="modal = null" @saved="(r) => modal?.entity === 'members' && router.push(`/members/${r.id}`)" />
  </div>
</template>
