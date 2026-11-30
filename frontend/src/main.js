import { createPinia } from 'pinia'
import { createApp, watch } from 'vue'
import App from './App.vue'
import { setUnauthorizedHandler } from './lib/api'
import { startSync } from './lib/sync'
import { router } from './router'
import { useAuthStore } from './stores/auth'
import { useOrgStore } from './stores/org'
import './style.css'

const app = createApp(App)
app.use(createPinia())
app.use(router)

const auth = useAuthStore()
const org = useOrgStore()

setUnauthorizedHandler(async () => {
  // Token revoked/expired: sign out but keep queued changes on the device.
  await auth.logout()
  router.push('/login')
})

watch(() => auth.isAuthenticated, (yes) => {
  if (yes) {
    org.start()
    startSync()
    auth.refreshProfile()
  } else {
    org.stop()
  }
}, { immediate: true })

// Pick a sensible default scope once units arrive.
watch(() => org.units.length, () => org.defaultScope(auth.access.assignments))

app.mount('#app')
