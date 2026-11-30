<script setup>
defineProps({ title: String, text: String })
</script>

<template>
  <div class="rounded-xl border border-dashed border-slate-300 px-6 py-10 text-center">
    <p class="text-sm font-medium text-slate-700">{{ title || 'Nothing here yet' }}</p>
    <p v-if="text" class="mt-1 text-sm text-slate-500">{{ text }}</p>
    <div class="mt-4"><slot /></div>
  </div>
</template>
