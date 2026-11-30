<script setup>
import { onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({ open: Boolean, title: String, size: { type: String, default: 'lg' } })
const emit = defineEmits(['close'])
const onKey = (e) => { if (e.key === 'Escape' && props.open) emit('close') }
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
const widths = { sm: 'sm:max-w-md', lg: 'sm:max-w-2xl', xl: 'sm:max-w-4xl' }
</script>

<template>
  <Teleport to="body">
    <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
      <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4" @mousedown.self="emit('close')">
        <div :class="['flex max-h-[92vh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl', widths[size]]" role="dialog" aria-modal="true">
          <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
            <h2 class="text-base font-semibold text-slate-900">{{ title }}</h2>
            <button class="btn-ghost btn-sm" aria-label="Close" @click="emit('close')">✕</button>
          </div>
          <div class="overflow-y-auto px-5 py-4"><slot /></div>
          <div v-if="$slots.footer" class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3"><slot name="footer" /></div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
