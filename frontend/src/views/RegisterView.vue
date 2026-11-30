<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, errorMessage } from '../lib/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const form = reactive({ first_name: '', last_name: '', email: '', phone: '', password: '', password_confirmation: '', unit_id: '' })
const churches = ref([])
const error = ref('')
const busy = ref(false)

onMounted(async () => {
  try {
    const { data } = await api.get('/auth/churches')
    const byParent = {}
    data.forEach((u) => (byParent[u.parent_id || 'root'] ||= []).push(u))
    const out = []
    const walk = (pid, depth) => (byParent[pid] || []).forEach((u) => { out.push({ ...u, label: '  '.repeat(depth) + u.name }); walk(u.id, depth + 1) })
    walk('root', 0)
    churches.value = out
  } catch (e) { error.value = errorMessage(e) }
})

async function submit() {
  error.value = ''
  busy.value = true
  try {
    await auth.register(form)
    router.push('/')
  } catch (e) { error.value = errorMessage(e) } finally { busy.value = false }
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-gradient-to-br from-brand-950 via-brand-900 to-brand-800 px-4 py-10">
    <form class="card w-full max-w-lg space-y-4 p-6" @submit.prevent="submit">
      <div><h1 class="text-lg font-semibold">Register as a member</h1><p class="text-sm text-slate-500">Receive announcements, daily readings and book services from the parish office.</p></div>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label">First name</label><input v-model="form.first_name" class="input" required /></div>
        <div><label class="label">Surname</label><input v-model="form.last_name" class="input" required /></div>
        <div><label class="label">Email</label><input v-model="form.email" type="email" class="input" required /></div>
        <div><label class="label">Phone</label><input v-model="form.phone" class="input" /></div>
        <div class="sm:col-span-2"><label class="label">My church</label>
          <select v-model="form.unit_id" class="input" required><option value="" disabled>Select your church…</option><option v-for="c in churches" :key="c.id" :value="c.id" :disabled="c.level < 3">{{ c.label }}</option></select>
        </div>
        <div><label class="label">Password</label><input v-model="form.password" type="password" class="input" minlength="8" required /></div>
        <div><label class="label">Confirm password</label><input v-model="form.password_confirmation" type="password" class="input" required /></div>
      </div>
      <p v-if="error" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ error }}</p>
      <div class="flex items-center justify-between">
        <RouterLink to="/login" class="text-sm text-brand-700 hover:underline">Already registered? Sign in</RouterLink>
        <button class="btn-primary" :disabled="busy">Create account</button>
      </div>
    </form>
  </div>
</template>
