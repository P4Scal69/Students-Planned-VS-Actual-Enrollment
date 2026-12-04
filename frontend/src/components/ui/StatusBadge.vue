<script setup>
import { computed } from 'vue'

const props = defineProps({
  status: { type: String, default: '' },
})

const classes = computed(() => {
  const s = (props.status || '').toLowerCase()
  if (['active', 'matched', 'completed', 'enrolled', 'passed', 'approved'].includes(s)) return 'bg-emerald-50 text-emerald-700 border-emerald-200'
  if (['pending', 'draft', 'repeated', 'warning', 'selected'].includes(s)) return 'bg-amber-50 text-amber-700 border-amber-200'
  if (['missing', 'failed', 'inactive', 'deactivated', 'error', 'invalid'].includes(s)) return 'bg-red-50 text-red-700 border-red-200'
  if (['extra', 'exempted', 'info'].includes(s)) return 'bg-blue-50 text-blue-700 border-blue-200'
  if (['not required', 'not_required', 'optional', 'waived'].includes(s)) return 'bg-slate-100 text-slate-600 border-slate-300'
  return 'bg-slate-50 text-slate-700 border-slate-200'
})
</script>

<template>
  <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize" :class="classes">
    <slot>{{ status || '—' }}</slot>
  </span>
</template>
