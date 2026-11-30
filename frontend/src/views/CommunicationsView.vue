<script setup>
import { computed, ref } from 'vue'
import EmptyState from '../components/EmptyState.vue'
import FormModal from '../components/FormModal.vue'
import PendingDot from '../components/PendingDot.vue'
import { db } from '../lib/db'
import { date, dateTime, isoDate, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { remove } from '../lib/repo'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const tab = ref('announcements')
const modal = ref(null)
const category = ref('')
const month = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1))

const d = useLive(async () => {
  // Visible = this scope + everything above it (diocesan notices reach every church).
  const visible = new Set([...org.scopeIds, ...org.trail(org.scope?.id || auth.user?.home_unit_id).map((u) => u.id)])
  const [ann, ev, groups] = await Promise.all([db.announcements.toArray(), db.events.toArray(), db.groups.toArray()])
  const mine = (r) => visible.has(r.unit_id) || (r.group_id && auth.officialRefs.includes(`group:${r.group_id}`))
  return { ann: ann.filter(mine), ev: ev.filter(mine), groups: Object.fromEntries(groups.map((g) => [g.id, g.name])) }
}, [() => org.scopeIds], { ann: [], ev: [], groups: {} })

const now = new Date().toISOString()
const announcements = computed(() => d.value.ann
  .filter((a) => !category.value || a.category === category.value)
  .filter((a) => auth.canWrite('announcements', a.unit_id) || ((!a.publish_at || a.publish_at <= now) && (!a.expires_at || a.expires_at >= now)))
  .sort((a, b) => (b.is_pinned ? 1 : 0) - (a.is_pinned ? 1 : 0) || (b.publish_at || b.created_at || '').localeCompare(a.publish_at || a.created_at || '')))

