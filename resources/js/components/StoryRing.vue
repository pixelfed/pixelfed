<script setup lang="ts">
import { computed } from 'vue'
import type { StoryRingKind } from '@/composables/useStoryRing'

const props = withDefaults(
  defineProps<{
    kind?: StoryRingKind | null
    count?: number
    size: number
  }>(),
  {
    kind: null,
    count: 1,
  },
)

const width = computed(() => {
  if (props.kind === 'seen') {
    return props.size >= 100 ? 2 : 1.5
  }
  return props.size >= 100 ? 3 : 2
})
const gap = computed(() => (props.size >= 100 ? 5 : props.size >= 48 ? 4 : 2))
const offset = computed(() => width.value + gap.value)
const outer = computed(() => props.size + offset.value * 2)
const segments = computed(() => (props.kind === 'own' ? Math.max(1, Math.min(props.count, 30)) : 1))
const radius = computed(() => (outer.value - width.value) / 2)
const dash = computed(() => {
  const circumference = 2 * Math.PI * radius.value
  const space = Math.max(3, outer.value * 0.05)
  return `${(circumference / segments.value - space).toFixed(2)} ${space.toFixed(2)}`
})
</script>

<template>
  <span class="relative inline-flex shrink-0 rounded-full" :data-story-ring="kind ?? undefined">
    <slot />
    <svg
      v-if="kind && segments > 1"
      aria-hidden="true"
      class="pointer-events-none absolute -rotate-90 text-accent"
      :style="{ top: `-${offset}px`, left: `-${offset}px`, width: `${outer}px`, height: `${outer}px` }"
      :viewBox="`0 0 ${outer} ${outer}`"
    >
      <circle
        :cx="outer / 2"
        :cy="outer / 2"
        :r="radius"
        fill="none"
        stroke="currentColor"
        :stroke-width="width"
        :stroke-dasharray="dash"
      />
    </svg>
    <span
      v-else-if="kind"
      aria-hidden="true"
      class="pointer-events-none absolute rounded-full"
      :class="kind === 'seen' ? 'text-edge' : 'text-accent'"
      :style="{ inset: `-${offset}px`, boxShadow: `inset 0 0 0 ${width}px currentColor` }"
    />
  </span>
</template>
