<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    faces: { id?: string; avatar?: string | null }[]
    size?: number
  }>(),
  {
    size: 56,
  },
)

const cells = computed(() => Array.from({ length: 4 }, (_, index) => props.faces[index]?.avatar ?? null))
const box = computed(() => ({ width: `${props.size}px`, height: `${props.size}px` }))
</script>

<template>
  <span
    class="grid shrink-0 grid-cols-2 grid-rows-2 gap-0.5 overflow-hidden rounded-xl"
    :style="box"
    aria-hidden="true"
    data-kit-mosaic
  >
    <span v-for="(src, index) in cells" :key="index" class="relative bg-tile">
      <img v-if="src" :src="src" alt="" loading="lazy" class="absolute inset-0 size-full object-cover" />
    </span>
  </span>
</template>
