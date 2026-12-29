<script setup>
import { RouterView } from 'vue-router'
import { isNavigating } from './router'
</script>

<template>
  <div v-if="isNavigating" class="fixed top-0 left-0 right-0 h-1 bg-blue-500 animate-pulse z-[100]"></div>
  <RouterView />
</template>
