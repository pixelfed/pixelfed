<script setup lang="ts">
import { computed } from 'vue'
import { wave } from '@/utils/everyColor'

const props = withDefaults(
  defineProps<{
    colors: string[]
    low?: number
    high?: number
    offset?: number
    stagger?: number
    animate?: boolean
  }>(),
  {
    low: 50,
    high: 100,
    offset: 0,
    stagger: 0.003,
    animate: false,
  },
)

const bars = computed(() =>
  props.colors.map((color, index) => ({
    height: `${wave(props.offset + index / props.colors.length, props.low, props.high).toFixed(1)}%`,
    backgroundColor: color,
    animationDelay: props.animate ? `${(index * props.stagger).toFixed(3)}s` : undefined,
  })),
)
</script>

<template>
  <div aria-hidden="true" class="flex items-start">
    <span
      v-for="(bar, index) in bars"
      :key="index"
      class="min-w-0 flex-1 transition-[background-color] duration-300"
      :class="animate ? 'every-color-hang' : ''"
      :style="bar"
    />
  </div>
</template>
