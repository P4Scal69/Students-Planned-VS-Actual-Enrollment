<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import api from '../../api/client'

const router = useRouter()

const email = ref('')
const password = ref('')
const loading = ref(false)
const error = ref('')

const errors = computed(() => {
  const e = {}
  if (!email.value || !String(email.value).trim()) {
    e.email = 'Email is required.'
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
    e.email = 'Please enter a valid email address.'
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
      email: email.value.trim(),
      password: password.value,
    })
    localStorage.setItem('token', res.data.token)
    router.push('/imports')
  } catch (err) {
    const message = err.response?.data?.message
      || err.response?.data?.error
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
          <label class="block text-sm font-medium text-slate-200 mb-1">Email</label>
          <input v-model="email" type="email" required
            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-600"
            placeholder="admin001@newinti.edu.my" />
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-200 mb-1">Password</label>
          <input v-model="password" type="password" required
            class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-600"
            placeholder="password" />
        </div>

        <div v-if="error" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-lg px-3 py-2">
          {{ error }}
        </div>

        <button type="submit" :disabled="loading"
          class="w-full bg-blue-900 hover:bg-red-600 text-white font-medium rounded-lg px-4 py-2.5 disabled:opacity-60 hover:ring-2 hover:ring-white hover:ring-offset-2 hover:ring-offset-red-600">
          {{ loading ? 'Signing in...' : 'Sign in' }}
        </button>
      </form>
    </div>
  </div>
</template>
