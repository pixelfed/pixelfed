<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'

const props = withDefaults(
  defineProps<{
    avatars: string[]
    size?: number
    ring?: string
  }>(),
  {
    size: 30,
    ring: 'border-tile',
  },
)

const shown = computed(() => props.avatars.slice(0, 3))
const box = computed(() => ({ width: `${props.size}px`, height: `${props.size}px` }))
const overlap = computed(() => ({ marginLeft: `-${Math.round(props.size / 3)}px` }))
</script>

<template>
  <span aria-hidden="true" class="flex">
    <img
      v-for="(src, index) in shown"
      :key="index"
      :src="src"
      alt=""
      loading="lazy"
      class="shrink-0 rounded-full border-2 bg-screen object-cover"
      :class="ring"
      :style="index ? { ...box, ...overlap } : box"
    />
    <span
      v-if="!shown.length"
      class="flex shrink-0 items-center justify-center rounded-full border-2 bg-screen text-mute"
      :class="ring"
      :style="box"
    >
      <AppIcon name="people-circle-outline" :size="Math.round(size * 0.6)" />
    </span>
  </span>
</template>
