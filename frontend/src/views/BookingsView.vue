<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue'
import EmptyState from '../components/EmptyState.vue'
import FormModal from '../components/FormModal.vue'
import Modal from '../components/Modal.vue'
import PendingDot from '../components/PendingDot.vue'
import { api } from '../lib/api'
import { db } from '../lib/db'
import { date, dateTime, money, today } from '../lib/format'
import { useLive } from '../lib/live'
import { save } from '../lib/repo'
import { syncState } from '../lib/sync'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const org = useOrgStore()
const auth = useAuthStore()
const isOffice = computed(() => auth.canAnywhere('bookings.write'))
const tab = ref(isOffice.value ? 'queue' : 'book')
const modal = ref(null)
const statusFilter = ref('pending')

const d = useLive(async () => {
  const [types, slots, bookings, members] = await Promise.all([db.service_types.toArray(), db.service_slots.where('date').aboveOrEqual(today()).toArray(), db.bookings.toArray(), auth.user?.member_id ? db.members.get(auth.user.member_id) : null])
  return { types: types.filter((t) => !t.deleted_at), slots, bookings, me: members }
}, [], { types: [], slots: [], bookings: [], me: null })

const typeById = computed(() => Object.fromEntries(d.value.types.map((t) => [t.id, t])))
// Parishes offering services that this user can see.
const offeringUnits = computed(() => [...new Set(d.value.types.filter((t) => t.is_active).map((t) => t.unit_id))].map((id) => org.byId[id]).filter(Boolean))
const homeParish = computed(() => {
  const trail = org.trail(auth.user?.home_unit_id || org.scope?.id).map((u) => u.id)
  return offeringUnits.value.find((u) => trail.includes(u.id))?.id || offeringUnits.value[0]?.id
})

// ---------------- Faithful: book a service ----------------
const form = reactive({ unit_id: null, service_type_id: null, slot_id: null, preferred_date: '', preferred_time: '', details: '', requester_name: '', phone: '', email: '' })
watch(homeParish, (v) => { if (!form.unit_id) form.unit_id = v }, { immediate: true })
watch(() => d.value.me, (m) => { if (m && !form.requester_name) Object.assign(form, { requester_name: `${m.first_name} ${m.last_name}`, phone: m.phone || '', email: m.email || '' }) }, { immediate: true })
watch(() => auth.user, (u) => { if (u && !form.requester_name) Object.assign(form, { requester_name: u.name, email: u.email || '', phone: u.phone || '' }) }, { immediate: true })
const selectedType = computed(() => typeById.value[form.service_type_id])
const formEl = ref(null)
// On phones the form sits below the service list: bring it into view.
watch(() => form.service_type_id, async (v) => { if (v) { await nextTick(); formEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }) } })
const remote = ref(null)
watch(() => [form.unit_id, form.service_type_id], async () => {
  remote.value = null
  form.slot_id = null
  if (!form.service_type_id || !selectedType.value?.requires_slot || !syncState.online) return
  try { remote.value = (await api.get('/bookings/availability', { params: { unit_id: form.unit_id, service_type_id: form.service_type_id } })).data } catch { remote.value = null }
})
const slots = computed(() => remote.value || d.value.slots.filter((s) => s.unit_id === form.unit_id && s.is_open && (!s.service_type_id || s.service_type_id === form.service_type_id)).sort((a, b) => (a.date + a.start_time).localeCompare(b.date + b.start_time)))
const minDate = computed(() => { const t = new Date(); t.setDate(t.getDate() + (selectedType.value?.lead_time_days || 0)); return t.toISOString().slice(0, 10) })
const submitted = ref(null)
const formError = ref('')
async function book() {
  formError.value = ''
  if (!form.service_type_id || !form.requester_name) return (formError.value = 'Choose a service and enter your name.')
  if (selectedType.value?.requires_slot && !form.slot_id) return (formError.value = 'Please choose a time slot.')
  if (!selectedType.value?.requires_slot && !form.preferred_date) return (formError.value = 'Please choose a preferred date.')
  const rec = await save('bookings', { ...form, member_id: auth.user?.member_id || null, status: 'pending', requested_by: auth.user?.id })
  submitted.value = rec
  Object.assign(form, { service_type_id: null, slot_id: null, preferred_date: '', preferred_time: '', details: '' })
}
const myBookings = computed(() => d.value.bookings.filter((b) => b.requested_by === auth.user?.id).sort((a, b) => (b.created_at || '').localeCompare(a.created_at || '')))
async function cancel(b) { if (confirm('Cancel this booking request?')) await save('bookings', { id: b.id, status: 'cancelled' }) }

