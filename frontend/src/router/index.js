import { createRouter, createWebHistory } from 'vue-router'
import { useSessionStore } from '../stores/session'

/** Accepts only a path inside this app, so a crafted link cannot redirect elsewhere. */
export function safeRedirect(target) {
  return typeof target === 'string' && /^\/(?![/\\])/.test(target) ? target : '/'
}

// meta.guest: signed-out visitors only. meta.roles: these roles only.
// Every other page needs a signed-in account. The API still authorizes each request itself.
export const routes = [
  { path: '/', redirect: { name: 'reports' } },
  {
    path: '/sign-in',
    name: 'sign-in',
    component: () => import('../views/SignInView.vue'),
    meta: { guest: true, title: 'Sign in' },
  },
  {
    path: '/register',
    name: 'register',
    component: () => import('../views/RegisterView.vue'),
    meta: { guest: true, title: 'Create an account' },
  },
  {
    path: '/reports',
    name: 'reports',
    component: () => import('../views/ReportListView.vue'),
    meta: { title: 'Reports' },
  },
  {
    path: '/reports/new',
    name: 'report-new',
    component: () => import('../views/ReportFormView.vue'),
    meta: { roles: ['student'], title: 'Report an issue' },
  },
  {
    path: '/reports/:id(\\d+)',
    name: 'report',
    component: () => import('../views/ReportDetailView.vue'),
    meta: { title: 'Report details' },
  },
  {
    path: '/notifications',
    name: 'notifications',
    component: () => import('../views/NotificationsView.vue'),
    meta: { title: 'Notifications' },
  },
  {
    path: '/no-access',
    name: 'no-access',
    component: () => import('../views/NoAccessView.vue'),
    meta: { title: 'No access' },
  },
  {
    path: '/:rest(.*)*',
    name: 'not-found',
    component: () => import('../views/NotFoundView.vue'),
    meta: { title: 'Page not found', open: true },
  },
]

export async function guard(to) {
  const session = useSessionStore()
  await session.restore()
  if (to.meta.open || session.unreachable) return true
  if (to.meta.guest) return session.signedIn ? safeRedirect(to.query.redirect) : true
  if (!session.signedIn) {
    const query = to.fullPath === '/reports' ? {} : { redirect: to.fullPath }
    return { name: 'sign-in', query }
  }
  if (to.meta.roles && !to.meta.roles.includes(session.user.role)) {
    return { name: 'no-access', replace: true }
  }
  return true
}

export function buildRouter(history = createWebHistory()) {
  const router = createRouter({
    history,
    routes,
    scrollBehavior: (to, from, saved) => saved ?? { top: 0 },
  })
  router.beforeEach(guard)
  router.afterEach((to) => {
    document.title = `${to.meta.title} | CampusCare`
  })
  return router
}
