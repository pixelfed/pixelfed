<script setup lang="ts">
import { useFeedSettings } from '@/composables/useFeedSettings'

withDefaults(
  defineProps<{
    count?: number
  }>(),
  {
    count: 6,
  },
)

const { corner } = useFeedSettings()
</script>

<template>
  <div class="grid animate-pulse grid-cols-3 gap-1 motion-reduce:animate-none" aria-hidden="true">
    <span v-for="n in count" :key="n" class="aspect-square bg-tile" :class="corner('tile')" />
  </div>
</template>
