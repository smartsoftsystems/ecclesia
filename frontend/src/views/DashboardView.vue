<script setup>
import { computed } from 'vue'
import EmptyState from '../components/EmptyState.vue'
import HBarList from '../components/HBarList.vue'
import IncomeExpenseChart from '../components/IncomeExpenseChart.vue'
import ProgressBar from '../components/ProgressBar.vue'
import StatCard from '../components/StatCard.vue'
import { db } from '../lib/db'
import { balances, monthly, totals, yearStart } from '../lib/finance'
import { date, dateTime, money, num, today } from '../lib/format'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const auth = useAuthStore()
const org = useOrgStore()

const data = useLive(async () => {
  const ids = org.scopeIds
  const inScope = (r) => ids.includes(r.unit_id)
  const visible = (r) => !r.unit_id || ids.includes(r.unit_id) || org.trail(org.scope?.id).some((u) => u.id === r.unit_id)
  const [members, families, sccs, groups, accounts, txns, projects, budget, contributions, campaigns, funding, events, announcements, bookings, todayReading] = await Promise.all([
    db.members.where('unit_id').anyOf(ids).toArray(), db.families.where('unit_id').anyOf(ids).count(), db.sccs.where('unit_id').anyOf(ids).count(),
    db.groups.toArray(), db.accounts.where('unit_id').anyOf(ids).toArray(), db.transactions.where('unit_id').anyOf(ids).toArray(),
    db.projects.toArray(), db.project_budget_items.toArray(), db.contributions.toArray(), db.campaigns.toArray(), db.project_funding_sources.toArray(),
    db.events.where('starts_at').aboveOrEqual(today()).toArray(), db.announcements.toArray(), db.bookings.toArray(), db.liturgical_days.where('date').equals(today()).first(),
  ])
  return { members, families, sccs, groups: groups.filter(inScope), accounts, txns, projects: projects.filter(visible), budget, contributions, campaigns, funding,
    events: events.filter(visible).sort((a, b) => a.starts_at.localeCompare(b.starts_at)), announcements: announcements.filter(visible), bookings, todayReading }
}, [() => org.scopeIds], null)

const d = computed(() => data.value)
const canFinance = computed(() => auth.canOnUnit('finance.read', org.scope?.id))
const activeMembers = computed(() => d.value?.members.filter((m) => m.status !== 'deceased' && m.status !== 'inactive') || [])
const subUnits = computed(() => {
  const s = org.scope
  if (!s) return []
  const counts = {}
  org.descendants(s.id).filter((u) => u.id !== s.id).forEach((u) => { counts[u.level] = (counts[u.level] || 0) + 1 })
  return Object.entries(counts).map(([lvl, n]) => ({ label: org.levelLabel(+lvl), n }))
})
const ytd = computed(() => d.value ? totals(d.value.txns, { from: yearStart() }) : null)
const cash = computed(() => d.value ? Object.values(balances(d.value.accounts, d.value.txns)).reduce((a, b) => a + b, 0) : 0)
const trend = computed(() => d.value ? monthly(d.value.txns, 6) : [])
const byChild = computed(() => {
  if (!d.value || !org.scope) return []
  const own = { label: `${org.scope.name} (own books)`, value: totals(d.value.txns.filter((t) => t.unit_id === org.scope.id), { from: yearStart() }).income }
  const kids = org.children(org.scope.id).map((c) => {
    const ids = new Set(org.descendants(c.id).map((u) => u.id))
    return { label: c.name, value: totals(d.value.txns.filter((t) => ids.has(t.unit_id)), { from: yearStart() }).income }
  }).sort((a, b) => b.value - a.value)
  return own.value ? [own, ...kids] : kids
})
const projectRows = computed(() => (d.value?.projects || []).filter((p) => !['completed', 'cancelled'].includes(p.status)).map((p) => {
  const budget = d.value.budget.filter((b) => b.project_id === p.id).reduce((s, b) => s + b.quantity * b.unit_cost, 0) || Number(p.budget_amount)
  const camps = new Set(d.value.campaigns.filter((c) => c.project_id === p.id).map((c) => c.id))
  const raised = d.value.contributions.filter((c) => camps.has(c.campaign_id)).reduce((s, c) => s + Number(c.amount), 0)
    + d.value.funding.filter((f) => f.project_id === p.id).reduce((s, f) => s + Number(f.amount_received), 0)
  return { ...p, budget, raised }
}))
const pendingBookings = computed(() => (d.value?.bookings || []).filter((b) => b.status === 'pending' && org.inScope(b.unit_id)).length)
const myBookings = computed(() => (d.value?.bookings || []).filter((b) => b.requested_by === auth.user?.id).sort((a, b) => (b.created_at || '').localeCompare(a.created_at || '')).slice(0, 5))
const news = computed(() => (d.value?.announcements || []).filter((a) => !a.expires_at || a.expires_at > new Date().toISOString())
  .sort((a, b) => (b.is_pinned - a.is_pinned) || (b.publish_at || b.created_at || '').localeCompare(a.publish_at || a.created_at || '')).slice(0, 4))
