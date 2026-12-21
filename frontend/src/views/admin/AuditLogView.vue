<script setup>
import { ref, onMounted } from 'vue'
import { ChevronLeft, RefreshCw } from '@lucide/vue'
import { useRouter } from 'vue-router'
import api from '../../api/client'

const router = useRouter()

const logs = ref([])
const loading = ref(false)
const error = ref('')

const loadLogs = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/admin/audit-logs')
    logs.value = res.data.logs?.data || []
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to load audit log.'
  } finally {
    loading.value = false
  }
}

const formatTime = (value) => {
  if (!value) return '—'
  return new Date(value).toLocaleString()
}

const actorName = (log) => {
  if (!log.actor) return 'System'
  return log.actor?.username || log.actor?.name || 'System'
}

const detailsText = (log) => {
  if (!log.details) return '—'
  try {
    return JSON.stringify(log.details)
  } catch {
    return '—'
  }
}

onMounted(loadLogs)
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-7xl mx-auto">
      <div class="mb-6 flex items-center gap-2">
        <button @click="router.push('/admin/users-management')" class="text-slate-500 hover:text-blue-600 flex items-center gap-1">
          <ChevronLeft class="w-4 h-4" />
          <span>Back to User Management</span>
        </button>
        <button
          @click="loadLogs"
          :disabled="loading"
          class="ml-auto flex items-center gap-1 text-slate-500 hover:text-blue-600"
        >
          <RefreshCw class="w-4 h-4" />
          <span>Refresh</span>
        </button>
      </div>

      <div class="bg-white border border-slate-200 rounded-xl shadow-sm p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4">
          <div>
            <h1 class="text-xl font-semibold text-slate-900">Audit Log</h1>
            <p class="text-sm text-slate-500">Log of admin actions, password changes, and login attempts.</p>
          </div>
          <span class="text-xs font-medium text-slate-400 bg-slate-100 px-2 py-1 rounded">
            Showing latest {{ logs.length }} events
          </span>
        </div>

        <div v-if="error" class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 border border-red-100 text-sm">
          {{ error }}
        </div>

        <div v-if="loading" class="flex justify-center py-8">
          <span class="text-slate-500 text-sm">Loading...</span>
        </div>

        <table v-if="!loading && logs.length" class="w-full text-sm border-collapse">
          <thead>
            <tr class="text-left text-slate-500 border-b border-slate-200">
              <th class="pb-3 font-medium">Time</th>
              <th class="pb-3 font-medium">Actor</th>
              <th class="pb-3 font-medium">Action</th>
              <th class="pb-3 font-medium">Target</th>
              <th class="pb-3 font-medium w-1/3">Details</th>
              <th class="pb-3 font-medium">IP</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="log in logs" :key="log.id" class="border-b border-slate-100 hover:bg-slate-50/50 transition-colors">
              <td class="py-3 text-slate-600 font-medium">{{ formatTime(log.created_at) }}</td>
              <td class="py-3 text-slate-700">{{ actorName(log) }}</td>
              <td class="py-3 text-slate-700 font-medium capitalize">{{ log.action }}</td>
              <td class="py-3 text-slate-700">{{ log.target_username || '—' }}</td>
              <td class="py-3 text-slate-600 font-mono text-xs whitespace-pre-wrap">{{ detailsText(log) }}</td>
              <td class="py-3 text-slate-600 font-mono text-xs">{{ log.ip || '—' }}</td>
            </tr>
          </tbody>
        </table>
        <div v-if="!loading && !logs.length" class="py-8 text-center text-slate-500">
          No audit events yet.
        </div>
      </div>
    </div>
  </div>
</template>