// ---------------- Office: manage requests ----------------
const queue = computed(() => d.value.bookings.filter((b) => org.inScope(b.unit_id) && auth.canWrite('bookings', b.unit_id))
  .filter((b) => statusFilter.value === 'all' || b.status === statusFilter.value)
  .sort((a, b) => (a.scheduled_at || a.preferred_date || '').localeCompare(b.scheduled_at || b.preferred_date || '')))
const counts = computed(() => d.value.bookings.filter((b) => org.inScope(b.unit_id)).reduce((m, b) => ((m[b.status] = (m[b.status] || 0) + 1), m), {}))
const action = reactive({ open: false, booking: null, status: 'approved', scheduled_at: '', officiant: '', office_notes: '', offering_amount: 0 })
function openAction(b, status) {
  const slot = d.value.slots.find((s) => s.id === b.slot_id)
  Object.assign(action, { open: true, booking: b, status, officiant: b.officiant || slot?.officiant || '', office_notes: b.office_notes || '', offering_amount: b.offering_amount || typeById.value[b.service_type_id]?.suggested_offering || 0,
    scheduled_at: (b.scheduled_at || (b.preferred_date ? `${b.preferred_date}T${b.preferred_time || slot?.start_time?.slice(0, 5) || '09:00'}` : '')).replace(' ', 'T').slice(0, 16) })
}
async function applyAction() {
  await save('bookings', { id: action.booking.id, status: action.status, scheduled_at: action.scheduled_at || null, officiant: action.officiant, office_notes: action.office_notes, offering_amount: Number(action.offering_amount) || 0 })
  action.open = false
}
const STATUS_TONE = { pending: 'bg-amber-100 text-amber-800', approved: 'bg-emerald-100 text-emerald-800', rescheduled: 'bg-sky-100 text-sky-800', declined: 'bg-rose-100 text-rose-700', completed: 'bg-slate-100 text-slate-700', cancelled: 'bg-slate-100 text-slate-500' }
</script>

