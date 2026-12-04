<script setup>
defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], required: true },
  hint: { type: String, default: '' },
})
</script>

<template>
  <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <div class="text-sm text-slate-500">{{ label }}</div>
    <div class="mt-1 text-2xl font-semibold text-slate-900">{{ value }}</div>
    <div v-if="hint" class="mt-1 text-xs text-slate-500">{{ hint }}</div>
  </div>
</template>
