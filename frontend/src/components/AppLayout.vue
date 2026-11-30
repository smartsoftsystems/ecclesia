<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useOrgStore } from '../stores/org'
import SyncIndicator from './SyncIndicator.vue'
import UnitSelect from './UnitSelect.vue'

const auth = useAuthStore()
const org = useOrgStore()
const route = useRoute()
const router = useRouter()
const menuOpen = ref(false)

const ICONS = {
  home: 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z',
  tree: 'M12 3v4m0 0H6v4m6-4h6v4M6 11v2m12-2v2M4 13h4v4H4zm12 0h4v4h-4zM10 3h4v4h-4z',
  users: 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1m14-9a3 3 0 1 0 0-6m6 15v-1a4 4 0 0 0-3-3.87M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
  group: 'M17 20h5v-2a3 3 0 0 0-5.36-1.86M17 20H7m10 0v-2c0-.66-.13-1.28-.36-1.86M7 20H2v-2a3 3 0 0 1 5.36-1.86M7 20v-2c0-.66.13-1.28.36-1.86m0 0a5 5 0 0 1 9.28 0M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
  money: 'M12 8c-1.66 0-3 .9-3 2s1.34 2 3 2 3 .9 3 2-1.34 2-3 2m0-8c1.11 0 2.08.4 2.6 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.4-2.6-1M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
  project: 'M9 17V7m0 10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m0 10a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 7a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m0 10V7m0 10a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2',
  gift: 'M12 8v13m0-13V6a2 2 0 1 1 2 2h-2zm0 0V5.5A2.5 2.5 0 1 0 9.5 8H12zm-7 4h14M5 12a2 2 0 1 1 0-4h14a2 2 0 1 1 0 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7',
  megaphone: 'M11 5.88V19.24a1.76 1.76 0 0 1-3.42.59l-2.15-6.15M18 13a3 3 0 1 0 0-6M5.44 13.68A4 4 0 0 1 7 6h1.83C12.93 6 16.4 4.77 18 3v14c-1.6-1.77-5.07-3-9.17-3H7a4 4 0 0 1-1.56-.32z',
  book: 'M12 6.25v13m0-13C10.83 5.48 9.25 5 7.5 5S4.17 5.48 3 6.25v13C4.17 18.48 5.75 18 7.5 18s3.33.48 4.5 1.25m0-13C13.17 5.48 14.75 5 16.5 5c1.75 0 3.33.48 4.5 1.25v13C19.83 18.48 18.25 18 16.5 18c-1.75 0-3.33.48-4.5 1.25',
  calendar: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2z',
  help: 'M8.23 9a3.75 3.75 0 0 1 7.27 1.25c0 2.5-3.75 3.12-3.75 3.12M12 17h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
  key: 'M15 7a2 2 0 0 1 2 2m4 0a6 6 0 0 1-7.74 5.74L11 17H9v2H7v2H4a1 1 0 0 1-1-1v-2.59a1 1 0 0 1 .29-.7l5.97-5.97A6 6 0 1 1 21 9z',
  cog: 'M10.33 4.32c.43-1.76 2.93-1.76 3.35 0a1.72 1.72 0 0 0 2.57 1.06c1.54-.94 3.31.83 2.37 2.37a1.72 1.72 0 0 0 1.07 2.57c1.75.43 1.75 2.92 0 3.35a1.72 1.72 0 0 0-1.07 2.57c.94 1.54-.83 3.31-2.37 2.37a1.72 1.72 0 0 0-2.57 1.07c-.43 1.75-2.92 1.75-3.35 0a1.72 1.72 0 0 0-2.57-1.07c-1.54.94-3.31-.83-2.37-2.37a1.72 1.72 0 0 0-1.07-2.57c-1.75-.43-1.75-2.92 0-3.35a1.72 1.72 0 0 0 1.07-2.57c-.94-1.54.83-3.31 2.37-2.37 1 .6 2.3.07 2.57-1.06zM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
}

