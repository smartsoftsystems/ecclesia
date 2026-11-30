<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const props = defineProps({
  modelValue: String,
  nullable: Boolean,
  ability: String, // only list units where the user holds this ability
  maxLevel: Number,
  placeholder: { type: String, default: 'Select…' },
})
const emit = defineEmits(['update:modelValue'])
const org = useOrgStore()
const auth = useAuthStore()

// Depth-first ordering with indentation.
const options = computed(() => {
  const out = []
  const walk = (u, depth) => {
    if (props.maxLevel && u.level > props.maxLevel) return
    const allowed = !props.ability || auth.canOnUnit(props.ability, u.id)
    out.push({ id: u.id, label: `${'   '.repeat(depth)}${u.name}`, level: org.levelLabel(u.level), disabled: !allowed })
    org.children(u.id).forEach((c) => walk(c, depth + 1))
  }
  org.roots.forEach((r) => walk(r, 0))
  return out
})
</script>

<template>
  <select class="input" :value="modelValue || ''" @change="emit('update:modelValue', $event.target.value || null)">
    <option value="" :disabled="!nullable">{{ nullable ? '— None (top level) —' : placeholder }}</option>
    <option v-for="o in options" :key="o.id" :value="o.id" :disabled="o.disabled">{{ o.label }} · {{ o.level }}</option>
  </select>
</template>
