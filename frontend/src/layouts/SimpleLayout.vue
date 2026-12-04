<script setup>
import { ref } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { Upload, Menu, ChevronLeft, ChevronRight } from '@lucide/vue'

const collapsed = ref(false)
const route = useRoute()

const nav = [
  { label: 'Data Import', to: '/imports', icon: Upload },
]

const siteTitle = 'Plan vs Actual Comparison'
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <!-- Collapsible Sidebar (fixed position) -->
    <aside :class="collapsed ? 'w-16' : 'w-64'" class="bg-slate-900 text-white flex flex-col shrink-0 fixed top-0 bottom-0 left-0 z-50 transition-all duration-300">
      <!-- Site title header -->
      <div class="px-3 py-4 border-b border-slate-800 flex items-center gap-2" :class="collapsed ? 'justify-center' : 'justify-between'">
        <div v-if="!collapsed" class="min-w-0 flex flex-col">
          <div class="font-bold text-lg leading-tight tracking-tight">{{ siteTitle }}</div>
        </div>
        <button @click="collapsed = !collapsed" class="p-2 rounded-md hover:bg-slate-800 text-slate-300 shrink-0" :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'">
          <component :is="collapsed ? ChevronRight : ChevronLeft" class="w-5 h-5" />
        </button>
      </div>

      <!-- Navigation -->
      <nav class="flex-1 p-1 space-y-0.5">
        <router-link
          v-for="item in nav"
          :key="item.label"
          :to="item.to"
          :title="item.label"
          class="flex items-center gap-3 px-3 py-2.5 rounded-lg hover:bg-slate-800 text-slate-200 transition-colors"
          :class="[
            collapsed ? 'justify-center px-2' : '',
            route.path === item.to ? 'bg-blue-700 text-white' : 'text-slate-300 hover:text-white'
          ]"
          exact-active-class="bg-blue-700 text-white"
        >
          <component :is="item.icon" class="w-5 h-5 shrink-0" />
          <span v-if="!collapsed" class="text-sm">{{ item.label }}</span>
        </router-link>
      </nav>
    </aside>

    <!-- Main Content -->
    <div :class="collapsed ? 'ml-16' : 'ml-64'" class="flex flex-col min-h-screen">
      <main class="flex-1 p-4 lg:p-6 overflow-y-auto">
        <RouterView />
      </main>
    </div>
  </div>
</template>

<style scoped>
/* Ensure router-link active styling works */
.router-link-active {
  background-color: rgba(59, 130, 246, 0.2);
  color: #fff;
}
</style>
