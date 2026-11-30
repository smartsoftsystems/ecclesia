<script setup>
import { computed } from 'vue'

// Single-series horizontal bars (one hue, no legend - the heading names the measure).
// Every value is printed beside its bar, so nothing depends on hover.
const props = defineProps({ rows: Array, format: Function, color: { type: String, default: '#257de0' } }) // [{label, value, sub?, to?}]
const max = computed(() => Math.max(1, ...props.rows.map((r) => Math.abs(r.value))))
</script>

<template>
  <ul class="space-y-2.5">
    <li v-for="r in rows" :key="r.label" class="text-sm">
      <div class="mb-1 flex justify-between gap-2">
        <component :is="r.to ? 'RouterLink' : 'span'" :to="r.to" class="truncate text-slate-700" :class="r.to && 'hover:text-brand-700'">{{ r.label }}</component>
        <span class="shrink-0 tabular-nums font-medium text-slate-900" :title="r.sub">{{ format ? format(r.value) : r.value }}</span>
      </div>
      <div class="h-2 rounded-r bg-slate-100"><div class="h-2 rounded-r" :style="{ width: (Math.abs(r.value) / max) * 100 + '%', background: color }" /></div>
    </li>
  </ul>
</template>
