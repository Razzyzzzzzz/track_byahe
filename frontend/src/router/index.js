import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '@/stores/auth'

const routes = [
  { path: '/', name: 'landing', component: () => import('@/pages/Landing.vue'), meta: { bare: true } },
  { path: '/login', name: 'login', component: () => import('@/pages/Login.vue'), meta: { bare: true, guest: true } },
  { path: '/register', name: 'register', component: () => import('@/pages/Register.vue'), meta: { bare: true, guest: true } },
  { path: '/share/:token', name: 'share', component: () => import('@/pages/SharedRide.vue'), meta: { bare: true } },

  {
    path: '/', component: () => import('@/layouts/AppLayout.vue'),
    children: [
      { path: 'map', name: 'map', component: () => import('@/pages/LiveMap.vue'), meta: { full: true } },
      { path: 'find', name: 'find', component: () => import('@/pages/RouteFinder.vue'), meta: { full: true } },
      { path: 'routes/:id', name: 'route', component: () => import('@/pages/RouteDetails.vue'), props: true, meta: { full: true } },
      { path: 'stops/:id', name: 'stop', component: () => import('@/pages/StopDetails.vue'), props: true },
      { path: 'favorites', name: 'favorites', component: () => import('@/pages/Favorites.vue'), meta: { auth: true } },
      { path: 'notifications', name: 'notifications', component: () => import('@/pages/Notifications.vue'), meta: { auth: true } },
      { path: 'profile', name: 'profile', component: () => import('@/pages/Profile.vue'), meta: { auth: true } },
      { path: 'report', name: 'report', component: () => import('@/pages/ReportIssue.vue'), meta: { auth: true } },
      { path: 'driver', name: 'driver', component: () => import('@/pages/DriverDashboard.vue'), meta: { auth: true, roles: ['driver'] } },
      { path: 'driver/history', name: 'driver-history', component: () => import('@/pages/DriverHistory.vue'), meta: { auth: true, roles: ['driver'] } },
      { path: 'operator', name: 'operator', component: () => import('@/pages/OperatorDashboard.vue'), meta: { auth: true, roles: ['operator', 'admin'] } },
    ],
  },
  {
    path: '/admin', component: () => import('@/layouts/AdminLayout.vue'), meta: { auth: true, roles: ['admin'] },
    children: [
      { path: '', name: 'admin', component: () => import('@/pages/AdminDashboard.vue') },
      { path: 'routes', name: 'admin-routes', component: () => import('@/pages/AdminRoutesEditor.vue') },
      { path: 'people', name: 'admin-people', component: () => import('@/pages/AdminUsers.vue') },
      { path: 'reports', name: 'admin-reports', component: () => import('@/pages/AdminReports.vue') },
      { path: 'analytics', name: 'admin-analytics', component: () => import('@/pages/AdminAnalytics.vue') },
      { path: 'trips', name: 'admin-trips', component: () => import('@/pages/AdminTrips.vue') },
      { path: 'announcements', name: 'admin-announcements', component: () => import('@/pages/AdminAnnouncements.vue') },
      { path: 'settings', name: 'admin-settings', component: () => import('@/pages/AdminSettings.vue') },
    ],
  },
  { path: '/:pathMatch(.*)*', name: '404', component: () => import('@/pages/NotFound.vue'), meta: { bare: true } },
]

const router = createRouter({ history: createWebHistory(), routes, scrollBehavior: () => ({ top: 0 }) })

router.beforeEach(async (to) => {
  const auth = useAuth()
  await auth.init()
  const need = to.matched.some((r) => r.meta.auth)
  const roles = to.matched.flatMap((r) => r.meta.roles || [])
  if (need && !auth.user) return { name: 'login', query: { next: to.fullPath } }
  if (roles.length && !roles.includes(auth.role)) return auth.user ? { path: auth.home } : { name: 'login' }
  if (to.meta.guest && auth.user) return { path: auth.home }
  if (to.name === 'landing' && auth.user) return { path: auth.home }
})
export default router
