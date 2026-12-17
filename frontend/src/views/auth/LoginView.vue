<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { Eye, EyeOff } from '@lucide/vue'
import api from '../../api/client'

const router = useRouter()

const username = ref('')
const password = ref('')
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')

const errors = computed(() => {
  const e = {}
  if (!username.value || !String(username.value).trim()) {
    e.username = 'Username is required.'
  }
  if (!password.value) {
    e.password = 'Password is required.'
  }
  return e
})

const hasErrors = computed(() => Object.keys(errors.value).length > 0)

const login = async (event) => {
  event.preventDefault()
  error.value = ''
  if (hasErrors.value) return

  loading.value = true
  try {
    const res = await api.post('/login', {
      username: username.value.trim(),
      password: password.value,
    })
    localStorage.setItem('token', res.data.token)
    router.push('/imports')
  } catch (err) {
    const message = err.response?.data?.message
      || err.response?.data?.errors?.username?.[0]
      || 'Login failed. Please try again.'
    error.value = message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div
    class="min-h-screen flex items-center justify-center bg-cover bg-center bg-no-repeat px-4 relative"
    style="background-image: url('/login-bg.png')"
  >
    <div class="absolute inset-0 bg-slate-900/40"></div>
    <div class="relative w-full max-w-md bg-blue-950 rounded-none shadow-sm border border-blue-900 p-8">
      <img src="/INTI-logo.png" alt="INTI International University logo" class="h-30 mb-4 object-contain" />
      <h1 class="text-2xl font-semibold text-white text-left">INTI Study Plan Login</h1>
      <p class="text-sm text-blue-100 mt-1 mb-6 text-left">Student Academic Planning & Enrolment Management System</p>
      <form @submit="login" class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-slate-200 mb-1">Usernameme</label>
          <input
            v-model="username"
            type="text"
            required
            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-600"
            placeholder="admin001"
          />
          <p v-if="errors.username" class="mt-1 text-xs text-red-400">{{ errors.username }}</p>
        </div>
        <div class="relative">
          <label class="block text-sm font-medium text-slate-200 mb-1">Password</label>
          <input>
            v-model="password"
            :type="showPassword ? 'text' : 'password'"
            required
            class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-600"
            placeholder="••••••••"
          />
          <button
            type="button"
            @click="showPassword = !showPassword"
            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white transition-colors"
            :aria-label="showPassword ? 'Hide password' : 'Show password'"
          >
            <component :is="showPassword ? EyeOff : Eye" class="w-4 h-4" />
          </button>
          <p v-if="errors.password" class="mt-1 text-xs text-red-400">{{ errors.password }}</p>
        </div>

        <div v-if="error" class="text-sm text-red-400 bg-red-900/20 border border-red-500/30 rounded-lg px-3 py-2">
          {{ error }}
        </div>

        <button type="submit" :disabled="loading"
          class="w-full bg-blue-900 hover:bg-blue-800 text-white font-medium rounded-lg px-4 py-2.5 disabled:opacity-60 hover:ring-2 hover:ring-white hover:ring-offset-2 hover:ring-offset-blue-900 transition-all">
          {{ loading ? 'Signing in...' : 'Sign in' }}
        </button>

        <p class="text-center text-sm text-blue-100 mt-4">
          <router-link to="/forgot-password" class="hover:underline hover:text-blue-300 transition-colors">Forgot Password?</router-link>
        </p>
      </form>
    </div>
  </div>
</template>
