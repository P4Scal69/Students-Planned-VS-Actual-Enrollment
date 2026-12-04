<script setup>
import PageHeader from './PageHeader.vue'
defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
})
</script>

<template>
  <div>
    <PageHeader :title="title" :description="description" />
    <div class="bg-white border border-dashed border-slate-300 rounded-xl p-8 text-center text-slate-600">
      <p class="font-medium text-slate-800">Module page scaffolded</p>
      <p class="text-sm mt-1">Full functionality for this module will be implemented in an upcoming Phase 4 step.</p>
    </div>
  </div>
</template>
