<script setup>
import { useRouter } from 'vue-router'

const router = useRouter()
</script>

<template>
  <div
    class="min-h-screen flex items-center justify-center bg-cover bg-center bg-no-repeat px-4 relative"
    style="background-image: url('/login-bg.png')"
  >
    <div class="absolute inset-0 bg-slate-900/40"></div>
    <div class="relative w-full max-w-md bg-blue-950 rounded-none shadow-sm border border-blue-900 p-8">
      <img src="/INTI-logo.png" alt="INTI International University logo" class="h-24 mb-4 object-contain" />
      <h1 class="text-2xl font-semibold text-white text-left">Forgot Password</h1>
      <p class="text-sm text-blue-100 mt-1 mb-6 text-left">Student Academic Planning & Enrolment Management System</p>

      <div class="bg-blue-900/30 border border-blue-800 rounded-lg p-6 mb-6">
        <h2 class="text-sm font-medium text-blue-200 mb-2">Password Reset</h2>
        <p class="text-sm text-blue-100 leading-relaxed">
          Forgot your password? Please contact your system administrator to request a password reset.
        </p>
      </div>

      <button
        @click="router.push('/login')"
        class="w-full bg-slate-800 hover:bg-slate-700 text-white font-medium rounded-lg px-4 py-2.5 transition-colors"
      >
        Back to Sign in
      </button>
    </div>
  </div>
</template>
