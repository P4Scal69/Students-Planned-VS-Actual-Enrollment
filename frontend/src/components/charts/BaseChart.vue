<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { Chart } from 'chart.js/auto'

const props = defineProps({
  type: { type: String, default: 'bar' },
  data: { type: Object, required: true },
  options: { type: Object, default: () => ({}) },
  height: { type: Number, default: 260 },
})

const canvas = ref(null)
let chart = null

const render = () => {
  if (!canvas.value) return
  if (chart) chart.destroy()
  chart = new Chart(canvas.value, {
    type: props.type,
    data: props.data,
    options: { responsive: true, maintainAspectRatio: false, ...props.options },
  })
}

onMounted(render)
onBeforeUnmount(() => chart?.destroy())
watch(() => [props.type, props.data, props.options], render, { deep: true })
</script>

<template>
  <div :style="{ height: `${height}px` }">
    <canvas ref="canvas"></canvas>
  </div>
</template>
