<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { Search, User, Lock, Plus, ChevronLeft, ChevronRight, Eye, EyeOff, Pencil, Trash2, History } from '@lucide/vue'
import api from '../../api/client'

const router = useRouter()

const users = ref([])
const loading = ref(false)
const search = ref('')
const error = ref('')
const success = ref('')

// Reset password modal
const showResetModal = ref(false)
  const selectedUser = ref(null)
  const resetPassword = ref('')
  const resetPasswordConfirm = ref('')
  const showResetPassword = ref(false)
  const resetLoading = ref(false)
  const resetError = ref('')

  const roles = ref([])
  const students = ref([])
  const showEditModal = ref(false)
  const editingUser = ref(null)
  const editForm = ref({})
  const actionLoading = ref(false)
  const actionError = ref('')

  const loadUsers = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/admin/users', { params: { search: search.value } })
    users.value = res.data.users?.data || []
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to load users.'
  } finally {
    loading.value = false
  }
}

const handleSearch = () => {
  loadUsers()
}

const loadOptions = async () => {
  try {
    const res = await api.get('/admin/users/options')
    roles.value = res.data.roles || []
    students.value = res.data.students || []
  } catch {
    // Non-fatal: edit modal will show the error if options are missing.
  }
}

onMounted(() => {
  loadUsers()
  loadOptions()
})

const openResetModal = (user) => {
  closeEditModal()
  selectedUser.value = user
  resetPassword.value = ''
  resetPasswordConfirm.value = ''
  showResetPassword.value = false
  resetError.value = ''
  showResetModal.value = true
}

const closeResetModal = () => {
  showResetModal.value = false
  selectedUser.value = null
}

const resetUserPassword = async () => {
  if (!selectedUser.value) return
  if (resetPassword.value !== resetPasswordConfirm.value) {
    resetError.value = 'Passwords do not match.'
    return
  }
  if (resetPassword.value.length < 8) {
    resetError.value = 'Password must be at least 8 characters.'
    return
  }

  resetLoading.value = true
  resetError.value = ''
  try {
    await api.post(`/admin/users/${selectedUser.value.id}/reset-password`, {
      password: resetPassword.value,
    })
    success.value = `Password reset for ${selectedUser.value.username}.`
    closeResetModal()
    loadUsers()
  } catch (err) {
    resetError.value = err.response?.data?.message || 'Failed to reset password.'
  } finally {
    resetLoading.value = false
  }
}

const firstError = (err) => {
  const errors = err.response?.data?.errors
  if (errors) return Object.values(errors)[0]?.[0] || 'Action failed.'
  return err.response?.data?.message || 'Action failed.'
}

const editStudents = computed(() => {
  const current = editingUser.value?.student
  if (!current) return students.value
  if (students.value.some((s) => s.id === current.id)) return students.value
  return [{ id: current.id, student_code: current.student_code, full_name: current.full_name }, ...students.value]
})

const selectedRole = computed(() => roles.value.find((r) => String(r.id) === String(editForm.value.role_id)))
const isProgrammeTeam = computed(() => selectedRole?.name === 'Programme Team')

const openEditModal = (user) => {
  closeResetModal()
  editingUser.value = user
  editForm.value = {
    name: user.name,
    role_id: user.role_id,
    status: 'active',
    student_id: user.student?.id ?? '',
  }
  actionError.value = ''
  showEditModal.value = true
}

const closeEditModal = () => {
  showEditModal.value = false
  editingUser.value = null
}

const saveEdit = async () => {
  if (!editingUser.value) return
  if (isProgrammeTeam.value && !editForm.value.student_id) {
    actionError.value = 'Select a student profile for Programme Team accounts.'
    return
  }

  actionLoading.value = true
  actionError.value = ''
  try {
    await api.put(`/admin/users/${editingUser.value.id}`, {
      name: editForm.value.name,
      role_id: Number(editForm.value.role_id),
      status: 'active',
      student_id: isProgrammeTeam.value ? Number(editForm.value.student_id) : null,
    })
    success.value = `User ${editForm.value.name} updated.`
    closeEditModal()
    loadUsers()
  } catch (err) {
    actionError.value = firstError(err)
  } finally {
    actionLoading.value = false
  }
}

