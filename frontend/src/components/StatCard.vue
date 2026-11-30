<script setup>
defineProps({ label: String, value: [String, Number], hint: String, to: [String, Object] })
</script>

<template>
  <component :is="to ? 'RouterLink' : 'div'" :to="to" class="card block p-4 transition hover:ring-brand-200">
    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ label }}</p>
    <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ value }}</p>
    <p v-if="hint" class="mt-0.5 text-xs text-slate-500">{{ hint }}</p>
  </component>
</template>
