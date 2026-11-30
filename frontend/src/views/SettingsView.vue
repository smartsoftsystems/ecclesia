<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, errorMessage } from '../lib/api'
import { apiBaseUrl, deviceId } from '../lib/config'
import { clearEntityData, db, wipeAll } from '../lib/db'
import { dateTime, titleCase } from '../lib/format'
import { useLive } from '../lib/live'
import { discardFailed, dismissConflict, retryFailed, syncNow, syncState } from '../lib/sync'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const auth = useAuthStore()
const org = useOrgStore()
const router = useRouter()
const outbox = useLive(() => db.outbox.orderBy('seq').toArray())
const conflicts = useLive(() => db.conflicts.toArray())
const counts = useLive(async () => Promise.all(['members', 'transactions', 'projects', 'liturgical_days'].map(async (t) => [t, await db[t].count()])))
const levelDraft = ref({ ...org.levels })
const msg = ref('')

async function resync() {
  if (!confirm('Download all data again from the server? Unsent changes are kept.')) return
  await clearEntityData()
  await syncNow()
}
async function resetDevice() {
  if (!confirm('Remove ALL data from this device, including changes not yet uploaded, and sign out?')) return
  await auth.logout()
  await wipeAll()
  router.push('/login')
}
async function saveLevels() {
  msg.value = ''
  try {
    for (const [rank, label] of Object.entries(levelDraft.value)) await api.put(`/levels/${rank}`, { label })
    org.levels = { ...levelDraft.value }
    await db.meta.put({ key: 'levels', value: org.levels })
    msg.value = 'Saved.'
  } catch (e) { msg.value = errorMessage(e) }
}
const changedFields = (c) => Object.keys(c.local || {}).filter((k) => !['updated_at', 'created_at', 'version'].includes(k) && JSON.stringify(c.local[k]) !== JSON.stringify(c.server?.[k]))
</script>

<template>
  <div class="space-y-6">
    <h1 class="page-title">Sync & Settings</h1>

    <div class="grid gap-4 md:grid-cols-2">
      <div class="card p-5 text-sm">
        <h2 class="mb-3 font-semibold">This device</h2>
        <dl class="grid grid-cols-3 gap-y-1.5">
          <dt class="text-slate-500">Status</dt><dd class="col-span-2">{{ syncState.online ? 'Online' : 'Offline' }}{{ syncState.running ? ' · syncing' : '' }}</dd>
          <dt class="text-slate-500">Last sync</dt><dd class="col-span-2">{{ dateTime(syncState.lastSync) }}</dd>
          <dt class="text-slate-500">To upload</dt><dd class="col-span-2">{{ syncState.pending }}</dd>
          <dt class="text-slate-500">Server</dt><dd class="col-span-2 break-all">{{ apiBaseUrl() }}</dd>
          <dt class="text-slate-500">Device id</dt><dd class="col-span-2 break-all font-mono text-xs">{{ deviceId() }}</dd>
          <dt class="text-slate-500">Stored</dt><dd class="col-span-2">{{ (counts || []).map(([t, n]) => `${n} ${t.replace('_', ' ')}`).join(', ') }}</dd>
        </dl>
        <p v-if="syncState.lastError" class="mt-3 rounded bg-rose-50 px-3 py-2 text-rose-700">{{ syncState.lastError }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
          <button class="btn-primary" :disabled="syncState.running" @click="syncNow()">Sync now</button>
          <button class="btn-secondary" @click="resync">Re-download all</button>
          <button class="btn-danger" @click="resetDevice">Reset device</button>
        </div>
      </div>

      <div v-if="auth.isSuperAdmin" class="card p-5 text-sm">
        <h2 class="mb-1 font-semibold">Hierarchy level names</h2>
        <p class="mb-3 text-slate-500">Rename levels to match your church (e.g. “Mission” instead of “Parish”).</p>
        <div v-for="(label, rank) in levelDraft" :key="rank" class="mb-2 flex items-center gap-2"><span class="w-16 text-slate-500">Level {{ rank }}</span><input v-model="levelDraft[rank]" class="input" /></div>
        <button class="btn-primary mt-2" @click="saveLevels">Save names</button> <span class="ml-2 text-slate-500">{{ msg }}</span>
      </div>
    </div>

    <div class="card p-5">
      <h2 class="mb-1 font-semibold">Changes waiting to upload</h2>
      <p class="mb-3 text-sm text-slate-500">Saved on this device. They upload automatically when a connection is available.</p>
      <p v-if="!outbox.length" class="text-sm text-slate-500">Everything is uploaded.</p>
      <ul class="divide-y divide-slate-100 text-sm">
        <li v-for="o in outbox" :key="o.seq" class="flex flex-wrap items-center justify-between gap-2 py-2">
          <div><span class="font-medium">{{ o.op === 'delete' ? 'Delete' : 'Save' }} {{ titleCase(o.entity).replace(/s$/, '') }}</span>
            <span class="text-slate-500"> · {{ o.data?.name || o.data?.title || o.data?.first_name || o.data?.description || o.record_id.slice(0, 8) }} · {{ dateTime(o.created_at) }}</span>
            <p v-if="o.status === 'failed'" class="text-rose-700">Rejected: {{ o.error }}</p></div>
          <div v-if="o.status === 'failed'" class="flex gap-2"><button class="btn-secondary btn-sm" @click="retryFailed(o.seq)">Retry</button><button class="btn-secondary btn-sm" @click="discardFailed(o.seq)">Discard my change</button></div>
          <span v-else class="badge bg-amber-100 text-amber-800">{{ o.status }}</span>
        </li>
      </ul>
    </div>

    <div v-if="conflicts.length" class="card p-5">
      <h2 class="mb-1 font-semibold">Conflicts to review</h2>
      <p class="mb-3 text-sm text-slate-500">Someone else changed these financial records while you were offline. The server version was kept, so check it and re-enter your change if it is still needed.</p>
      <ul class="space-y-3 text-sm">
        <li v-for="c in conflicts" :key="c.id" class="rounded-lg bg-slate-50 p-3">
          <p class="font-medium">{{ titleCase(c.entity) }} · {{ c.message }}</p>
          <table class="mt-2 text-xs"><tr class="text-slate-500"><th class="pr-4 text-left">Field</th><th class="pr-4 text-left">Your value</th><th class="text-left">Server value (kept)</th></tr>
            <tr v-for="f in changedFields(c)" :key="f"><td class="pr-4">{{ f }}</td><td class="pr-4">{{ c.local[f] }}</td><td>{{ c.server?.[f] }}</td></tr></table>
          <button class="btn-secondary btn-sm mt-2" @click="dismissConflict(c.id)">Dismiss</button>
        </li>
      </ul>
    </div>
  </div>
</template>
