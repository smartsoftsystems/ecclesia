<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'

/**
 * The user guide lives in /help/index.html (static, also published online).
 * It is shown here inside the app frame; ?topic=finance opens that section.
 */
const route = useRoute()
const frame = ref(null)
const standalone = computed(() => route.meta.standalone)
const src = computed(() => `${import.meta.env.BASE_URL}help/index.html${route.query.topic ? '#' + route.query.topic : ''}`)

// The app is light-themed: keep the embedded guide light too.
function onLoad() {
  try { frame.value.contentDocument.documentElement.dataset.theme = 'light' } catch { /* cross-origin: ignore */ }
}
</script>

<template>
  <div :class="standalone ? 'flex h-screen flex-col' : '-mx-4 -my-6 flex h-[calc(100vh-4rem)] flex-col sm:-mx-6'">
    <div v-if="standalone" class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-2 text-sm">
      <RouterLink to="/login" class="text-brand-700 hover:underline">← Back to sign in</RouterLink>
      <span class="font-medium text-slate-700">Ecclesia User Guide</span>
    </div>
    <iframe ref="frame" :key="src" :src="src" title="Ecclesia User Guide" class="w-full flex-1 border-0 bg-white" @load="onLoad" />
  </div>
</template>
