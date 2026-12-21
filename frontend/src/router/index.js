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
import ProgrammesView from '../views/admin/ProgrammesView.vue'
import ProgrammeStructureView from '../views/admin/ProgrammeStructureView.vue'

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
        { path: 'admin/programmes', name: 'admin-programmes', component: ProgrammesView, meta: { title: 'Programme Management', requiresAuth: true, requiresAdmin: true } },
        { path: 'admin/programmes/:code/structure', name: 'admin-programme-structure', component: ProgrammeStructureView, meta: { title: 'Programme Structure', requiresAuth: true, requiresAdmin: true } },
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
  const token = localStorage.getItem('token')
  const requiresAuth = to.matched.some((route) => route.meta.requiresAuth)
  const requiresAdmin = to.matched.some((route) => route.meta.requiresAdmin)

  if (requiresAuth && !token) {
    return next('/login')
  }

  if (to.path === '/login' && token) {
    return next('/imports')
  }

  if (token && requiresAdmin) {
    // Fetch user to check admin role
    try {
      const api = (await import('../api/client')).default
      const res = await api.get('/me')
      const role = res.data.user?.role
      if (role !== 'admin') {
        return next('/imports')
      }
    } catch {
      localStorage.removeItem('token')
      return next('/login')
    }
  }

  next()
})

export default router
