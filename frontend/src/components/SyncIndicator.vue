<script setup>
import { computed } from 'vue'
import { syncNow, syncState } from '../lib/sync'

const status = computed(() => {
  if (syncState.running) return { text: syncState.progress || 'Syncing…', cls: 'bg-sky-100 text-sky-800', dot: 'bg-sky-500 animate-pulse' }
  if (!syncState.online) return { text: syncState.pending ? `Offline · ${syncState.pending} to upload` : 'Offline', cls: 'bg-slate-200 text-slate-700', dot: 'bg-slate-500' }
  if (syncState.failed || syncState.conflicts) return { text: `${syncState.failed + syncState.conflicts} need attention`, cls: 'bg-rose-100 text-rose-800', dot: 'bg-rose-500' }
  if (syncState.pending) return { text: `${syncState.pending} to upload`, cls: 'bg-amber-100 text-amber-800', dot: 'bg-amber-500' }
  return { text: 'Synced', cls: 'bg-emerald-50 text-emerald-800', dot: 'bg-emerald-500' }
})
</script>

<template>
  <button :class="['badge gap-1.5 py-1', status.cls]" :title="syncState.lastError || (syncState.lastSync ? 'Last sync ' + new Date(syncState.lastSync).toLocaleString() : 'Never synced')" @click="syncNow()">
    <span :class="['h-1.5 w-1.5 rounded-full', status.dot]" />{{ status.text }}
  </button>
</template>
