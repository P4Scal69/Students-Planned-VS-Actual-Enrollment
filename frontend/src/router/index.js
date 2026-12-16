import { createRouter, createWebHistory } from 'vue-router'
import SimpleLayout from '../layouts/SimpleLayout.vue'
import TcmsImportView from '../views/admin/enrolment/TcmsImportView.vue'
import LoginView from '../views/auth/LoginView.vue'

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
      ],
    },
    {
      path: '/login',
      name: 'login',
      component: LoginView,
      meta: { title: 'Sign in' },
    },
    { path: '/:pathMatch(.*)*', redirect: '/imports' },
  ],
})

router.beforeEach((to, from, next) => {
  const token = localStorage.getItem('token')
  const requiresAuth = to.matched.some((route) => route.meta.requiresAuth)

  if (requiresAuth && !token) {
    return next('/login')
  }

  if (to.path === '/login' && token) {
    return next('/imports')
  }

  next()
})

export default router
