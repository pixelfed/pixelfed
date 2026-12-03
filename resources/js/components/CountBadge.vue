<script setup lang="ts">
import { formatBadge } from '@/utils/format'

withDefaults(defineProps<{ count: number; ring?: 'bg' | 'surface' }>(), { ring: 'bg' })
</script>

<template>
  <span
    v-if="count > 0"
    aria-hidden="true"
    data-count-badge
    class="pointer-events-none absolute -top-1.5 left-[15px] flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-badge px-[5px] text-[11px] leading-none font-bold text-white tabular-nums ring-2"
    :class="ring === 'surface' ? 'ring-surface' : 'ring-bg'"
  >
    {{ formatBadge(count) }}
  </span>
</template>
