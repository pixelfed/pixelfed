<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { IconName } from '@/utils/ionicons'

withDefaults(
  defineProps<{
    icon: IconName
    label: string
    size?: number
    pressed?: boolean
    tone?: 'default' | 'like' | 'accent' | 'off'
    dot?: boolean
    inert?: boolean
  }>(),
  {
    size: 24,
    pressed: undefined,
    tone: 'default',
    dot: false,
    inert: false,
  },
)
</script>

<template>
  <button
    type="button"
    :aria-label="label"
    :aria-pressed="pressed"
    :aria-disabled="inert || undefined"
    class="relative flex size-touch shrink-0 items-center justify-center rounded-full"
    :class="[
      tone === 'like' ? 'text-like' : tone === 'accent' ? 'text-accent' : tone === 'off' ? 'text-off' : '',
      inert ? 'cursor-default' : 'hover:bg-tile',
    ]"
  >
    <AppIcon :name="icon" :size="size" />
    <span v-if="dot" class="absolute top-[7px] right-[6px] size-2.5 rounded-full bg-accent ring-2 ring-bg" />
  </button>
</template>