<template>
  <div class="space-y-4">
    <div><h1 class="page-title">Bookings · Priest's Office</h1><p class="text-sm text-slate-500">Mass intentions, sacraments, blessings, counselling and certificates</p></div>
    <div class="flex gap-6 overflow-x-auto border-b border-slate-200">
      <button v-if="isOffice" :class="['tab', tab === 'queue' && 'tab-active']" @click="tab = 'queue'">Requests <span v-if="counts.pending" class="badge ml-1 bg-amber-100 text-amber-800">{{ counts.pending }}</span></button>
      <button :class="['tab', tab === 'book' && 'tab-active']" @click="tab = 'book'">Book a service</button>
      <button :class="['tab', tab === 'mine' && 'tab-active']" @click="tab = 'mine'">My bookings</button>
      <button v-if="isOffice" :class="['tab', tab === 'setup' && 'tab-active']" @click="tab = 'setup'">Services & time slots</button>
    </div>

    <!-- Book -->
    <div v-if="tab === 'book'" class="grid gap-4 lg:grid-cols-3">
      <div class="space-y-3 lg:col-span-2">
        <div v-if="offeringUnits.length > 1"><label class="label">Parish</label><select v-model="form.unit_id" class="input max-w-sm"><option v-for="u in offeringUnits" :key="u.id" :value="u.id">{{ u.name }}</option></select></div>
        <div class="grid gap-3 sm:grid-cols-2">
          <button v-for="t in d.types.filter((t) => t.unit_id === form.unit_id && t.is_active)" :key="t.id" @click="form.service_type_id = t.id"
            :class="['card p-4 text-left transition', form.service_type_id === t.id ? 'ring-2 ring-brand-600' : 'hover:ring-brand-200']">
            <p class="font-medium text-slate-900">{{ t.name }}</p><p class="text-sm text-slate-500">{{ t.description }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ t.lead_time_days ? `Book ${t.lead_time_days}+ days ahead · ` : '' }}{{ Number(t.suggested_offering) ? 'Suggested offering ' + money(t.suggested_offering) : 'No fee' }}</p>
          </button>
        </div>
        <EmptyState v-if="!offeringUnits.length" title="No services available yet" text="Services appear here once your parish office publishes them." />
      </div>
      <form v-if="selectedType" ref="formEl" class="card scroll-mt-20 space-y-3 p-5" @submit.prevent="book">
        <h2 class="font-semibold">{{ selectedType.name }}</h2>
        <div v-if="selectedType.requirements" class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600"><p class="mb-1 font-medium text-slate-700">Requirements</p><p class="whitespace-pre-line">{{ selectedType.requirements }}</p></div>
        <div v-if="selectedType.requires_slot"><label class="label">Choose a time</label>
          <div class="max-h-48 space-y-1.5 overflow-y-auto">
            <label v-for="s in slots" :key="s.id" :class="['flex cursor-pointer items-center justify-between rounded-lg border px-3 py-2 text-sm', form.slot_id === s.id ? 'border-brand-600 bg-brand-50' : 'border-slate-200']">
              <span><input v-model="form.slot_id" type="radio" :value="s.id" class="mr-2" />{{ date(s.date, { weekday: 'short', day: 'numeric', month: 'short' }) }} · {{ s.start_time.slice(0, 5) }}–{{ s.end_time.slice(0, 5) }}</span>
              <span class="text-xs text-slate-500">{{ s.remaining != null ? s.remaining + ' left' : s.officiant }}</span></label>
            <p v-if="!slots.length" class="text-sm text-slate-500">No open slots. Please contact the parish office.</p>
          </div></div>
        <div v-else class="grid grid-cols-2 gap-2"><div><label class="label">Preferred date</label><input v-model="form.preferred_date" type="date" :min="minDate" class="input" /></div><div><label class="label">Time</label><input v-model="form.preferred_time" type="time" class="input" /></div></div>
        <div><label class="label">{{ selectedType.code === 'mass_intention' ? 'Intention (names / purpose)' : 'Details' }}</label><textarea v-model="form.details" rows="3" class="input" /></div>
        <div><label class="label">Your name</label><input v-model="form.requester_name" class="input" required /></div>
        <div class="grid grid-cols-2 gap-2"><div><label class="label">Phone</label><input v-model="form.phone" class="input" /></div><div><label class="label">Email</label><input v-model="form.email" type="email" class="input" /></div></div>
        <p v-if="formError" class="text-sm text-rose-600">{{ formError }}</p>
        <button class="btn-primary w-full">Send request</button>
        <p class="text-xs text-slate-500">Works offline: your request is sent when you are next connected.</p>
      </form>
    </div>
    <Modal :open="!!submitted" title="Request received" size="sm" @close="submitted = null">
      <p class="text-sm text-slate-700">Your request has been saved{{ syncState.online ? ' and sent to the parish office' : ' on this device and will be sent when you are back online' }}. You will see its status under <b>My bookings</b>.</p>
    </Modal>

    <!-- Mine -->
    <div v-if="tab === 'mine'" class="space-y-2">
      <div v-for="b in myBookings" :key="b.id" class="card flex flex-wrap items-center justify-between gap-3 p-4">
        <div><p class="font-medium">{{ typeById[b.service_type_id]?.name }} <span :class="['badge', STATUS_TONE[b.status]]">{{ b.status }}</span> <PendingDot :record="b" /></p>
          <p class="text-sm text-slate-500">{{ b.booking_no || 'Reference issued on sync' }} · {{ b.scheduled_at ? 'Scheduled ' + dateTime(b.scheduled_at) : 'Requested for ' + date(b.preferred_date) }}{{ b.officiant ? ' · ' + b.officiant : '' }}</p>
          <p v-if="b.office_notes" class="text-sm text-slate-600">Office: {{ b.office_notes }}</p></div>
        <button v-if="b.status === 'pending'" class="btn-secondary btn-sm" @click="cancel(b)">Cancel</button>
      </div>
      <EmptyState v-if="!myBookings.length" title="No bookings yet" />
    </div>

    <!-- Office queue -->
    <div v-if="tab === 'queue'" class="space-y-3">
      <div class="flex flex-wrap gap-1.5"><button v-for="s in ['pending', 'approved', 'rescheduled', 'completed', 'declined', 'cancelled', 'all']" :key="s" :class="['btn-sm rounded-full', statusFilter === s ? 'btn-primary' : 'btn-secondary']" @click="statusFilter = s">{{ s }} {{ counts[s] ? `(${counts[s]})` : '' }}</button></div>
      <div class="card overflow-x-auto">
        <table class="table-base">
          <thead><tr><th>Service</th><th>Requested by</th><th>When</th><th class="hidden lg:table-cell">Details</th><th>Status</th><th /></tr></thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="b in queue" :key="b.id">
              <td><p class="font-medium">{{ typeById[b.service_type_id]?.name }}</p><p class="text-xs text-slate-500">{{ b.booking_no }} · {{ org.name(b.unit_id) }}</p></td>
              <td>{{ b.requester_name }}<p class="text-xs text-slate-500">{{ b.phone }}</p></td>
              <td class="whitespace-nowrap">{{ b.scheduled_at ? dateTime(b.scheduled_at) : date(b.preferred_date) + (b.preferred_time ? ' ' + b.preferred_time : '') }}</td>
              <td class="hidden max-w-xs truncate lg:table-cell" :title="b.details">{{ b.details }}</td>
              <td><span :class="['badge', STATUS_TONE[b.status]]">{{ b.status }}</span> <PendingDot :record="b" /></td>
              <td class="whitespace-nowrap text-right">
                <template v-if="['pending', 'rescheduled'].includes(b.status)"><button class="btn-secondary btn-sm" @click="openAction(b, 'approved')">Approve</button> <button class="btn-ghost btn-sm text-rose-600" @click="openAction(b, 'declined')">Decline</button></template>
                <template v-if="b.status === 'approved'"><button class="btn-secondary btn-sm" @click="openAction(b, 'completed')">Mark done</button> <button class="btn-ghost btn-sm" @click="openAction(b, 'rescheduled')">Reschedule</button></template>
              </td>
            </tr>
          </tbody>
        </table>
        <EmptyState v-if="!queue.length" :title="`No ${statusFilter === 'all' ? '' : statusFilter} requests`" class="m-4" />
      </div>
    </div>
    <Modal :open="action.open" :title="`${action.status === 'approved' ? 'Approve' : action.status === 'declined' ? 'Decline' : action.status === 'completed' ? 'Complete' : 'Reschedule'} booking`" size="sm" @close="action.open = false">
      <div class="space-y-3">
        <p class="text-sm text-slate-600">{{ typeById[action.booking?.service_type_id]?.name }} for {{ action.booking?.requester_name }}</p>
        <div v-if="['approved', 'rescheduled'].includes(action.status)"><label class="label">Date & time</label><input v-model="action.scheduled_at" type="datetime-local" class="input" /></div>
        <div v-if="action.status !== 'declined'"><label class="label">Officiant</label><input v-model="action.officiant" class="input" placeholder="Fr. …" /></div>
        <div v-if="action.status === 'completed'"><label class="label">Offering received</label><input v-model="action.offering_amount" type="number" class="input" /></div>
        <div><label class="label">Note to requester</label><textarea v-model="action.office_notes" rows="2" class="input" /></div>
        <div class="flex justify-end gap-2"><button class="btn-secondary" @click="action.open = false">Cancel</button><button class="btn-primary" @click="applyAction">Confirm</button></div>
      </div>
    </Modal>

    <!-- Setup -->
    <div v-if="tab === 'setup'" class="grid gap-4 lg:grid-cols-2">
      <div class="card p-4">
        <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Services offered</h2><button class="btn-secondary btn-sm" @click="modal = { entity: 'service_types', title: 'New service' }">+ Service</button></div>
        <ul class="divide-y divide-slate-100 text-sm"><li v-for="t in d.types.filter((t) => org.inScope(t.unit_id))" :key="t.id" class="flex items-center justify-between py-2">
          <div><p class="font-medium">{{ t.name }} <span v-if="!t.is_active" class="badge bg-slate-100">paused</span></p><p class="text-xs text-slate-500">{{ org.name(t.unit_id) }} · {{ t.duration_minutes }} min{{ t.requires_slot ? ' · slot booking' : '' }}</p></div>
          <button class="btn-ghost btn-sm" @click="modal = { entity: 'service_types', record: t, title: 'Edit service' }">Edit</button></li></ul>
      </div>
      <div class="card p-4">
        <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Upcoming time slots</h2><button class="btn-secondary btn-sm" @click="modal = { entity: 'service_slots', title: 'New time slot' }">+ Slot</button></div>
        <ul class="divide-y divide-slate-100 text-sm"><li v-for="s in d.slots.filter((s) => org.inScope(s.unit_id)).sort((a, b) => (a.date + a.start_time).localeCompare(b.date + b.start_time))" :key="s.id" class="flex items-center justify-between py-2">
          <div><p class="font-medium">{{ date(s.date, { weekday: 'short', day: 'numeric', month: 'short' }) }} · {{ s.start_time.slice(0, 5) }}–{{ s.end_time.slice(0, 5) }}</p>
            <p class="text-xs text-slate-500">{{ typeById[s.service_type_id]?.name || 'Any service' }} · {{ s.officiant }} · capacity {{ s.capacity }} · {{ d.bookings.filter((b) => b.slot_id === s.id && !['declined', 'cancelled'].includes(b.status)).length }} booked</p></div>
          <button class="btn-ghost btn-sm" @click="modal = { entity: 'service_slots', record: s, title: 'Edit slot' }">Edit</button></li></ul>
      </div>
    </div>
    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" @close="modal = null" />
  </div>
</template>