const deleteUser = async (user) => {
  if (!window.confirm(`Delete ${user.username}? This cannot be undone.`)) return

  actionLoading.value = true
  actionError.value = ''
  try {
    await api.delete(`/admin/users/${user.id}`)
    success.value = `User ${user.username} deleted.`
    loadUsers()
  } catch (err) {
    actionError.value = firstError(err)
  } finally {
    actionLoading.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-7xl mx-auto">
      <div class="mb-6 flex items-center gap-2">
        <button @click="router.push('/imports')" class="text-slate-500 hover:text-blue-600 flex items-center gap-1">
          <ChevronLeft class="w-4 h-4" />
          <span>Back to Study Plan</span>
        </button>
      </div>

      <div class="bg-white border border-slate-200 rounded-xl shadow-sm p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4">
          <div>
            <h1 class="text-xl font-semibold text-slate-900">User Management</h1>
            <p class="text-sm text-slate-500">View users and reset passwords.</p>
          </div>
          <button
            @click="router.push('/admin/audit-log')"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-medium hover:bg-slate-50"
          >
            <History class="w-4 h-4" />
            Audit Log
          </button>
        </div>

        <div v-if="error" class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 border border-red-100 text-sm">
          {{ error }}
        </div>

        <div v-if="success" class="mb-4 p-3 rounded-lg bg-green-50 text-green-700 border border-green-100 text-sm">
          {{ success }}
        </div>

        <div v-if="actionError" class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 border border-red-100 text-sm">
          {{ actionError }}
        </div>

        <!-- Search -->
        <div class="mb-6">
          <div class="relative">
            <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
            <input
              v-model="search"
              @change="handleSearch"
              type="text"
              placeholder="Search by username or name..."
              class="w-full pl-10 pr-4 py-2 rounded-lg border border-slate-300 focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>
        </div>

        <!-- Users table -->
        <div class="overflow-x-auto">
          <table class="w-full text-sm border-collapse">
            <thead>
              <tr class="text-left text-slate-500 border-b border-slate-200">
                <th class="pb-3 font-medium">Username</th>
                <th class="pb-3 font-medium">Name</th>
                <th class="pb-3 font-medium">Role</th>
                <th class="pb-3 font-medium">Status</th>
                <th class="pb-3 font-medium text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading">
                <td colspan="5" class="py-8 text-center text-slate-500 text-sm">Loading...</td>
              </tr>
              <tr v-else-if="users.length === 0">
                <td colspan="5" class="py-8 text-center text-slate-500">No users found.</td>
              </tr>
              <template v-if="!loading">
                <tr v-for="user in users" :key="user.id" class="border-b border-slate-100 hover:bg-slate-50/50 transition-colors">
                  <td class="py-3 text-slate-900 font-medium">{{ user.username || '-' }}</td>
                  <td class="py-3 text-slate-700">{{ user.name }}</td>
                  <td class="py-3">
                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-blue-50 text-blue-700 border border-blue-100">
                      <User class="w-3 h-3" />
                      {{ user.role?.name || '—' }}
                    </span>
                  </td>
                  <td class="py-3">
                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium"
                      :class="user.status === 'active' ? 'bg-green-50 text-green-700 border border-green-100' : 'bg-red-50 text-red-700 border border-red-100'">
                      <Lock class="w-3 h-3" />
                      {{ user.status }}
                    </span>
                    <span v-if="user.must_change_password" class="ml-2 inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-amber-50 text-amber-700 border border-amber-100">
                      Temp pw
                    </span>
                  </td>
                  <td class="py-3">
                    <div class="flex items-center justify-end gap-3">
                      <button
                        @click="openEditModal(user)"
                        :disabled="actionLoading"
                        title="Edit user"
                        class="text-slate-500 hover:text-blue-700 disabled:opacity-50"
                      >
                        <Pencil class="w-4 h-4" />
                      </button>
                      <button
                        @click="deleteUser(user)"
                        :disabled="actionLoading"
                        title="Delete user"
                        class="text-slate-500 hover:text-red-700 disabled:opacity-50"
                      >
                        <Trash2 class="w-4 h-4" />
                      </button>
                      <button
                        @click="openResetModal(user)"
                        class="text-blue-600 hover:text-blue-800 text-sm font-medium underline underline-offset-4"
                      >
                        Reset Password
                      </button>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Reset Password Modal -->
    <div v-if="showResetModal" class="fixed inset-0 z-50 flex items-center justify-center">
      <div class="fixed inset-0 bg-black/50" @click="closeResetModal" />
      <div class="bg-white rounded-xl shadow-xl p-6 w-full max-w-md mx-4 transform scale-100">
        <div class="flex items-center gap-2 mb-4">
          <Lock class="w-5 h-5 text-blue-600" />
          <h2 class="text-lg font-semibold text-slate-900">Reset Password</h2>
        </div>
        <p class="text-sm text-slate-500 mb-6">
          Set a new temporary password for <strong>{{ selectedUser?.username }}</strong>. The user will need to change it on first login.
        </p>

        <div v-if="resetError" class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 border border-red-100 text-sm">
          {{ resetError }}
        </div>

        <form @submit.prevent="resetUserPassword" class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">New Temporary Password</label>
            <div class="relative">
              <input
                v-model="resetPassword"
                :type="showResetPassword ? 'text' : 'password'"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="••••••••"
              />
              <button
                type="button"
                @click="showResetPassword = !showResetPassword"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600"
              >
                <component :is="showResetPassword ? EyeOff : Eye" class="w-4 h-4" />
              </button>
            </div>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Confirm Password</label>
            <div class="relative">
              <input
                v-model="resetPasswordConfirm"
                :type="showResetPassword ? 'text' : 'password'"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="••••••••"
              />
            </div>
          </div>

          <div class="flex gap-3 pt-4">
            <button
              type="button"
              @click="closeResetModal"
              class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-700 font-medium rounded-lg py-2.5 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="resetLoading"
              class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg py-2.5 disabled:opacity-60 transition-all"
            >
              {{ resetLoading ? 'Resetting...' : 'Reset Password' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

    <!-- Edit User Modal -->
    <div v-if="showEditModal" class="fixed inset-0 z-50 flex items-center justify-center">
      <div class="fixed inset-0 bg-black/40" @click="closeEditModal" />
      <div class="relative z-10 bg-white rounded-xl shadow-2xl p-6 w-full max-w-lg mx-4 transform scale-100">
        <div class="flex items-center gap-2 mb-4">
          <Pencil class="w-5 h-5 text-blue-600" />
          <h2 class="text-lg font-semibold text-slate-900">Edit User</h2>
        </div>

        <form @submit.prevent="saveEdit" class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Name</label>
            <input
              v-model="editForm.name"
              type="text"
              required
              class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Role</label>
                    <select
                        v-model="editForm.role_id"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    >
                        <option v-for="role in roles" :key="role.id" :value="role.id">{{ role.name }}</option>
                    </select>
                </div>
                <div style="display:none">
                    <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
                    <select
                        v-model="editForm.status"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    >
                        <option value="active">Active</option>
                    </select>
                </div>
            </div>

          <div v-if="isProgrammeTeam">
            <label class="block text-sm font-medium text-slate-700 mb-1">Student Profile</label>
            <select
              v-model="editForm.student_id"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
            >
              <option :value="''">Select a student...</option>
              <option v-for="student in editStudents" :key="student.id" :value="student.id">
                {{ student.student_code }} — {{ student.full_name }}
              </option>
            </select>
          </div>

          <div class="flex gap-3 pt-4">
            <button
              type="button"
              @click="closeEditModal"
              class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-700 font-medium rounded-lg py-2.5"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="actionLoading"
              class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg py-2.5"
            >
              {{ actionLoading ? 'Saving...' : 'Save Changes' }}
            </button>
          </div>
        </form>
      </div>
    </div>
</template>