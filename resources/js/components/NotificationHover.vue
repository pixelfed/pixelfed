<script setup lang="ts">
import { watch } from 'vue'
import { useRoute } from 'vue-router'
import { useHoverCard } from '@/composables/useHoverCard'

defineProps<{
  label: string
}>()

const route = useRoute()

const { anchor, card, popped, cardStyle, close, keepOpen, scheduleClose, onEnter, onLeave } = useHoverCard(
  { width: 320, height: 360 },
  () => false,
  'beside',
)

watch(
  () => route.fullPath,
  () => close(),
)
</script>

<template>
  <div
    ref="anchor"
    class="flex shrink-0 items-center"
    data-notification-hover
    @click="close"
    @pointerenter="onEnter"
    @pointerleave="onLeave"
  >
    <slot />
  </div>

  <Teleport v-if="popped" to="body">
    <div
      ref="card"
      role="dialog"
      :aria-label="label"
      class="fixed z-[70]"
      :style="cardStyle"
      @pointerenter="keepOpen"
      @pointerleave="scheduleClose"
    >
      <slot name="card" />
    </div>
  </Teleport>
</template>
