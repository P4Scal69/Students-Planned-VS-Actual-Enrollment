import { ref } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import SimpleLayout from '../layouts/SimpleLayout.vue'
import TcmsImportView from '../views/admin/enrolment/TcmsImportView.vue'
import LoadHistoryView from '../views/admin/enrolment/LoadHistoryView.vue'
import LoginView from '../views/auth/LoginView.vue'
import RegisterView from '../views/auth/RegisterView.vue'
import ForgotPasswordView from '../views/auth/ForgotPasswordView.vue'
import ChangePasswordView from '../views/auth/ChangePassword.vue'
import AdminPasswordManagementView from '../views/auth/AdminPasswordManagement.vue'
import AuditLogView from '../views/admin/AuditLogView.vue'

export const isNavigating = ref(false)
let cached = { token: null, role: null }

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      component: SimpleLayout,
      meta: { requiresAuth: true },
      children: [
        { path: '', redirect: '/imports' },
        { path: 'imports', name: 'imports', component: TcmsImportView, meta: { title: 'Plan vs Actual Comparison', requiresAuth: true } },
        { path: 'load-history', name: 'load-history', component: LoadHistoryView, meta: { title: 'Load History', requiresAuth: true } },
        { path: 'change-password', name: 'change-password', component: ChangePasswordView, meta: { title: 'Change Password', requiresAuth: true } },
        { path: 'admin/users-management', name: 'admin-users-management', component: AdminPasswordManagementView, meta: { title: 'User Management', requiresAuth: true, requiresAdmin: true } },
        { path: 'admin/audit-log', name: 'admin-audit-log', component: AuditLogView, meta: { title: 'Audit Log', requiresAuth: true, requiresAdmin: true } },
      ],
    },
    {
      path: '/login',
      name: 'login',
      component: LoginView,
      meta: { title: 'Sign in' },
    },
    {
      path: '/register',
      name: 'register',
      component: RegisterView,
      meta: { title: 'Create Account' },
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: ForgotPasswordView,
      meta: { title: 'Forgot Password' },
    },
    { path: '/:pathMatch(.*)*', redirect: '/imports' },
  ],
})

router.beforeEach(async (to, from, next) => {
  isNavigating.value = true
  const token = localStorage.getItem('token')
  const requiresAuth = to.matched.some((route) => route.meta.requiresAuth)
  const requiresAdmin = to.matched.some((route) => route.meta.requiresAdmin)

  if (requiresAuth && !token) return next('/login')
  if (to.path === '/login' && token) return next('/imports')

  if (token && requiresAdmin) {
    // Only ask the server once per login
    if (cached.token !== token) {
      try {
        const api = (await import('../api/client')).default
        const res = await api.get('/me')
        cached = { token, role: res.data.user?.role }
      } catch {
        localStorage.removeItem('token')
        return next('/login')
      }
    }
    if (cached.role !== 'admin') return next('/imports')
  }

  next()
})

router.afterEach(() => { isNavigating.value = false })
router.onError(() => { isNavigating.value = false })

export default router
