<script setup>
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import FormModal from '../components/FormModal.vue'
import { db } from '../lib/db'
import { age, fullName } from '../lib/format'
import { useLive } from '../lib/live'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'

const route = useRoute()
const org = useOrgStore()
const auth = useAuthStore()
const modal = ref(null)
const d = useLive(async () => {
  const f = await db.families.get(route.params.id)
  if (!f) return { f: null }
  return { f, members: await db.members.where('family_id').equals(f.id).toArray(), scc: f.scc_id ? await db.sccs.get(f.scc_id) : null }
}, [() => route.params.id], { f: undefined })
const order = { head: 0, spouse: 1, child: 2 }
</script>

<template>
  <div v-if="d.f" class="space-y-4">
    <RouterLink to="/members?tab=families" class="text-sm text-brand-700 hover:underline">← Families</RouterLink>
    <div class="card flex flex-wrap items-start justify-between gap-3 p-5">
      <div><h1 class="text-xl font-semibold">{{ d.f.name }}</h1>
        <p class="text-sm text-slate-500">{{ org.name(d.f.unit_id) }} · {{ d.scc?.name || 'No SCC' }} · {{ d.f.phone || 'no phone' }} · {{ d.f.address || '' }}</p>
        <p class="text-sm text-slate-500">Marriage: {{ d.f.marriage_status || '—' }}</p></div>
      <div v-if="auth.canWrite('families', d.f.unit_id)" class="flex gap-2">
        <button class="btn-secondary" @click="modal = { entity: 'families', record: d.f, title: 'Edit family' }">Edit</button>
        <button class="btn-primary" @click="modal = { entity: 'members', fixed: { family_id: d.f.id, unit_id: d.f.unit_id, scc_id: d.f.scc_id }, title: 'Add family member' }">+ Member</button>
      </div>
    </div>
    <div class="card overflow-x-auto">
      <table class="table-base"><thead><tr><th>Name</th><th>Relationship</th><th>Age</th><th>Baptised</th><th>Confirmed</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="m in [...d.members].sort((a, b) => (order[a.relationship_to_head] ?? 3) - (order[b.relationship_to_head] ?? 3))" :key="m.id">
            <td><RouterLink :to="`/members/${m.id}`" class="font-medium text-brand-700 hover:underline">{{ fullName(m) }}</RouterLink><span v-if="m.id === d.f.head_member_id" class="badge ml-2 bg-gold-400/20 text-gold-600">Head</span></td>
            <td class="capitalize">{{ m.relationship_to_head || '—' }}</td><td>{{ age(m.date_of_birth) ?? '—' }}</td>
            <td>{{ m.baptism_date ? '✓' : '—' }}</td><td>{{ m.confirmation_date ? '✓' : '—' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <FormModal :open="!!modal" :title="modal?.title" :entity="modal?.entity" :record="modal?.record" :fixed="modal?.fixed" size="xl" @close="modal = null" />
  </div>
</template>
