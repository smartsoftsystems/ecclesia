<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { money } from '../lib/format'

/**
 * Monthly income vs expense, grouped bars. Two categorical series in fixed
 * order (slot 1 = income, slot 2 = expense), legend + per-bar hover/focus
 * tooltip, recessive grid, 4px rounded data-ends, 2px gap between paired bars.
 * Lays itself out to the container width (no horizontal scrolling).
 */
const props = defineProps({ rows: { type: Array, default: () => [] } }) // [{month:'2026-05', income, expense}]
const H = 200, PAD_L = 52, PAD_B = 24, PAD_T = 8
const box = ref(null)
const W = ref(600)
let ro
onMounted(() => {
  ro = new ResizeObserver(([e]) => { W.value = Math.max(280, Math.floor(e.contentRect.width)) })
  ro.observe(box.value)
})
onBeforeUnmount(() => ro?.disconnect())

const step = computed(() => (W.value - PAD_L - 4) / Math.max(1, props.rows.length))
const barW = computed(() => Math.max(4, Math.min(18, (step.value - 10) / 2)))
const xOf = (i, j) => PAD_L + i * step.value + (step.value - (barW.value * 2 + 2)) / 2 + j * (barW.value + 2)
const max = computed(() => niceMax(Math.max(1, ...props.rows.flatMap((r) => [r.income, r.expense]))))
const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((t) => t * max.value))
const y = (v) => PAD_T + (H - PAD_T - PAD_B) * (1 - v / max.value)
const series = [
  { key: 'income', label: 'Income', color: '#257de0' },
  { key: 'expense', label: 'Expense', color: '#f47230' },
]
const hover = ref(null)

function niceMax(v) {
  const p = Math.pow(10, Math.floor(Math.log10(v)))
  return Math.ceil(v / p / 2) * 2 * p
}
const monthLabel = (m) => new Date(m + '-01T00:00:00').toLocaleDateString(undefined, { month: 'short' })
// Bar path with 4px rounded top (data end), square at the baseline.
function bar(x, v) {
  const w = barW.value, top = y(v), base = y(0), r = Math.min(4, (base - top) / 2, w / 2)
  if (base - top < 0.5) return ''
  return `M${x},${base} V${top + r} Q${x},${top} ${x + r},${top} H${x + w - r} Q${x + w},${top} ${x + w},${top + r} V${base} Z`
}
const show = (i, s, j, r) => { hover.value = { i, s: s.key, x: xOf(i, j), r } }
</script>

<template>
  <div>
    <div class="mb-2 flex gap-4 text-xs text-slate-600">
      <span v-for="s in series" :key="s.key" class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" :style="{ background: s.color }" />{{ s.label }}</span>
    </div>
    <div ref="box" class="relative w-full">
      <svg :viewBox="`0 0 ${W} ${H}`" :width="W" :height="H" class="block" role="img" aria-label="Monthly income and expense">
        <g v-for="t in ticks" :key="t">
          <line :x1="PAD_L" :x2="W" :y1="y(t)" :y2="y(t)" stroke="#e2e8f0" stroke-width="1" />
          <text :x="PAD_L - 6" :y="y(t) + 3" text-anchor="end" fill="#94a3b8" font-size="10">{{ money(t, { compact: true }) }}</text>
        </g>
        <g v-for="(r, i) in rows" :key="r.month">
          <template v-for="(s, j) in series" :key="s.key">
            <path :d="bar(xOf(i, j), r[s.key])" :fill="s.color" :opacity="hover && (hover.i !== i || hover.s !== s.key) ? 0.55 : 1" />
            <!-- hit target larger than the mark -->
            <rect :x="xOf(i, j) - 2" :y="PAD_T" :width="barW + 4" :height="H - PAD_T - PAD_B" fill="transparent" tabindex="0"
              :aria-label="`${s.label} ${monthLabel(r.month)}: ${money(r[s.key])}`"
              @pointerenter="show(i, s, j, r)" @pointerleave="hover = null" @focus="show(i, s, j, r)" @blur="hover = null" />
          </template>
          <text :x="PAD_L + i * step + step / 2" :y="H - 8" text-anchor="middle" fill="#64748b" font-size="10">{{ monthLabel(r.month) }}</text>
        </g>
        <line :x1="PAD_L" :x2="W" :y1="y(0)" :y2="y(0)" stroke="#94a3b8" stroke-width="1" />
      </svg>
      <div v-if="hover" class="pointer-events-none absolute top-1 z-10 rounded-lg bg-white px-3 py-2 text-xs shadow-lg ring-1 ring-slate-200" :style="{ left: Math.max(0, Math.min(hover.x - 40, W - 160)) + 'px' }">
        <div class="mb-1 text-slate-500">{{ new Date(hover.r.month + '-01T00:00:00').toLocaleDateString(undefined, { month: 'long', year: 'numeric' }) }}</div>
        <div v-for="s in series" :key="s.key" class="flex items-center gap-2">
          <span class="h-0.5 w-3" :style="{ background: s.color }" /><span class="font-semibold tabular-nums text-slate-900">{{ money(hover.r[s.key]) }}</span><span class="text-slate-500">{{ s.label }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
