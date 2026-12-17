<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { Eye, EyeOff, ChevronLeft } from '@lucide/vue'
import api from '../../api/client'

const router = useRouter()

const currentPassword = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const showCurrentPassword = ref(false)
const showNewPassword = ref(false)
const showConfirmPassword = ref(false)
const loading = ref(false)
const message = ref('')
const messageType = ref('') // 'success' or 'error'

const errors = computed(() => {
  const e = {}
  if (!currentPassword.value) e.currentPassword = 'Current password is required.'
  if (!password.value) e.password = 'New password is required.'
  else if (password.value.length < 8) e.password = 'Password must be at least 8 characters.'
  if (password.value && passwordConfirmation.value !== password.value) e.passwordConfirmation = 'Passwords do not match.'
  return e
})

const hasErrors = computed(() => Object.keys(errors.value).length > 0)

const changePassword = async (event) => {
  event.preventDefault()
  message.value = ''
  if (hasErrors.value) return

  loading.value = true
  try {
    await api.post('/change-password', {
      current_password: currentPassword.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    })
    messageType.value = 'success'
    message.value = 'Password changed successfully.'
    // Clear form
    currentPassword.value = ''
    password.value = ''
    passwordConfirmation.value = ''
  } catch (err) {
    messageType.value = 'error'
    const validationErrors = err.response?.data?.errors
    if (validationErrors) {
      const firstKey = Object.keys(validationErrors)[0]
      message.value = validationErrors[firstKey][0]
    } else {
      message.value = err.response?.data?.message || 'Failed to change password.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-md mx-auto">
      <div class="mb-6 flex items-center gap-2">
        <button @click="router.push('/imports')" class="text-slate-500 hover:text-blue-600 flex items-center gap-1">
          <ChevronLeft class="w-4 h-4" />
          <span>Back to Study Plan</span>
        </button>
      </div>

      <div class="bg-white border border-slate-200 rounded-xl shadow-sm p-8">
        <h1 class="text-xl font-semibold text-slate-900 mb-2">Change Password</h1>
        <p class="text-sm text-slate-500 mb-6">Update your account password.</p>

        <div v-if="message" :class="`p-3 rounded-lg text-sm ${messageType === 'success' ? 'bg-green-50 text-green-700 border border-green-100' : 'bg-red-50 text-red-700 border border-red-100'}`">
          {{ message }}
        </div>

        <form @submit="changePassword" class="space-y-5">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Current Password</label>
            <div class="relative">
              <input
                v-model="currentPassword"
                :type="showCurrentPassword ? 'text' : 'password'"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="••••••••"
              />
              <button
                type="button"
                @click="showCurrentPassword = !showCurrentPassword"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600"
              >
                <component :is="showCurrentPassword ? EyeOff : Eye" class="w-4 h-4" />
              </button>
            </div>
            <p v-if="errors.currentPassword" class="mt-1 text-xs text-red-600">{{ errors.currentPassword }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">New Password</label>
            <div class="relative">
              <input
                v-model="password"
                :type="showNewPassword ? 'text' : 'password'"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="••••••••"
              />
              <button
                type="button"
                @click="showNewPassword = !showNewPassword"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600"
              >
                <component :is="showNewPassword ? EyeOff : Eye" class="w-4 h-4" />
              </button>
            </div>
            <p v-if="errors.password" class="mt-1 text-xs text-red-600">{{ errors.password }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Confirm New Password</label>
            <div class="relative">
              <input
                v-model="passwordConfirmation"
                :type="showConfirmPassword ? 'text' : 'password'"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="••••••••"
              />
              <button
                type="button"
                @click="showConfirmPassword = !showConfirmPassword"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600"
              >
                <component :is="showConfirmPassword ? EyeOff : Eye" class="w-4 h-4" />
              </button>
            </div>
            <p v-if="errors.passwordConfirmation" class="mt-1 text-xs text-red-600">{{ errors.passwordConfirmation }}</p>
          </div>

          <button
            type="submit"
            :disabled="loading || hasErrors"
            class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg px-4 py-2.5 disabled:opacity-60 transition-all"
          >
            {{ loading ? 'Saving...' : 'Change Password' }}
          </button>
        </form>
      </div>
    </div>
  </div>
</template>