// Funding figures only for users who can see the project's books (faithful see progress only).
const seesMoney = (p) => auth.canRead('projects', p.unit_id, ['group', 'scc'].includes(p.owner_type) ? `${p.owner_type}:${p.owner_id}` : null)
const plural = (w) => {
  const word = w.replace(/ \/ .*/, '')
  if (/y$/.test(word)) return word.slice(0, -1) + 'ies'
  if (/(ch|sh|s|x)$/.test(word)) return word + 'es'
  return word + 's'
}
const COLORS = { green: '#16a34a', violet: '#7c3aed', white: '#e2e8f0', red: '#dc2626', rose: '#f472b6', black: '#1e293b', gold: '#d97706' }
</script>

<template>
  <div v-if="d" class="space-y-6">
    <div>
      <h1 class="page-title">{{ auth.isFaithfulOnly ? `Peace be with you, ${auth.user?.name.split(' ')[0]}` : org.scope?.name }}</h1>
      <p class="text-sm text-slate-500">{{ auth.isFaithfulOnly ? date(new Date(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : `${org.levelLabel(org.scope?.level)} overview · everything below this level` }}</p>
    </div>

    <!-- Today's liturgy -->
    <RouterLink v-if="d.todayReading" to="/pastoral" class="card flex items-start gap-4 p-4 hover:ring-brand-200">
      <span class="mt-1 h-10 w-1.5 shrink-0 rounded-full ring-1 ring-slate-300" :style="{ background: COLORS[d.todayReading.color] }" />
      <div class="min-w-0">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Today · {{ d.todayReading.season }} · Year {{ d.todayReading.sunday_cycle }}</p>
        <p class="font-semibold text-slate-900">{{ d.todayReading.celebration }}</p>
        <p v-if="d.todayReading.gospel" class="text-sm text-slate-600">{{ [d.todayReading.first_reading, d.todayReading.responsorial_psalm, d.todayReading.second_reading, d.todayReading.gospel].filter(Boolean).join(' · ') }}</p>
        <p v-if="d.todayReading.reflection" class="mt-1 line-clamp-2 text-sm italic text-slate-500">{{ d.todayReading.reflection }}</p>
      </div>
    </RouterLink>

    <template v-if="!auth.isFaithfulOnly">
      <div class="grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-6">
        <StatCard v-for="s in subUnits" :key="s.label" :label="s.n === 1 ? s.label : plural(s.label)" :value="s.n" to="/structure" />
        <StatCard v-if="auth.canOnUnit('members.read', org.scope?.id)" label="Members" :value="num(activeMembers.length)" :hint="`${num(d.families)} families`" to="/members" />
        <StatCard v-if="auth.canOnUnit('members.read', org.scope?.id)" label="SCCs" :value="d.sccs" to="/groups" />
        <StatCard label="Groups" :value="d.groups.length" to="/groups" />
        <StatCard label="Pending bookings" :value="pendingBookings" to="/bookings" />
      </div>

      <div v-if="canFinance" class="grid gap-4 lg:grid-cols-3">
        <div class="card p-5 lg:col-span-2">
          <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold">Income vs expense · last 6 months</h2>
            <RouterLink to="/finance" class="text-sm text-brand-700 hover:underline">Finance →</RouterLink>
          </div>
          <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div><p class="text-xs text-slate-500">Income (YTD)</p><p class="font-semibold tabular-nums">{{ money(ytd.income) }}</p></div>
            <div><p class="text-xs text-slate-500">Expense (YTD)</p><p class="font-semibold tabular-nums">{{ money(ytd.expense) }}</p></div>
            <div><p class="text-xs text-slate-500">Net (YTD)</p><p :class="['font-semibold tabular-nums', ytd.net < 0 && 'text-rose-700']">{{ money(ytd.net) }}</p></div>
            <div><p class="text-xs text-slate-500">Cash & bank</p><p class="font-semibold tabular-nums">{{ money(cash) }}</p></div>
          </div>
          <IncomeExpenseChart :rows="trend" />
        </div>
        <div class="card p-5">
          <h2 class="mb-1 font-semibold">Income by {{ org.levelLabel((org.scope?.level || 0) + 1).toLowerCase() }} (YTD)</h2>
          <p class="mb-4 text-xs text-slate-500">Includes groups & SCCs within each</p>
          <HBarList v-if="byChild.length" :rows="byChild" :format="(v) => money(v)" />
          <p v-else class="text-sm text-slate-500">No sub-units below this level.</p>
        </div>
      </div>
    </template>

    <div class="grid gap-4 lg:grid-cols-3">
      <div class="card p-5 lg:col-span-2">
        <div class="mb-3 flex items-baseline justify-between"><h2 class="font-semibold">Active projects</h2><RouterLink to="/projects" class="text-sm text-brand-700 hover:underline">All projects →</RouterLink></div>
        <EmptyState v-if="!projectRows.length" title="No active projects" />
        <ul class="divide-y divide-slate-100">
          <li v-for="p in projectRows.slice(0, 5)" :key="p.id" class="py-3">
            <RouterLink :to="`/projects/${p.id}`" class="font-medium text-slate-900 hover:text-brand-700">{{ p.name }}</RouterLink>
            <p class="mb-2 text-xs text-slate-500">{{ org.name(p.unit_id) }} · {{ p.status.replace('_', ' ') }}<template v-if="seesMoney(p)"> · {{ money(p.raised) }} of {{ money(p.budget) }}</template></p>
            <div class="grid gap-3 sm:grid-cols-2"><ProgressBar v-if="seesMoney(p)" label="Funded" :value="p.raised" :max="p.budget" /><ProgressBar label="Complete" :value="p.progress" /></div>
          </li>
        </ul>
      </div>
      <div class="space-y-4">
        <div v-if="auth.isFaithfulOnly" class="card p-5">
          <div class="mb-2 flex items-baseline justify-between"><h2 class="font-semibold">My bookings</h2><RouterLink to="/bookings" class="text-sm text-brand-700 hover:underline">Book a service →</RouterLink></div>
          <p v-if="!myBookings.length" class="text-sm text-slate-500">You have no bookings yet.</p>
          <ul class="space-y-2 text-sm"><li v-for="b in myBookings" :key="b.id" class="flex justify-between"><span>{{ b.booking_no || 'New request' }} · {{ date(b.preferred_date) }}</span><span class="badge bg-slate-100 capitalize">{{ b.status }}</span></li></ul>
        </div>
        <div class="card p-5">
          <div class="mb-2 flex items-baseline justify-between"><h2 class="font-semibold">Upcoming events</h2><RouterLink to="/communications" class="text-sm text-brand-700 hover:underline">All →</RouterLink></div>
          <ul class="space-y-2.5 text-sm">
            <li v-for="e in d.events.slice(0, 5)" :key="e.id"><p class="font-medium text-slate-800">{{ e.title }}</p><p class="text-xs text-slate-500">{{ dateTime(e.starts_at) }} · {{ e.location || org.name(e.unit_id) }}</p></li>
            <li v-if="!d.events.length" class="text-slate-500">No upcoming events.</li>
          </ul>
        </div>
        <div class="card p-5">
          <h2 class="mb-2 font-semibold">Announcements</h2>
          <ul class="space-y-3 text-sm">
            <li v-for="a in news" :key="a.id"><p class="font-medium text-slate-800"><span v-if="a.is_pinned">📌 </span>{{ a.title }}</p><p class="line-clamp-2 text-slate-500">{{ a.body }}</p></li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</template>
