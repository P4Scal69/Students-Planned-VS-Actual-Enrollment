<script setup>
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../../api/client'

const router = useRouter()

onMounted(() => {
  const form = document.getElementById('login-form')
  const usernameInput = document.getElementById('login-username')
  const passwordInput = document.getElementById('login-password')
  const showToggle = document.getElementById('login-show-toggle')
  const errorEl = document.getElementById('login-error')
  const submitBtn = document.getElementById('login-submit')
  let showPassword = false

  if (!form) return

  showToggle.addEventListener('click', () => {
    showPassword = !showPassword
    passwordInput.type = showPassword ? 'text' : 'password'
    const existing = showToggle.querySelector('svg')
    if (existing) existing.remove()
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg')
    svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg')
    svg.setAttribute('width', '24')
    svg.setAttribute('height', '24')
    svg.setAttribute('viewBox', '0 0 24 24')
    svg.setAttribute('fill', 'none')
    svg.setAttribute('stroke', 'currentColor')
    svg.setAttribute('stroke-width', '2')
    svg.setAttribute('stroke-linecap', 'round')
    svg.setAttribute('stroke-linejoin', 'round')
    svg.setAttribute('class', 'lucide lucide-eye w-4 h-4')
    svg.setAttribute('aria-hidden', 'true')
    if (showPassword) {
      svg.innerHTML = '<path d="m17.94 17.94 1.05 1.05a1 1 0 0 1-.26 1.32l-1.05-1.05a10.75 10.75 0 0 1-19.876 0l-1.05 1.05a1 1 0 0 1-.26-1.32l1.05-1.05a10.75 10.75 0 0 1 19.876 0z"></path><path d="M12 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"></path>'
      svg.classList.add('lucide-eye-off')
    } else {
      svg.innerHTML = '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"></path><circle cx="12" cy="12" r="3"></circle>'
      svg.classList.add('lucide-eye')
    }
    showToggle.appendChild(svg)
  })

  form.addEventListener('submit', async (event) => {
    event.preventDefault()
    errorEl.textContent = ''
    errorEl.style.display = 'none'

    const username = usernameInput.value.trim()
    const password = passwordInput.value

    if (!username) {
      errorEl.textContent = 'Username is required.'
      errorEl.style.display = 'block'
      return
    }
    if (!password) {
      errorEl.textContent = 'Password is required.'
      errorEl.style.display = 'block'
      return
    }

    submitBtn.disabled = true
    submitBtn.textContent = 'Signing in...'

    try {
      const res = await api.post('/login', { username, password })
      localStorage.setItem('token', res.data.token)
      router.push('/imports')
    } catch (err) {
      const message = err.response?.data?.message
        || err.response?.data?.errors?.username?.[0]
        || 'Login failed. Please try again.'
      errorEl.textContent = message
      errorEl.style.display = 'block'
      submitBtn.disabled = false
      submitBtn.textContent = 'Sign in'
    }
  })
})
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-cover bg-center bg-no-repeat px-4 relative" style="background-image: url('/login-bg.png')">
    <div class="absolute inset-0 bg-slate-900/40"></div>
    <div class="relative w-full max-w-md bg-blue-950 rounded-none shadow-sm border border-blue-900 p-8">
      <img src="/INTI-logo.png" alt="INTI International University logo" class="h-30 mb-4 object-contain" />
      <h1 class="text-2xl font-semibold text-white text-left">INTI Study Plan Login</h1>
      <p class="text-sm text-blue-100 mt-1 mb-6 text-left">Student Academic Planning &amp; Enrolment Management System</p>
      <form id="login-form" class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-slate-200 mb-1">Username</label>
          <input id="login-username" type="text" required class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-600" placeholder="admin001" />
        </div>
        <div class="relative">
          <label class="block text-sm font-medium text-slate-200 mb-1">Password</label>
          <input id="login-password" type="password" required class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-600" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;" />
          <button type="button" id="login-show-toggle" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white transition-colors" aria-label="Show password">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-eye w-4 h-4" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"></path><circle cx="12" cy="12" r="3"></circle></svg>
          </button>
        </div>
        <div id="login-error" class="text-sm text-red-400 bg-red-900/20 border border-red-500/30 rounded-lg px-3 py-2" style="display: none;"></div>
        <button type="submit" id="login-submit" class="w-full bg-blue-900 hover:bg-blue-800 text-white font-medium rounded-lg px-4 py-2.5 hover:ring-2 hover:ring-white hover:ring-offset-2 hover:ring-offset-blue-900 transition-all">Sign in</button>
        <p class="text-center text-sm text-blue-100 mt-4"><a href="/forgot-password" class="hover:underline hover:text-blue-300 transition-colors">Forgot Password?</a></p>
        <p class="text-center text-sm text-blue-100 mt-1"><a href="/register" class="hover:underline hover:text-blue-300 transition-colors">Don't have an account? Create account</a></p>
      </form>
    </div>
  </div>
</template>
