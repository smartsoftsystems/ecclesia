<script setup>
import { computed } from 'vue'

// A single-measure meter: filled track + text label, so value is never colour-only.
const props = defineProps({ value: Number, max: { type: Number, default: 100 }, label: String, tone: { type: String, default: 'brand' } })
const pct = computed(() => (props.max > 0 ? Math.max(0, Math.min(100, (props.value / props.max) * 100)) : 0))
const tones = { brand: 'bg-brand-700', blue: 'bg-[#257de0]', orange: 'bg-[#f47230]' }
</script>

<template>
  <div>
    <div v-if="label" class="mb-1 flex justify-between text-xs text-slate-600"><span>{{ label }}</span><span class="tabular-nums font-medium text-slate-800">{{ Math.round(pct) }}%</span></div>
    <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100" role="progressbar" :aria-valuenow="Math.round(pct)" aria-valuemin="0" aria-valuemax="100">
      <div :class="['h-full rounded-full transition-all', tones[tone]]" :style="{ width: pct + '%' }" />
    </div>
  </div>
</template>
