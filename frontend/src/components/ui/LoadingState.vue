<script setup>
defineProps({ message: { type: String, default: 'Loading...' } })
</script>

<template>
  <div class="flex items-center justify-center py-10 text-slate-500 text-sm">
    <svg class="animate-spin h-5 w-5 mr-2 text-blue-700" viewBox="0 0 24 24">
      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none" />
      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
    </svg>
    {{ message }}
  </div>
</template>
