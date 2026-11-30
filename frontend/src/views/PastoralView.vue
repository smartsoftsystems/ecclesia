<script setup>
import { computed, ref } from 'vue'
import FormModal from '../components/FormModal.vue'
import { api, errorMessage } from '../lib/api'
import { db } from '../lib/db'
import { date, isoDate, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { syncNow } from '../lib/sync'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const month = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1))
const selected = ref(isoDate(new Date()))
const modal = ref(null)
const msg = ref('')

const days = useLive(async () => {
  const from = isoDate(new Date(month.value.getFullYear(), month.value.getMonth(), -6))
  const to = isoDate(new Date(month.value.getFullYear(), month.value.getMonth() + 1, 7))
  const rows = await db.liturgical_days.where('date').between(from, to, true, true).toArray()
  // Local (diocese/parish) entries override the universal calendar.
  const byDate = {}
  const lineage = new Set(org.trail(org.scope?.id || auth.user?.home_unit_id).map((u) => u.id))
  for (const r of rows.sort((a, b) => (a.unit_id ? 1 : 0) - (b.unit_id ? 1 : 0))) {
    if (!r.unit_id || lineage.has(r.unit_id)) byDate[r.date] = r
  }
  return byDate
}, [month, () => org.scopeIds], {})

const day = computed(() => days.value[selected.value])
const grid = computed(() => {
  const first = month.value
  const offset = first.getDay() // Sunday first, as in the liturgical week
  return Array.from({ length: 42 }, (_, i) => new Date(first.getFullYear(), first.getMonth(), 1 - offset + i))
})
const COLORS = { green: '#16a34a', violet: '#7c3aed', white: '#ffffff', red: '#dc2626', rose: '#f472b6', black: '#1e293b', gold: '#d97706' }
const shift = (n) => { month.value = new Date(month.value.getFullYear(), month.value.getMonth() + n, 1) }
const canEdit = computed(() => auth.isSuperAdmin || auth.canAnywhere('pastoral.write'))
const readings = computed(() => day.value ? [
  ['First reading', day.value.first_reading], ['Responsorial psalm', day.value.responsorial_psalm], ['Second reading', day.value.second_reading],
  ['Gospel acclamation', day.value.gospel_acclamation], ['Gospel', day.value.gospel],
].filter(([, v]) => v) : [])