// Expand recurring events into the visible month.
const monthEvents = computed(() => {
  const start = month.value
  const end = new Date(start.getFullYear(), start.getMonth() + 1, 1)
  const out = []
  for (const e of d.value.ev) {
    const s = new Date(e.starts_at)
    const push = (dt) => { if (dt >= start && dt < end) out.push({ ...e, occurs: dt }) }
    if (e.recurrence === 'weekly') for (let dt = new Date(s); dt < end; dt.setDate(dt.getDate() + 7)) push(new Date(dt))
    else if (e.recurrence === 'monthly') for (let dt = new Date(s); dt < end; dt.setMonth(dt.getMonth() + 1)) push(new Date(dt))
    else push(s)
  }
  return out.sort((a, b) => a.occurs - b.occurs)
})
const grid = computed(() => {
  const first = month.value
  const offset = (first.getDay() + 6) % 7 // Monday first
  const days = []
  for (let i = -offset; i < 42 - offset; i++) days.push(new Date(first.getFullYear(), first.getMonth(), 1 + i))
  return days
})
const eventsOn = (day) => monthEvents.value.filter((e) => isoDate(e.occurs) === isoDate(day))
const shift = (n) => { month.value = new Date(month.value.getFullYear(), month.value.getMonth() + n, 1) }
const canPost = computed(() => auth.canAnywhere('communications.write'))
const TYPE_TONE = { mass: 'bg-violet-100 text-violet-800', meeting: 'bg-sky-100 text-sky-800', sacrament: 'bg-amber-100 text-amber-800', fundraiser: 'bg-emerald-100 text-emerald-800' }
async function del(entity, id) { if (confirm('Delete?')) await remove(entity, id) }
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Announcements, Activities & Events</h1><p class="text-sm text-slate-500">Notices from {{ org.scope?.name }} and the levels above it</p></div>
      <div v-if="canPost" class="flex gap-2">
        <button class="btn-secondary" @click="modal = { entity: 'events', title: 'New event / activity' }">+ Event</button>
        <button class="btn-primary" @click="modal = { entity: 'announcements', title: 'New announcement' }">+ Announcement</button>
      </div>
    </div>
    <div class="flex gap-6 border-b border-slate-200">
      <button v-for="[k, l] in [['announcements', 'Announcements'], ['calendar', 'Calendar'], ['upcoming', 'Upcoming']]" :key="k" :class="['tab', tab === k && 'tab-active']" @click="tab = k">{{ l }}</button>
    </div>

    <template v-if="tab === 'announcements'">
      <select v-model="category" class="input w-auto"><option value="">All categories</option><option v-for="c in ['general', 'liturgy', 'notice', 'obituary', 'wedding_banns', 'youth', 'finance']" :key="c" :value="c">{{ titleCase(c) }}</option></select>
      <div class="space-y-3">
        <article v-for="a in announcements" :key="a.id" :class="['card p-5', a.is_pinned && 'ring-2 ring-gold-400']">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div><p class="text-xs text-slate-500"><span class="badge mr-1 bg-brand-50 text-brand-800">{{ titleCase(a.category) }}</span>{{ a.group_id ? d.groups[a.group_id] : org.name(a.unit_id) }} · {{ date(a.publish_at || a.created_at) }}</p>
              <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ a.is_pinned ? '📌 ' : '' }}{{ a.title }} <PendingDot :record="a" /></h2></div>
            <div v-if="auth.canWrite('announcements', a.unit_id, a.group_id ? `group:${a.group_id}` : null)" class="flex gap-1">
              <button class="btn-ghost btn-sm" @click="modal = { entity: 'announcements', record: a, title: 'Edit announcement' }">Edit</button><button class="btn-ghost btn-sm text-rose-600" @click="del('announcements', a.id)">Delete</button></div>
          </div>
          <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ a.body }}</p>
          <p v-if="a.author_name" class="mt-2 text-xs italic text-slate-500">— {{ a.author_name }}</p>
        </article>
        <EmptyState v-if="!announcements.length" title="No announcements" />
      </div>
    </template>

    <div v-if="tab === 'calendar'" class="card p-4">
      <div class="mb-3 flex items-center justify-between">
        <button class="btn-ghost" @click="shift(-1)">‹</button>
        <h2 class="font-semibold">{{ month.toLocaleDateString(undefined, { month: 'long', year: 'numeric' }) }}</h2>
        <button class="btn-ghost" @click="shift(1)">›</button>
      </div>
      <div class="grid grid-cols-7 gap-px overflow-hidden rounded-lg bg-slate-200 text-xs">
        <div v-for="w in ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']" :key="w" class="bg-slate-50 p-1.5 text-center font-medium text-slate-500">{{ w }}</div>
        <div v-for="day in grid" :key="day.toISOString()" :class="['min-h-[4.5rem] bg-white p-1', day.getMonth() !== month.getMonth() && 'bg-slate-50 text-slate-400', isoDate(day) === isoDate(new Date()) && 'ring-2 ring-inset ring-brand-500']">
          <p class="font-medium">{{ day.getDate() }}</p>
          <p v-for="e in eventsOn(day)" :key="e.id + e.occurs" :class="['mt-0.5 truncate rounded px-1', TYPE_TONE[e.type] || 'bg-slate-100 text-slate-700']" :title="`${e.title} · ${e.location || ''}`">{{ e.title }}</p>
        </div>
      </div>
    </div>

    <div v-if="tab === 'upcoming'" class="space-y-2">
      <div v-for="e in d.ev.filter((e) => e.starts_at >= new Date().toISOString().slice(0, 10) || e.recurrence !== 'none').sort((a, b) => a.starts_at.localeCompare(b.starts_at))" :key="e.id" class="card flex flex-wrap items-center justify-between gap-3 p-4">
        <div class="flex items-center gap-4">
          <div class="w-14 rounded-lg bg-brand-50 py-1 text-center"><p class="text-xs uppercase text-brand-700">{{ new Date(e.starts_at).toLocaleDateString(undefined, { month: 'short' }) }}</p><p class="text-lg font-semibold text-brand-900">{{ new Date(e.starts_at).getDate() }}</p></div>
          <div><p class="font-medium">{{ e.title }} <span :class="['badge', TYPE_TONE[e.type] || 'bg-slate-100']">{{ e.type }}</span> <span v-if="e.status === 'cancelled'" class="badge bg-rose-100 text-rose-700">cancelled</span></p>
            <p class="text-sm text-slate-500">{{ dateTime(e.starts_at) }} · {{ e.location || '—' }} · {{ e.group_id ? d.groups[e.group_id] : org.name(e.unit_id) }}{{ e.recurrence !== 'none' ? ' · repeats ' + e.recurrence : '' }}</p></div>
        </div>
        <button v-if="auth.canWrite('events', e.unit_id, e.group_id ? `group:${e.group_id}` : null)" class="btn-ghost btn-sm" @click="modal = { entity: 'events', record: e, title: 'Edit event' }">Edit</button>
      </div>
    </div>
    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" @close="modal = null" />
  </div>
</template>
