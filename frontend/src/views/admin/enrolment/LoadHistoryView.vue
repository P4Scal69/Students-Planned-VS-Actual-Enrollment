<script setup>
import { ref, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { Clock, Trash2, RefreshCw, Play, Edit2, Save, X } from '@lucide/vue'
import api from '../../../api/client'

const router = useRouter()
const route = useRoute()

const histories = ref([])
const loading = ref(false)
const deleting = ref(null)
const savingNote = ref(null)
const editingNoteId = ref(null)
const noteText = ref('')
const error = ref('')
const message = ref('')

const loadHistories = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/admin/load-histories')
    histories.value = res.data.histories || []
  } catch (e) {
    error.value = e.message || 'Failed to load history'
    histories.value = []
  } finally {
    loading.value = false
  }
}

const reloadIntoComparison = (id) => {
  router.push({ path: '/imports', query: { ...route.query, reload: id } })
}

const deleteHistory = async (id) => {
  if (!window.confirm('Delete this saved comparison?')) return
  deleting.value = id
  try {
    await api.delete(`/admin/load-histories/${id}`)
    message.value = 'Load history deleted.'
    await loadHistories()
  } catch (e) {
    error.value = e.message || 'Failed to delete history.'
  } finally {
    deleting.value = null
  }
}

const startEditNote = (history) => {
  editingNoteId.value = history.id
  noteText.value = history.notes || ''
  error.value = ''
}

const cancelEditNote = () => {
  editingNoteId.value = null
  noteText.value = ''
}

const saveNote = async (id) => {
  savingNote.value = id
  try {
    const res = await api.patch(`/admin/load-histories/${id}`, { notes: noteText.value })
    const updated = histories.find(h => h.id === id)
    if (updated) {
      updated.notes = res.data.history?.notes ?? noteText.value
    }
    message.value = 'Note saved.'
    editingNoteId.value = null
    noteText.value = ''
  } catch (e) {
    error.value = e.message || 'Failed to save note.'
  } finally {
    savingNote.value = null
  }
}

