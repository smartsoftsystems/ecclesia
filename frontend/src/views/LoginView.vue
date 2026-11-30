<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { errorMessage } from '../lib/api'
import { apiBaseUrl, setApiBaseUrl } from '../lib/config'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const login = ref('')
const password = ref('')
const error = ref('')
const busy = ref(false)
const showServer = ref(false)
const server = ref(apiBaseUrl())

async function submit() {
  error.value = ''
  busy.value = true
  try {
    await auth.login(login.value, password.value)
    router.push('/')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}
function saveServer() {
  setApiBaseUrl(server.value === '/api' ? null : server.value)
  showServer.value = false
}
const demo = [['admin', 'System admin'], ['diocese', 'Diocese admin'], ['priest', 'Parish priest'], ['treasurer', 'Parish treasurer'], ['youth.treasurer', 'Group treasurer'], ['faithful', 'Faithful']]
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-gradient-to-br from-brand-950 via-brand-900 to-brand-800 px-4 py-10">
    <div class="w-full max-w-md">
      <div class="mb-6 text-center text-white">
        <svg viewBox="0 0 64 64" class="mx-auto h-14 w-14"><rect width="64" height="64" rx="14" fill="#4338ca" /><path d="M29 10h6v10h10v6H35v28h-6V26H19v-6h10z" fill="#fbbf24" /></svg>
        <h1 class="mt-3 text-2xl font-semibold">Ecclesia</h1>
        <p class="text-sm text-brand-200">Church management that works offline</p>
      </div>
      <form class="card space-y-4 p-6" @submit.prevent="submit">
        <div><label class="label">Email or phone</label><input v-model="login" class="input" autocomplete="username" required /></div>
        <div><label class="label">Password</label><input v-model="password" type="password" class="input" autocomplete="current-password" required /></div>
        <p v-if="error" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ error }}</p>
        <button class="btn-primary w-full" :disabled="busy">{{ busy ? 'Signing in…' : 'Sign in' }}</button>
        <div class="flex justify-between text-sm">
          <RouterLink to="/register" class="text-brand-700 hover:underline">New member? Register</RouterLink>
          <span class="flex gap-3"><RouterLink to="/guide" class="text-slate-500 hover:underline">User guide</RouterLink>
          <button type="button" class="text-slate-500 hover:underline" @click="showServer = !showServer">Server settings</button></span>
        </div>
        <div v-if="showServer" class="rounded-lg bg-slate-50 p-3">
          <label class="label">API server URL</label>
          <div class="flex gap-2"><input v-model="server" class="input" placeholder="https://church.example.org/api" /><button type="button" class="btn-secondary" @click="saveServer">Save</button></div>
          <p class="mt-1 text-xs text-slate-500">For the mobile and desktop apps. Use “/api” when the app is served by the church server.</p>
        </div>
      </form>
      <div class="mt-4 rounded-xl bg-white/10 p-4 text-xs text-brand-100">
        <p class="mb-2 font-medium text-white">Demo accounts (password: <code>password</code>)</p>
        <div class="flex flex-wrap gap-1.5">
          <button v-for="[u, l] in demo" :key="u" type="button" class="rounded bg-white/10 px-2 py-1 hover:bg-white/20" @click="login = `${u}@church.test`; password = 'password'">{{ l }}</button>
        </div>
      </div>
    </div>
  </div>
</template>
