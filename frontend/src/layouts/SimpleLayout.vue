<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterView, useRoute, useRouter } from 'vue-router'
import { Upload, ChevronLeft, ChevronRight, LogOut, User, Settings, Lock, History, Layout } from '@lucide/vue'
import { usePageSectionsStore } from '../stores/pageSections'
import api from '../api/client'

const router = useRouter()
const collapsed = ref(false)
const route = useRoute()
const pageSections = usePageSectionsStore()
const activeSection = ref('')
const user = ref({})
const loading = ref(false)

// Sidebar section list for the Data Import page. Visibility comes from
// the pageSections store, so Step 3 sections (Exam Results, Programme
// Progress, Study Plan) only show up after a grade file is uploaded.
const SECTION_LINKS = [
  { id: 'section-upload', label: 'Upload & Preview', key: 'upload' },
  { id: 'section-compare', label: 'Plan vs Actual', key: 'compare' },
  { id: 'section-email-draft', label: 'Email Draft', key: 'emailDraft' },
  { id: 'section-exam', label: 'Exam Results', key: 'exam' },
  { id: 'section-progress', label: 'Programme Progress', key: 'progress' },
  { id: 'section-study-plan', label: 'Study Plan', key: 'studyPlan' },
]
const visibleSections = computed(() => SECTION_LINKS.filter(s => pageSections.visible[s.key]))
const scrollToSection = (id) => {
  activeSection.value = id
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const settingsNav = computed(() => [
  { label: 'Change Password', to: '/change-password', icon: Settings },
  ...(user.value?.role === 'admin' ? [
    { label: 'User Management', to: '/admin/users-management', icon: Lock },
    { label: 'Audit Log', to: '/admin/audit-log', icon: History },
  ] : []),
])

const siteTitle = 'Plan vs Actual Comparison'

const loadUser = async () => {
  const token = localStorage.getItem('token')
  if (!token) return
  loading.value = true
  try {
    const res = await api.get('/me')
    user.value = res.data.user
    } catch {
    localStorage.removeItem('token')
    user.value = {}
    router.push('/login')
  } finally {
    loading.value = false
  }
}

const logout = async () => {
  loading.value = true
  try {
    await api.post('/logout').catch(() => {})
  } finally {
    localStorage.removeItem('token')
    user.value = null
    loading.value = false
    router.push('/login')
  }
}

onMounted(loadUser)
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <!-- Collapsible Sidebar (fixed position) -->
    <aside :class="collapsed ? 'w-16' : 'w-64'" class="bg-slate-900 text-white flex flex-col shrink-0 fixed top-0 bottom-0 left-0 z-50 transition-all duration-300">
      <!-- Site title header -->
      <div class="px-3 py-4 border-b border-slate-800 flex items-center gap-2" :class="collapsed ? 'justify-center' : 'justify-between'">
        <div v-if="!collapsed" class="min-w-0 flex flex-col">
          <div class="font-bold text-lg leading-tight tracking-tight">{{ siteTitle }}</div>
        </div>
        <button @click="collapsed = !collapsed" class="p-2 rounded-md hover:bg-slate-800 text-slate-300 shrink-0" :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'">
          <component :is="collapsed ? ChevronRight : ChevronLeft" class="w-5 h-5" />
        </button>
      </div>

      <!-- Navigation -->
      <nav class="flex-1 p-1 space-y-0.5">
        <!-- Data Import -->
        <router-link
          to="/imports"
          title="Data Import"
          class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 text-slate-200 transition-colors"
          :class="[
            collapsed ? 'justify-center px-2' : '',
            route.path === '/imports' ? 'bg-blue-700 text-white' : 'text-slate-300 hover:text-white'
          ]"
          exact-active-class="bg-blue-700 text-white"
        >
          <Upload class="w-5 h-5 shrink-0" />
          <span v-if="!collapsed" class="text-sm">Data Import</span>
        </router-link>

        <!-- Page sections (only when files have been uploaded) -->
        <div v-if="!collapsed && route.path === '/imports' && visibleSections.length" class="pt-1 pb-1">
          <div class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Sections</div>
          <button
            v-for="section in visibleSections"
            :key="section.id"
            @click="scrollToSection(section.id)"
            class="flex w-full items-center px-3 py-2 rounded-lg text-left text-sm transition-colors"
            :class="activeSection === section.id ? 'bg-blue-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
          >
            {{ section.label }}
          </button>
        </div>

        <!-- Load History (pushed below sections when they appear) -->
        <router-link
          to="/load-history"
          title="Load History"
          class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 text-slate-200 transition-colors"
          :class="[
            collapsed ? 'justify-center px-2' : '',
            route.path === '/load-history' ? 'bg-blue-700 text-white' : 'text-slate-300 hover:text-white'
          ]"
          exact-active-class="bg-blue-700 text-white"
        >
          <History class="w-5 h-5 shrink-0" />
          <span v-if="!collapsed" class="text-sm">Load History</span>
        </router-link>
      </nav>

      <!-- Account & logout -->
      <div class="p-1 space-y-0.5 shrink-0">
        <div v-if="!collapsed" class="px-3 pt-2 pb-3 border-t border-slate-800">
          <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-full bg-slate-800 flex items-center justify-center text-white text-xs font-medium">
              {{ user?.name?.charAt(0) || 'A' }}
            </div>
            <div class="min-w-0 flex-1">
              <div class="text-sm font-medium text-slate-200 truncate">{{ user?.name || 'User' }}</div>
              <div class="text-xs text-slate-400 truncate">{{ user?.username || '' }}</div>
            </div>
          </div>
        </div>

        <!-- Settings -->
        <div v-if="!collapsed" class="px-3 py-2">
          <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mb-2">Settings</div>
          <router-link
            v-for="item in settingsNav"
            :key="item.label"
            :to="item.to"
            class="flex w-full items-center gap-3 px-3 py-2 rounded-lg text-left text-sm transition-colors"
            :class="route.path === item.to ? 'bg-blue-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
          >
            <component :is="item.icon" class="w-5 h-5 shrink-0" />
            <span>{{ item.label }}</span>
          </router-link>
        </div>

        <button
          @click="logout"
          :disabled="loading"
          class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-sm text-slate-300 hover:bg-slate-800 hover:text-white transition-colors disabled:opacity-50"
          :title="loading ? 'Signing out...' : 'Logout'"
        >
          <LogOut class="w-4 h-4" />
          <span v-if="!collapsed">Logout</span>
          <span v-if="collapsed && loading">Signing out...</span>
        </button>
      </div>
    </aside>

    <!-- Main Content -->
    <div :class="collapsed ? 'ml-16' : 'ml-64'" class="flex flex-col min-h-screen">
      <main class="flex-1 p-4 lg:p-6 overflow-y-auto">
        <RouterView />
      </main>

          <footer class="px-4 lg:px-6 py-8 flex items-center gap-4 text-xs" style="background: linear-gradient(to right, #2f72dc, #2f72dc); color: #eff2f3;">
        <div class="flex-1">
          Persiaran Perdana BBN Putra Nilai,<br />
          71800 Nilai,<br />
          Negeri Sembilan
        </div>
        <div class="text-center font-medium">&copy;COPYRIGHT - CONTINUING LEARNING CENTRE 2026</div>
        <div class="flex-1 flex justify-end">
          
        </div>

      </footer>
    </div>
  </div>
</template>

<style scoped>
/* Ensure router-link active styling works */
.router-link-active {
  background-color: rgba(59, 130, 246, 0.2);
  color: #fff;
}
</style>
