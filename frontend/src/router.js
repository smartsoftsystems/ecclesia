import { createRouter, createWebHashHistory, createWebHistory } from 'vue-router'
import { useAuthStore } from './stores/auth'

const hash = import.meta.env.VITE_ROUTER === 'hash' || location.protocol === 'file:'

const routes = [
  { path: '/login', component: () => import('./views/LoginView.vue'), meta: { guest: true } },
  { path: '/register', component: () => import('./views/RegisterView.vue'), meta: { guest: true } },
  { path: '/guide', component: () => import('./views/HelpView.vue'), meta: { public: true, standalone: true } },
  {
    path: '/',
    component: () => import('./components/AppLayout.vue'),
    children: [
      { path: '', component: () => import('./views/DashboardView.vue') },
      { path: 'structure', component: () => import('./views/StructureView.vue') },
      { path: 'members', component: () => import('./views/MembersView.vue') },
      { path: 'members/:id', component: () => import('./views/MemberDetailView.vue') },
      { path: 'families/:id', component: () => import('./views/FamilyDetailView.vue') },
      { path: 'groups', component: () => import('./views/GroupsView.vue') },
      { path: 'groups/:type(group|scc)/:id', component: () => import('./views/GroupDetailView.vue') },
      { path: 'finance', component: () => import('./views/FinanceView.vue') },
      { path: 'finance/accounts/:id', component: () => import('./views/AccountView.vue') },
      { path: 'projects', component: () => import('./views/ProjectsView.vue') },
      { path: 'projects/:id', component: () => import('./views/ProjectDetailView.vue') },
      { path: 'giving', component: () => import('./views/GivingView.vue') },
      { path: 'giving/:id', component: () => import('./views/CampaignView.vue') },
      { path: 'communications', component: () => import('./views/CommunicationsView.vue') },
      { path: 'pastoral', component: () => import('./views/PastoralView.vue') },
      { path: 'bookings', component: () => import('./views/BookingsView.vue') },
      { path: 'settings', component: () => import('./views/SettingsView.vue') },
      { path: 'users', component: () => import('./views/UsersView.vue') },
      { path: 'help', component: () => import('./views/HelpView.vue') },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

export const router = createRouter({
  history: hash ? createWebHashHistory() : createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach((to) => {
  const auth = useAuthStore()
  if (to.meta.public) return
  if (!to.meta.guest && !auth.isAuthenticated) return '/login'
  if (to.meta.guest && auth.isAuthenticated) return '/'
})