// Editing a universal day as a parish/diocese creates a local override for that unit.
function edit() {
  const d = day.value
  if (d.unit_id || auth.isSuperAdmin) return (modal.value = { record: d, fixed: {} })
  const unit = auth.access.assignments.find((a) => auth.canOnUnit('pastoral.write', a.unit_id))?.unit_id
  const { id, version, created_at, updated_at, ...copy } = d
  void id; void version; void created_at; void updated_at
  modal.value = { record: copy, fixed: { unit_id: unit } }
}
async function generate() {
  msg.value = ''
  try {
    const { data } = await api.post('/liturgy/generate', { year: month.value.getFullYear() })
    msg.value = `Generated ${data.created} days.`
    syncNow()
  } catch (e) { msg.value = errorMessage(e) }
}
function share() {
  const d = day.value
  const text = `${d.celebration} (${date(d.date)})\n${readings.value.map(([k, v]) => `${k}: ${v}`).join('\n')}${d.reflection ? '\n\n' + d.reflection : ''}`
  if (navigator.share) navigator.share({ title: d.celebration, text }).catch(() => {})
  else navigator.clipboard?.writeText(text).then(() => (msg.value = 'Copied to clipboard'))
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Pastoral · Liturgical Calendar & Readings</h1><p class="text-sm text-slate-500">Seasons, feasts and the Word of God for each day, available offline</p></div>
      <div v-if="auth.isSuperAdmin" class="flex items-center gap-2"><span class="text-sm text-slate-500">{{ msg }}</span><button class="btn-secondary" @click="generate">Generate {{ month.getFullYear() }} calendar</button></div>
    </div>

    <div class="grid gap-4 lg:grid-cols-5">
      <div class="card p-4 lg:col-span-3">
        <div class="mb-3 flex items-center justify-between"><button class="btn-ghost" @click="shift(-1)">‹</button>
          <h2 class="font-semibold">{{ month.toLocaleDateString(undefined, { month: 'long', year: 'numeric' }) }}</h2><button class="btn-ghost" @click="shift(1)">›</button></div>
        <div class="grid grid-cols-7 gap-1 text-xs">
          <div v-for="w in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="w" class="pb-1 text-center font-medium text-slate-500">{{ w }}</div>
          <button v-for="dt in grid" :key="dt.toISOString()" @click="selected = isoDate(dt)"
            :class="['flex min-h-[3.6rem] flex-col rounded-lg border p-1 text-left transition', dt.getMonth() !== month.getMonth() ? 'opacity-40' : '', selected === isoDate(dt) ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200 hover:border-slate-300']">
            <span class="flex items-center justify-between"><span :class="['font-medium', dt.getDay() === 0 && 'text-rose-700']">{{ dt.getDate() }}</span>
              <span v-if="days[isoDate(dt)]" class="h-2.5 w-2.5 rounded-full ring-1 ring-slate-300" :style="{ background: COLORS[days[isoDate(dt)].color] }" :title="days[isoDate(dt)].color" /></span>
            <span v-if="days[isoDate(dt)] && ['solemnity', 'feast', 'sunday'].includes(days[isoDate(dt)].rank)" class="mt-0.5 line-clamp-2 text-[10px] leading-tight text-slate-600">{{ days[isoDate(dt)].celebration }}</span>
          </button>
        </div>
        <p class="mt-3 text-xs text-slate-500">Dots show the liturgical colour of the day. Sundays in red numerals.</p>
      </div>

      <div class="card p-5 lg:col-span-2">
        <template v-if="day">
          <div class="flex items-start justify-between gap-2">
            <div>
              <p class="text-xs uppercase tracking-wide text-slate-500">{{ date(day.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</p>
              <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ day.celebration }}</h2>
              <p class="text-sm text-slate-500">{{ titleCase(day.season) }} · {{ titleCase(day.rank) }} · Year {{ day.sunday_cycle }} / {{ day.weekday_cycle }}</p>
            </div>
            <span class="mt-1 rounded-full px-2.5 py-1 text-xs font-medium capitalize ring-1 ring-slate-300" :style="{ background: COLORS[day.color], color: ['white', 'rose'].includes(day.color) ? '#334155' : '#fff' }">{{ day.color }}</span>
          </div>
          <dl v-if="readings.length" class="mt-4 space-y-2 text-sm">
            <div v-for="[k, v] in readings" :key="k"><dt class="text-xs font-medium uppercase tracking-wide text-brand-700">{{ k }}</dt><dd class="text-slate-800">{{ v }}</dd></div>
          </dl>
          <p v-else class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-500">Reading references for this day have not been entered yet.</p>
          <p v-if="day.readings_text" class="mt-4 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ day.readings_text }}</p>
          <div v-if="day.reflection" class="mt-4 rounded-lg bg-gold-400/10 p-4"><p class="text-xs font-medium uppercase tracking-wide text-gold-600">Reflection</p>
            <p class="mt-1 whitespace-pre-line text-sm italic leading-relaxed text-slate-700">{{ day.reflection }}</p><p v-if="day.reflection_author" class="mt-1 text-xs text-slate-500">— {{ day.reflection_author }}</p></div>
          <div class="mt-4 flex gap-2">
            <button class="btn-secondary btn-sm" @click="share">Share</button>
            <button v-if="canEdit" class="btn-secondary btn-sm" @click="edit">Edit readings & reflection</button>
          </div>
          <p class="mt-2 text-xs text-slate-500">{{ msg }}</p>
        </template>
        <p v-else class="text-sm text-slate-500">No calendar entry for this day on this device. {{ auth.isSuperAdmin ? 'Use "Generate calendar".' : '' }}</p>
      </div>
    </div>
    <FormModal :open="!!modal" title="Liturgical day" entity="liturgical_days" :record="modal?.record" :fixed="modal?.fixed" size="xl" @close="modal = null" />
  </div>
</template>