const nav = computed(() => [
  { to: '/', label: auth.isFaithfulOnly ? 'Home' : 'Dashboard', icon: 'home', show: true },
  { to: '/structure', label: 'Church Structure', icon: 'tree', show: auth.canAnywhere('structure.write') || auth.canAnywhere('members.read') },
  { to: '/members', label: 'Membership', icon: 'users', show: auth.canAnywhere('members.read') },
  { to: '/groups', label: 'Groups & SCCs', icon: 'group', show: !auth.isFaithfulOnly || auth.officialRefs.length },
  { to: '/finance', label: 'Finance', icon: 'money', show: auth.canAnywhere('finance.read') },
  { to: '/projects', label: 'Projects', icon: 'project', show: true },
  { to: '/giving', label: 'Giving & Donors', icon: 'gift', show: auth.canAnywhere('contributions.read') },
  { to: '/communications', label: 'Announcements & Events', icon: 'megaphone', show: true },
  { to: '/pastoral', label: 'Pastoral & Readings', icon: 'book', show: true },
  { to: '/bookings', label: 'Bookings', icon: 'calendar', show: true },
  { to: '/users', label: 'Users & Roles', icon: 'key', show: auth.canAnywhere('users.manage') },
  { to: '/settings', label: 'Sync & Settings', icon: 'cog', show: true },
  { to: '/help', label: 'Help & User Guide', icon: 'help', show: true },
].filter((n) => n.show))

// "?" in the header opens the guide at the section for the current screen.
const HELP_TOPICS = { '': 'dashboard', structure: 'structure', members: 'membership', families: 'membership', groups: 'groups', finance: 'finance',
  projects: 'projects', giving: 'giving', communications: 'announcements', pastoral: 'pastoral', bookings: 'bookings', settings: 'offline', users: 'users' }
const helpTopic = computed(() => HELP_TOPICS[route.path.split('/')[1] || ''] || 'start')

const isActive = (to) => (to === '/' ? route.path === '/' : route.path.startsWith(to))

async function logout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <div class="min-h-screen lg:flex">
    <!-- Sidebar -->
    <aside :class="['fixed inset-y-0 left-0 z-40 w-64 transform bg-brand-950 text-brand-100 transition lg:static lg:translate-x-0', menuOpen ? 'translate-x-0' : '-translate-x-full']">
      <div class="flex h-16 items-center gap-2.5 px-5">
        <svg viewBox="0 0 64 64" class="h-8 w-8"><rect width="64" height="64" rx="14" fill="#4338ca" /><path d="M29 10h6v10h10v6H35v28h-6V26H19v-6h10z" fill="#fbbf24" /></svg>
        <div><p class="font-semibold text-white">Ecclesia</p><p class="text-[11px] text-brand-200">Church Management</p></div>
      </div>
      <nav class="space-y-0.5 px-3 py-2">
        <RouterLink v-for="n in nav" :key="n.to" :to="n.to" @click="menuOpen = false"
          :class="['flex items-center gap-3 rounded-lg px-3 py-2 text-sm', isActive(n.to) ? 'bg-brand-800 text-white' : 'text-brand-100 hover:bg-brand-900']">
          <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" :d="ICONS[n.icon]" /></svg>
          {{ n.label }}
        </RouterLink>
      </nav>
      <div class="absolute inset-x-0 bottom-0 border-t border-brand-900 p-4 text-xs">
        <p class="truncate font-medium text-white">{{ auth.user?.name }}</p>
        <p class="truncate text-brand-200">{{ auth.isSuperAdmin ? 'System administrator' : auth.access.assignments.map((a) => a.role + ' · ' + a.unit_name).join(', ') }}</p>
        <button class="mt-2 text-gold-400 hover:underline" @click="logout">Sign out</button>
      </div>
    </aside>
    <div v-if="menuOpen" class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden" @click="menuOpen = false" />

    <!-- Main -->
    <div class="min-w-0 flex-1">
      <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
        <button class="btn-ghost -ml-2 lg:hidden" aria-label="Menu" @click="menuOpen = true">
          <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>
        <div v-if="!auth.isFaithfulOnly" class="flex min-w-0 flex-1 items-center gap-2">
          <span class="hidden text-xs font-medium text-slate-500 sm:inline">Viewing</span>
          <UnitSelect class="max-w-xs !py-1.5" :model-value="org.scope?.id" @update:model-value="org.setScope" />
        </div>
        <div v-else class="flex-1 truncate text-sm font-medium text-slate-700">{{ org.name(auth.user?.home_unit_id) }}</div>
        <SyncIndicator />
        <RouterLink v-if="route.path !== '/help'" :to="{ path: '/help', query: { topic: helpTopic } }" class="btn-ghost -mr-2 !px-2" title="Help for this page" aria-label="Help for this page">
          <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.help" /></svg>
        </RouterLink>
      </header>
      <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
        <RouterView />
      </main>
    </div>
  </div>
</template>
