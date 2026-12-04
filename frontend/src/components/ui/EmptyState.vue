<script setup>
defineProps({
  title: { type: String, default: 'No data' },
  description: { type: String, default: 'There is nothing to display yet.' },
})
</script>

<template>
  <div class="bg-white border border-dashed border-slate-300 rounded-xl p-8 text-center">
    <div class="text-slate-900 font-medium">{{ title }}</div>
    <div class="text-sm text-slate-500 mt-1">{{ description }}</div>
  </div>
</template>
