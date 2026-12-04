import { createRouter, createWebHistory } from 'vue-router'
import SimpleLayout from '../layouts/SimpleLayout.vue'
import TcmsImportView from '../views/admin/enrolment/TcmsImportView.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      component: SimpleLayout,
      children: [
        { path: '', redirect: '/imports' },
        { path: 'imports', name: 'imports', component: TcmsImportView, meta: { title: 'Plan vs Actual Comparison' } },
      ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/imports' },
  ],
})

export default router
