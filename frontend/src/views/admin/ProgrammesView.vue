<script setup>
import { ref, onMounted } from 'vue'
import { ChevronLeft, Layout, Plus, Pencil, Trash2, RefreshCw } from '@lucide/vue'
import { useRouter, useRoute } from 'vue-router'
import api from '../../api/client'

const router = useRouter()
const route = useRoute()

const programmes = ref([])
const loading = ref(false)
const error = ref('')
const success = ref('')

const loadProgrammes = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/admin/programmes')
    programmes.value = res.data.programmes || []
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to load programmes.'
  } finally {
    loading.value = false
  }
}

const openCreateModal = () => {
  newProg.value = { code: '', name: '', level: 'PG', status: 'active' }
  showCreateModal.value = true
  progError.value = ''
}

const closeCreateModal = () => {
  showCreateModal.value = false
}

const saveProgramme = async () => {
  if (!newProg.value.code || !newProg.value.name) {
    progError.value = 'Code and name are required.'
    return
  }
  progLoading.value = true
  progError.value = ''
  try {
    await api.post('/admin/programmes', {
      code: newProg.value.code,
      name: newProg.value.name,
      level: newProg.value.level,
      status: newProg.value.status,
    })
    success.value = `Programme ${newProg.value.code} created.`
    closeCreateModal()
    loadProgrammes()
  } catch (err) {
    progError.value = err.response?.data?.message || 'Failed to create programme.'
  } finally {
    progLoading.value = false
  }
}

const deleteProgramme = async (prog) => {
  if (!window.confirm(`Delete programme ${prog.code}? This will also remove its structure.`)) return
  loading.value = true
  error.value = ''
  try {
    await api.delete(`/admin/programmes/${encodeURIComponent(prog.code)}`)
    success.value = `Programme ${prog.code} deleted.`
    loadProgrammes()
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to delete programme.'
  } finally {
    loading.value = false
  }
}

const goToStructure = (prog) => {
  router.push(`/admin/programmes/${encodeURIComponent(prog.code)}/structure`)
}

// Create modal state
const showCreateModal = ref(false)
const newProg = ref({ code: '', name: '', level: 'PG', status: 'active' })
const progLoading = ref(false)
const progError = ref('')

onMounted(loadProgrammes)
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-6xl mx-auto">
      <div class="mb-6 flex items-center gap-2">
        <button @click="router.push('/imports')" class="text-slate-500 hover:text-blue-600 flex items-center gap-1">
          <ChevronLeft class="w-4 h-4" />
          <span>Back to Data Import</span>
        </button>
        <button
          @click="openCreateModal"
          class="ml-auto flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium"
        >
          <Plus class="w-4 h-4" />
          <span>Add Programme</span>
        </button>
      </div>

      <h1 class="text-xl font-semibold text-slate-900 mb-2">Programme Management</h1>
      <p class="text-sm text-slate-500 mb-6">Manage programme structures. Click a programme to edit its subjects, credits, and prerequisites.</p>

      <div v-if="error" class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 border border-red-100 text-sm">{{ error }}</div>
      <div v-if="success" class="mb-4 p-3 rounded-lg bg-green-50 text-green-700 border border-green-100 text-sm">{{ success }}</div>

      <div v-if="loading" class="flex justify-center py-8">
        <span class="text-slate-500 text-sm">Loading programmes...</span>
      </div>

      <div v-if="!loading && programmes.length" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
        <table class="w-full text-sm border-collapse">
          <thead>
            <tr class="bg-slate-100 text-left text-slate-500 border-b border-slate-200">
              <th class="pb-3 font-medium">Code</th>
              <th class="pb-3 font-medium">Name</th>
              <th class="pb-3 font-medium">Level</th>
              <th class="pb-3 font-medium">Status</th>
              <th class="pb-3 font-medium text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in programmes" :key="p.code" class="border-b border-slate-100 hover:bg-slate-50/50 transition-colors">
              <td class="py-3 text-slate-700 font-medium">{{ p.code }}</td>
              <td class="py-3 text-slate-700">{{ p.name }}</td>
              <td class="py-3 text-slate-700">
                <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium"
                      :class="p.level === 'PG' ? 'bg-amber-50 text-amber-700 border border-amber-100' : 'bg-blue-50 text-blue-700 border border-blue-100'">
                  {{ p.level }}
                </span>
              </td>
              <td class="py-3 text-slate-700">
                <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium"
                      :class="p.status === 'active' ? 'bg-green-50 text-green-700 border border-green-100' : 'bg-red-50 text-red-700 border border-red-100'">
                  {{ p.status }}
                </span>
              </td>
              <td class="py-3 text-right">
                <button
                  @click="goToStructure(p)"
                  class="text-blue-600 hover:text-blue-800 text-sm font-medium underline underline-offset-4"
                >
                  Edit Structure
                </button>
                <button
                  @click="deleteProgramme(p)"
                  class="ml-3 text-slate-500 hover:text-red-700 text-sm"
                >
                  <Trash2 class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
        <div class="px-4 py-3 text-xs text-slate-500 border-t border-slate-100">
          {{ programmes.length }} programme(s)
        </div>
      </div>

      <div v-if="!loading && !programmes.length" class="py-8 text-center text-slate-500">
        No programmes found.
      </div>

      <!-- Create Programme Modal -->
      <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center">
        <div class="fixed inset-0 bg-black/40" @click="closeCreateModal" />
        <div class="relative z-10 bg-white rounded-xl shadow-2xl p-6 w-full max-w-md mx-4 transform scale-100">
          <div class="flex items-center gap-2 mb-4">
            <Plus class="w-5 h-5 text-blue-600" />
            <h2 class="text-lg font-semibold text-slate-900">Add Programme</h2>
          </div>
          <form @submit.prevent="saveProgramme" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-1">Programme Code</label>
              <input
                v-model="newProg.code"
                type="text"
                placeholder="e.g. DBA-ODL"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-1">Programme Name</label>
              <input
                v-model="newProg.name"
                type="text"
                placeholder="e.g. Doctor of Business Administration (ODL)"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
              />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Level</label>
                <select
                  v-model="newProg.level"
                  class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="UG">UG (Undergraduate)</option>
                  <option value="PG">PG (Postgraduate)</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
                <select
                  v-model="newProg.status"
                  class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </div>
            </div>
            <div v-if="progError" class="p-2 rounded-md bg-red-50 text-red-700 text-sm border border-red-100">{{ progError }}</div>
            <div class="flex gap-3 pt-4">
              <button
                type="button"
                @click="closeCreateModal"
                class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-700 font-medium rounded-lg py-2.5"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="progLoading"
                class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg py-2.5"
              >
                {{ progLoading ? 'Creating...' : 'Create Programme' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>