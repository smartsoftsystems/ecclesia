<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { db } from '../lib/db'
import { useLive } from '../lib/live'
import { save } from '../lib/repo'
import { defaultsFor, FORMS } from '../lib/schema'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'
import { MODULE_OF } from '../lib/permissions'
import UnitSelect from './UnitSelect.vue'

/**
 * Schema-driven form for any entity. Saves to IndexedDB + outbox (works offline).
 *  fixed:  values forced onto the record and hidden from the form (e.g. project_id)
 *  hide:   field keys to hide
 */
const props = defineProps({
  entity: { type: String, required: true },
  record: { type: Object, default: null },
  fixed: { type: Object, default: () => ({}) },
  hide: { type: Array, default: () => [] },
  submitLabel: { type: String, default: 'Save' },
})
const emit = defineEmits(['saved', 'cancel'])
const org = useOrgStore()
const auth = useAuthStore()

const form = reactive({})
const errors = ref({})
const saving = ref(false)

function reset() {
  Object.keys(form).forEach((k) => delete form[k])
  Object.assign(form, props.record ? { ...props.record } : defaultsFor(props.entity), props.fixed)
  if (!form.unit_id && FORMS[props.entity]?.some((f) => f.key === 'unit_id') && !props.fixed.unit_id) form.unit_id = org.scope?.id
  // datetime-local needs "YYYY-MM-DDTHH:mm"
  for (const f of FORMS[props.entity] || []) {
    if (f.type === 'datetime' && form[f.key]) form[f.key] = String(form[f.key]).replace(' ', 'T').slice(0, 16)
    if (f.type === 'time' && form[f.key]) form[f.key] = String(form[f.key]).slice(0, 5)
  }
}
watch(() => [props.record, props.entity], reset, { immediate: true })

const fields = computed(() => (FORMS[props.entity] || []).filter((f) => !f.key || (!props.hide.includes(f.key) && !(f.key in props.fixed))))
const visible = (f) => !f.show || f.show(form)

// Reference options, loaded live from IndexedDB.
const refEntities = computed(() => [...new Set(fields.value.filter((f) => f.type === 'ref').map((f) => f.ref.entity))])
const refData = useLive(async () => {
  const out = {}
  for (const e of refEntities.value) out[e] = await db[e].toArray()
  return out
}, [refEntities], {})

function refOptions(f) {
  const rows = refData.value[f.ref.entity] || []
  return rows
    .filter((r) => !r.deleted_at)
    .filter((r) => !f.ref.scoped || !r.unit_id || org.inScope(r.unit_id) || r.id === form[f.key])
    .filter((r) => !f.ref.sameUnit || !form.unit_id || r.unit_id === form.unit_id || r.id === form[f.key])
    .filter((r) => !f.ref.filter || f.ref.filter(r, form) || r.id === form[f.key])
    .map((r) => ({ value: r.id, label: f.ref.label ? f.ref.label(r) : r.name || r.title || r.id }))
    .sort((a, b) => a.label.localeCompare(b.label))
}

async function submit() {
  errors.value = {}
  for (const f of fields.value) {
    if (f.key && f.required && visible(f) && (form[f.key] === null || form[f.key] === undefined || form[f.key] === '')) {
      errors.value[f.key] = `${f.label} is required`
    }
  }
  if (Object.keys(errors.value).length) return
  const data = { ...form }
  for (const f of FORMS[props.entity] || []) {
    if ((f.type === 'money' || f.type === 'number') && data[f.key] !== '' && data[f.key] != null) data[f.key] = Number(data[f.key])
    if (data[f.key] === '') data[f.key] = null
  }
  saving.value = true
  try {
    const rec = await save(props.entity, data)
    emit('saved', rec)
  } finally {
    saving.value = false
  }
}

const unitAbility = computed(() => `${MODULE_OF[props.entity]}.write`)
void auth
</script>

<template>
  <form class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2" @submit.prevent="submit">
    <template v-for="(f, i) in fields" :key="f.key || 'sec' + i">
      <h3 v-if="f.section" class="col-span-full mt-2 border-b border-slate-100 pb-1 text-xs font-semibold uppercase tracking-wider text-brand-700">{{ f.section }}</h3>
      <div v-else-if="visible(f)" :class="f.col === 'full' || f.type === 'textarea' ? 'sm:col-span-2' : ''">
        <label v-if="f.type !== 'bool'" class="label">{{ f.label }}<span v-if="f.required" class="text-rose-500"> *</span></label>

        <UnitSelect v-if="f.type === 'unit'" v-model="form[f.key]" :nullable="f.nullable" :ability="entity === 'org_units' ? 'structure.write' : unitAbility" />
        <select v-else-if="f.type === 'select'" v-model="form[f.key]" class="input">
          <option :value="null">—</option>
          <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <select v-else-if="f.type === 'ref'" v-model="form[f.key]" class="input">
          <option :value="null">—</option>
          <option v-for="o in refOptions(f)" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <textarea v-else-if="f.type === 'textarea'" v-model="form[f.key]" class="input" :rows="f.rows || 3" :placeholder="f.placeholder" />
        <label v-else-if="f.type === 'bool'" class="mt-5 flex items-center gap-2 text-sm text-slate-700">
          <input v-model="form[f.key]" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600" /> {{ f.label }}
        </label>
        <input v-else v-model="form[f.key]" class="input"
          :type="{ date: 'date', datetime: 'datetime-local', time: 'time', number: 'number', money: 'number', email: 'email' }[f.type] || 'text'"
          :step="f.type === 'money' ? '0.01' : undefined" :min="f.type === 'money' ? 0 : undefined" :placeholder="f.placeholder" />

        <p v-if="f.help" class="mt-1 text-xs text-slate-500">{{ f.help }}</p>
        <p v-if="errors[f.key]" class="mt-1 text-xs text-rose-600">{{ errors[f.key] }}</p>
      </div>
    </template>
    <div class="col-span-full mt-2 flex justify-end gap-2">
      <button type="button" class="btn-secondary" @click="emit('cancel')">Cancel</button>
      <button type="submit" class="btn-primary" :disabled="saving">{{ saving ? 'Saving…' : submitLabel }}</button>
    </div>
  </form>
</template>
