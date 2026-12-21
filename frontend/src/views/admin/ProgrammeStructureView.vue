<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ChevronLeft, Layout, Save, RefreshCw, Trash2, Link, Minus, Plus } from '@lucide/vue'
import { useRouter, useRoute } from 'vue-router'
import api from '../../api/client'

const router = useRouter()
const route = useRoute()

const progCode = route.params.code
const programme = ref(null)
const curriculum = ref(null)
const subjects = ref([])
const prerequisites = ref([])
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const success = ref('')

const loadStructure = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get(`/admin/programmes/${encodeURIComponent(progCode)}/structure`)
    programme.value = res.data.programme
    curriculum.value = res.data.curriculum
    subjects.value = (res.data.subjects || []).map(s => ({ ...s, _editing: false }))
    prerequisites.value = res.data.prerequisites || []
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to load programme structure.'
  } finally {
    loading.value = false
  }
}

const saveStructure = async () => {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    await api.put(`/admin/programmes/${encodeURIComponent(progCode)}/structure`, {
      subjects: subjects.value.map(s => ({
        code: s.code,
        name: s.name,
        credits: Number(s.credits),
        semester_no: Number(s.semester_no),
        is_compulsory: s.is_compulsory === true || s.is_compulsory === 'true',
      })),
      prerequisites: prerequisites.value.map(p => ({
        subject_code: p.subject_code,
        prerequisite_code: p.prerequisite_code,
      })),
    })
    success.value = 'Programme structure saved successfully.'
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to save structure.'
  } finally {
    saving.value = false
  }
}

const totalCredits = computed(() => subjects.value.reduce((sum, s) => sum + Number(s.credits || 0), 0))

const addSubject = () => {
  subjects.value.push({
    id: null,
    code: '',
    name: '',
    credits: 3,
    semester_no: subjects.value.length ? Math.max(...subjects.value.map(s => s.semester_no)) : 1,
    is_compulsory: true,
    _editing: true,
  })
}

const removeSubject = (index) => {
  subjects.value.splice(index, 1)
}

const addPrerequisite = () => {
  prerequisites.value.push({ subject_code: '', prerequisite_code: '' })
}

const removePrerequisite = (index) => {
  prerequisites.value.splice(index, 1)
}

const goBack = () => {
  router.push('/admin/programmes')
}

onMounted(loadStructure)
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-4xl mx-auto">
      <div class="mb-6 flex items-center gap-2">
        <button @click="goBack" class="text-slate-500 hover:text-blue-600 flex items-center gap-1">
          <ChevronLeft class="w-4 h-4" />
          <span>Back to Programme List</span>
        </button>
        <span class="mx-1 text-slate-400 text-xs">/</span>
        <h1 class="text-xl font-semibold text-slate-900">{{ programme?.name || programme?.code || 'Loading...' }}</h1>
        <span class="ml-auto text-xs text-slate-400">Total credits: <span class="font-medium text-slate-900">{{ totalCredits }}</span></span>
      </div>

      <div v-if="error" class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 border border-red-100 text-sm">{{ error }}</div>
      <div v-if="success" class="mb-4 p-3 rounded-lg bg-green-50 text-green-700 border border-green-100 text-sm">{{ success }}</div>

      <div v-if="loading" class="flex justify-center py-8">
        <span class="text-slate-500 text-sm">Loading structure...</span>
      </div>

      <div v-if="!loading && programme" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex items-center justify-between">
          <div>
            <h2 class="text-sm font-semibold text-slate-700">Subjects</h2>
            <p class="text-xs text-slate-500">Edit codes, names, credits, term, and compulsory flag.</p>
          </div>
          <button
            @click="addSubject"
            class="flex items-center gap-1.5 text-xs text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-md"
          >
            <Plus class="w-3 h-3" />
            <span>Add Subject</span>
          </button>
        </div>

        <table class="w-full text-sm border-collapse">
          <thead>
            <tr class="bg-slate-100 text-left text-slate-500 border-b border-slate-200">
              <th class="pb-3 font-medium w-20">Code</th>
              <th class="pb-3 font-medium">Name</th>
              <th class="pb-3 font-medium w-16 text-center">Credits</th>
              <th class="pb-3 font-medium w-20 text-center">Term</th>
              <th class="pb-3 font-medium w-24 text-center">Compulsory</th>
              <th class="pb-3 font-medium text-right w-12">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(s, idx) in subjects" :key="s.code + idx" class="border-b border-slate-100 hover:bg-slate-50/50">
              <td class="py-3">
                <input
                  v-model="s.code"
                  type="text"
                  class="w-full rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-blue-500"
                />
              </td>
              <td class="py-3">
                <input
                  v-model="s.name"
                  type="text"
                  class="w-full rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-blue-500"
                />
              </td>
              <td class="py-3 text-center">
                <input
                  v-model.number="s.credits"
                  type="number"
                  min="1"
                  class="w-12 rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-blue-500"
                />
              </td>
              <td class="py-3 text-center">
                <input
                  v-model.number="s.semester_no"
                  type="number"
                  min="1"
                  class="w-16 rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-blue-500"
                />
              </td>
              <td class="py-3 text-center">
                <input
                  v-model="s.is_compulsory"
                  type="checkbox"
                  class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                />
              </td>
              <td class="py-3 text-right">
                <button
                  @click="removeSubject(idx)"
                  class="text-slate-400 hover:text-red-600"
                >
                  <Trash2 class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="!loading && programme" class="mt-6 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200">
          <h2 class="text-sm font-semibold text-slate-700">Prerequisites</h2>
          <p class="text-xs text-slate-500">Which subjects require others to be passed first.</p>
        </div>

        <table class="w-full text-sm border-collapse">
          <thead>
            <tr class="bg-slate-100 text-left text-slate-500 border-b border-slate-200">
              <th class="pb-3 font-medium w-1/3">Subject</th>
              <th class="pb-3 font-medium w-1/3">Requires</th>
              <th class="pb-3 font-medium text-right w-12">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(p, idx) in prerequisites" :key="idx" class="border-b border-slate-100">
              <td class="py-3">
                <input
                  v-model="p.subject_code"
                  type="text"
                  placeholder="subject code"
                  class="w-full rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-blue-500"
                />
              </td>
              <td class="py-3">
                <input
                  v-model="p.prerequisite_code"
                  type="text"
                  placeholder="prerequisite code"
                  class="w-full rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-blue-500"
                />
              </td>
              <td class="py-3 text-right">
                <button
                  @click="removePrerequisite(idx)"
                  class="text-slate-400 hover:text-red-600"
                >
                  <Trash2 class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
        <div class="px-4 py-3">
          <button
            @click="addPrerequisite"
            class="flex items-center gap-1.5 text-xs text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-md"
          >
            <Plus class="w-3 h-3" />
            <span>Add Prerequisite</span>
          </button>
        </div>
      </div>

      <div class="mt-6 flex gap-3">
        <button
          @click="saveStructure"
          :disabled="saving"
          class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-lg text-sm font-medium flex items-center justify-center gap-2 disabled:opacity-60"
        >
          <Save class="w-4 h-4" />
          <span>{{ saving ? 'Saving...' : 'Save Structure' }}</span>
        </button>
        <button
          @click="loadStructure"
          class="px-6 py-2.5 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50"
        >
          <RefreshCw class="w-4 h-4 mr-2" />
          <span>Refresh</span>
        </button>
      </div>
    </div>
  </div>
</template>