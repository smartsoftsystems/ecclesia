<script setup>
defineProps({ record: Object })
</script>

<template>
  <span v-if="record?._error" class="badge bg-rose-100 text-rose-700" title="The server rejected this change - see Sync & Settings">Sync error</span>
  <span v-else-if="record?._pending" class="badge bg-amber-100 text-amber-800" title="Saved on this device; will upload when online">Not synced</span>
</template>
