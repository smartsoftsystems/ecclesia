<script setup>
import { onMounted, reactive, ref, watch } from 'vue'
import EmptyState from '../components/EmptyState.vue'
import Modal from '../components/Modal.vue'
import UnitSelect from '../components/UnitSelect.vue'
import { api, errorMessage } from '../lib/api'
import { db } from '../lib/db'
import { fullName } from '../lib/format'
import { useLive } from '../lib/live'
import { syncState } from '../lib/sync'
import { useOrgStore } from '../stores/org'

/** Staff accounts and role assignments. Needs a connection (accounts live on the server). */
const org = useOrgStore()
const users = ref([])
const roles = ref([])
const q = ref('')
const loading = ref(false)
const error = ref('')
const create = reactive({ open: false, name: '', email: '', phone: '', password: '', unit_id: null, role: 'secretary', member_id: '', error: '' })
const reset = reactive({ open: false, user: null, password: '', error: '', done: false })
// Members of the chosen unit (and below), from this device, for linking an account to a member record.
const members = useLive(async () => {
  const ids = create.unit_id ? org.descendants(create.unit_id).map((u) => u.id) : []
  return ids.length ? (await db.members.where('unit_id').anyOf(ids).toArray()).sort((a, b) => fullName(a).localeCompare(fullName(b))) : []
}, [() => create.unit_id], [])
const grant = reactive({ open: false, user: null, unit_id: null, role: 'secretary', error: '' })

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [{ data: u }, { data: meta }] = await Promise.all([api.get('/users', { params: { q: q.value || undefined } }), api.get('/sync/meta')])
    users.value = u.data
    roles.value = meta.roles
  } catch (e) { error.value = errorMessage(e) } finally { loading.value = false }
}
onMounted(load)
let t
watch(q, () => { clearTimeout(t); t = setTimeout(load, 300) })

