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
  <div class="min-h-screen flex items-center justify-center bg-slate-50 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full bg-white border border-slate-200 rounded-xl shadow-sm p-8 sm:p-10">
      <div class="mb-8 text-center">
        <h1 class="text-2xl font-bold text-slate-900">Sign in</h1>
        <p class="text-sm text-slate-500 mt-2">Continuous Learning Centre — TCMS</p>
      </div>

      <form @submit="login" class="space-y-5">
        <div>
          <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email</label>
          <input
            id="email"
            v-model="email"
            type="email"
            placeholder="you@newinti.edu.my"
            class="w-full px-3 py-2 rounded-md border border-slate-300 text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-colors"
            :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.email }"
          />
          <p v-if="errors.email" class="mt-1 text-xs text-red-600">{{ errors.email }}</p>
        </div>

        <div>
          <label for="password" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
          <input
            id="password"
            v-model="password"
            type="password"
            placeholder="••••••••"
            class="w-full px-3 py-2 rounded-md border border-slate-300 text-slate-900 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-colors"
            :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.password }"
          />
          <p v-if="errors.password" class="mt-1 text-xs text-red-600">{{ errors.password }}</p>
        </div>

        <p v-if="error" class="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-md border border-red-100">{{ error }}</p>

        <button
          type="submit"
          :disabled="loading || hasErrors"
          class="w-full flex justify-center py-2.5 rounded-md text-sm font-semibold text-white bg-slate-800 hover:bg-slate-900 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-slate-800 focus:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed transition-all"
        >
          {{ loading ? 'Signing in...' : 'Sign in' }}
        </button>
      </form>

      <p class="mt-8 text-center text-sm text-slate-500">
        Admin: <strong>admin001@newinti.edu.my</strong>
      </p>
    </div>
  </div>
</template>