const formatDate = (iso) => {
  if (!iso) return '-'
  try {
    return new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch {
    return iso
  }
}

const fileList = (gradeFileName, planFileName) => {
  const files = []
  if (gradeFileName) {
    gradeFileName.split(', ').forEach(f => { if (f.trim()) files.push({ label: f.trim(), type: 'grade' }) })
  }
  if (planFileName) {
    planFileName.split(', ').forEach(f => { if (f.trim()) files.push({ label: f.trim(), type: 'plan' }) })
  }
  return files
}

onMounted(loadHistories)
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 md:p-10">
    <div class="max-w-4xl mx-auto">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-slate-900">Load History</h1>
          <p class="text-slate-600 text-sm">Previously saved Plan vs Actual comparisons.</p>
        </div>
        <button
          @click="loadHistories"
          :disabled="loading"
          class="flex items-center gap-2 px-3 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 disabled:opacity-60 transition-colors"
        >
          <RefreshCw class="w-4 h-4" />
          <span>Refresh</span>
        </button>
      </div>

      <div v-if="error" class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4 mb-6 text-sm">
        {{ error }}
      </div>

      <div v-if="message" class="bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-lg p-4 mb-6 text-sm">
        {{ message }}
      </div>

      <div v-if="loading" class="flex items-center justify-center py-12 text-slate-500 text-sm">
        <div class="w-5 h-5 border-2 border-indigo-600 border-t-transparent rounded-full animate-spin"></div>
        <span class="ml-2">Loading saved comparisons...</span>
      </div>

      <div v-else-if="histories.length === 0" class="bg-white border border-slate-200 rounded-lg p-12 text-center">
        <div class="w-10 h-10 text-slate-300 mx-auto mb-3">
          <Clock class="w-5 h-5" />
        </div>
        <h3 class="text-lg font-medium text-slate-900 mb-2">No saved comparisons yet</h3>
        <p class="text-slate-600 text-sm mb-4">Run a Plan vs Actual comparison on the Data Import page to save it here.</p>
        <router-link to="/imports" class="px-4 py-2 bg-blue-900 text-white rounded hover:bg-blue-800 text-sm font-medium transition-colors">
          Go to Data Import
        </router-link>
      </div>

      <div v-else class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-100 text-slate-600">
            <tr>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Programme</th>
              <th class="px-4 py-3 font-medium">Files</th>
              <th class="px-4 py-3 font-medium">Notes</th>
              <th class="px-4 py-3 font-medium">Saved</th>
              <th class="px-4 py-3 font-medium text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="h in histories" :key="h.id" class="hover:bg-slate-50 transition-colors">
              <td class="px-4 py-3">
                <div class="font-medium text-slate-900 truncate max-w-[200px]">{{ h.name }}</div>
              </td>
              <td class="px-4 py-3 text-slate-600">
                {{ h.selected_programme || '—' }}
              </td>
              <td class="px-4 py-3 text-slate-600">
                <div v-if="fileList(h.grade_file_name, h.plan_file_name).length" class="text-xs space-y-1">
                  <ol class="list-decimal list-inside pl-2 text-slate-600 space-y-0.5">
                    <li v-for="(f, idx) in fileList(h.grade_file_name, h.plan_file_name)" :key="idx">
                      {{ f.label }}
                    </li>
                  </ol>
                </div>
                <div v-else class="text-xs text-slate-400">—</div>
              </td>
              <td class="px-4 py-3">
                <div v-if="editingNoteId.value === h.id" class="flex flex-col gap-1">
                  <textarea
                    v-model="noteText.value"
                    rows="2"
                    class="w-full px-2 py-1.5 border border-slate-300 rounded text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none resize-none"
                    :placeholder="'Add a note for ' + h.name"
                  ></textarea>
                  <div class="flex items-center gap-2">
                    <button
                      @click="saveNote(h.id)"
                      :disabled="savingNote.value === h.id"
                      class="px-3 py-1 bg-blue-900 text-white rounded text-xs hover:bg-blue-800 disabled:opacity-60 flex items-center gap-1"
                    >
                      <Save class="w-3 h-3" /> Save
                    </button>
                    <button
                      @click="cancelEditNote"
                      class="px-3 py-1 text-slate-500 hover:text-red-600 rounded text-xs hover:bg-red-50 flex items-center gap-1"
                    >
                      <X class="w-3 h-3" /> Cancel
                    </button>
                  </div>
                </div>
                <div v-else class="flex items-center gap-2">
                  <span class="text-sm text-slate-600 truncate max-w-[220px]">
                    {{ h.notes || 'Add a note...' }}
                  </span>
                  <button
                    @click="startEditNote(h)"
                    class="text-slate-400 hover:text-blue-600 p-1 rounded hover:bg-blue-50 flex-shrink-0"
                    title="Edit note"
                  >
                    <Edit2 class="w-3 h-3" />
                  </button>
                </div>
              </td>
              <td class="px-4 py-3 text-slate-600">{{ formatDate(h.updated_at) }}</td>
              <td class="px-4 py-3 text-right">
                <button
                  @click="reloadIntoComparison(h.id)"
                  :disabled="loading || deleting === h.id"
                  class="w-20 h-10 bg-blue-900 text-white rounded text-[10px] font-medium hover:bg-blue-800 disabled:opacity-60 transition-colors flex items-center justify-center gap-1 flex-shrink-0"
                  title="Reload into comparison"
                >
                  <Play class="w-3 h-3" />
                  <span>Reload</span>
                </button>
                <button
                  @click="deleteHistory(h.id)"
                  :disabled="loading || deleting === h.id"
                  class="ml-2 w-10 h-10 bg-red-600 rounded hover:bg-red-700 disabled:opacity-60 transition-colors flex items-center justify-center flex-shrink-0"
                  title="Delete"
                >
                  <Trash2 class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