const roleLabel = (k) => roles.value.find((r) => r.key === k)?.label || k
async function saveUser() {
  create.error = ''
  try {
    await api.post('/users', { name: create.name, email: create.email, phone: create.phone || null, password: create.password, unit_id: create.unit_id, role: create.role, member_id: create.member_id || null })
    Object.assign(create, { open: false, name: '', email: '', phone: '', password: '', member_id: '' })
    load()
  } catch (e) { create.error = errorMessage(e) }
}
async function saveGrant() {
  grant.error = ''
  try {
    await api.post(`/users/${grant.user.id}/roles`, { unit_id: grant.unit_id, role: grant.role })
    grant.open = false
    load()
  } catch (e) { grant.error = errorMessage(e) }
}
async function saveReset() {
  reset.error = ''
  try {
    await api.put(`/users/${reset.user.id}/password`, { password: reset.password })
    reset.done = true
  } catch (e) { reset.error = errorMessage(e) }
}
const confirmRevoke = ref(null)
async function revoke() {
  try { await api.delete(`/roles/${confirmRevoke.value.id}`); confirmRevoke.value = null; load() } catch (e) { error.value = errorMessage(e) }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="page-title">Users & Roles</h1><p class="text-sm text-slate-500">Staff accounts and what they may do. A role applies to the chosen unit and everything below it.</p></div>
      <button class="btn-primary" :disabled="!syncState.online" @click="Object.assign(create, { open: true, unit_id: org.scope?.id, error: '' })">+ New user</button>
    </div>
    <p v-if="!syncState.online" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">You are offline. User accounts are managed on the server, so this page needs a connection.</p>
    <p v-if="error" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ error }}</p>
    <input v-model="q" class="input max-w-xs" placeholder="Search name, email or phone…" />
    <div class="card overflow-x-auto">
      <table class="table-base">
        <thead><tr><th>Name</th><th class="hidden md:table-cell">Email / phone</th><th>Roles</th><th /></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="u in users" :key="u.id">
            <td class="font-medium text-slate-900">{{ u.name }}</td>
            <td class="hidden md:table-cell">{{ u.email }}<p class="text-xs text-slate-500">{{ u.phone }}</p></td>
            <td><div class="flex flex-wrap gap-1.5">
              <span v-for="a in u.role_assignments" :key="a.id" class="badge gap-1 bg-brand-50 text-brand-800">{{ roleLabel(a.role) }} · {{ a.unit?.name }}
                <button class="ml-0.5 text-brand-500 hover:text-rose-600" :aria-label="`Remove ${a.role} role`" @click="confirmRevoke = a">✕</button></span>
            </div></td>
            <td class="whitespace-nowrap text-right">
              <button class="btn-ghost btn-sm" @click="Object.assign(grant, { open: true, user: u, unit_id: org.scope?.id, error: '' })">+ Role</button>
              <button class="btn-ghost btn-sm" @click="Object.assign(reset, { open: true, user: u, password: '', error: '', done: false })">Reset password</button>
            </td>
          </tr>
        </tbody>
      </table>
      <EmptyState v-if="!loading && !users.length" title="No users found" class="m-4" />
    </div>

    <Modal :open="create.open" title="New user" @close="create.open = false">
      <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveUser">
        <div><label class="label" for="nu-name">Full name</label><input id="nu-name" v-model="create.name" class="input" required /></div>
        <div><label class="label" for="nu-email">Email (used to sign in)</label><input id="nu-email" v-model="create.email" type="email" class="input" required /></div>
        <div><label class="label" for="nu-phone">Phone (can also sign in)</label><input id="nu-phone" v-model="create.phone" class="input" /></div>
        <div><label class="label" for="nu-pass">Temporary password</label><input id="nu-pass" v-model="create.password" type="text" minlength="8" class="input" required /></div>
        <div><label class="label">Unit</label><UnitSelect v-model="create.unit_id" ability="users.manage" /></div>
        <div><label class="label" for="nu-role">Role</label><select id="nu-role" v-model="create.role" class="input"><option v-for="r in roles" :key="r.key" :value="r.key">{{ r.label }}</option></select></div>
        <div class="col-span-full"><label class="label" for="nu-member">Linked church member (optional)</label>
          <select id="nu-member" v-model="create.member_id" class="input"><option value="">— Not linked —</option><option v-for="m in members" :key="m.id" :value="m.id">{{ fullName(m) }}{{ m.member_no ? ' · ' + m.member_no : '' }}</option></select>
          <p class="mt-1 text-xs text-slate-500">Link the account to the person's member record so offices they hold (e.g. group treasurer) give them access.</p></div>
        <p v-if="create.error" class="col-span-full text-sm text-rose-600">{{ create.error }}</p>
        <div class="col-span-full flex justify-end gap-2"><button type="button" class="btn-secondary" @click="create.open = false">Cancel</button><button class="btn-primary">Create user</button></div>
      </form>
    </Modal>
    <Modal :open="grant.open" :title="`Add role for ${grant.user?.name}`" size="sm" @close="grant.open = false">
      <div class="space-y-3">
        <div><label class="label">Unit</label><UnitSelect v-model="grant.unit_id" ability="users.manage" /></div>
        <div><label class="label" for="gr-role">Role</label><select id="gr-role" v-model="grant.role" class="input"><option v-for="r in roles" :key="r.key" :value="r.key">{{ r.label }}</option></select></div>
        <p v-if="grant.error" class="text-sm text-rose-600">{{ grant.error }}</p>
        <div class="flex justify-end gap-2"><button class="btn-secondary" @click="grant.open = false">Cancel</button><button class="btn-primary" @click="saveGrant">Add role</button></div>
      </div>
    </Modal>
    <Modal :open="reset.open" :title="`Reset password for ${reset.user?.name}`" size="sm" @close="reset.open = false">
      <div v-if="!reset.done" class="space-y-3">
        <div><label class="label" for="rp-pass">New temporary password</label><input id="rp-pass" v-model="reset.password" type="text" minlength="8" class="input" /></div>
        <p class="text-xs text-slate-500">They are signed out on all devices. Changes they have not uploaded stay on their device and upload after they sign in again.</p>
        <p v-if="reset.error" class="text-sm text-rose-600">{{ reset.error }}</p>
        <div class="flex justify-end gap-2"><button class="btn-secondary" @click="reset.open = false">Cancel</button><button class="btn-primary" :disabled="reset.password.length < 8" @click="saveReset">Set password</button></div>
      </div>
      <div v-else class="space-y-3 text-sm"><p>Password changed. Give the new password to {{ reset.user?.name }} in person or by phone.</p><div class="flex justify-end"><button class="btn-primary" @click="reset.open = false">Done</button></div></div>
    </Modal>
    <Modal :open="!!confirmRevoke" title="Remove role?" size="sm" @close="confirmRevoke = null">
      <p class="text-sm text-slate-700">Remove <b>{{ roleLabel(confirmRevoke?.role) }}</b> at <b>{{ confirmRevoke?.unit?.name }}</b>? Their devices re-download only what they may still see at the next sync.</p>
      <div class="mt-4 flex justify-end gap-2"><button class="btn-secondary" @click="confirmRevoke = null">Cancel</button><button class="btn-danger" @click="revoke">Remove role</button></div>
    </Modal>
  </div>
</template>
