<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { Status } from '@/types/pixelfed'
import { formatShortCount } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

const props = defineProps<{
  status: Status
}>()

const counts = computed(() => {
  const post = props.status.reblog ?? props.status
  const all: { key: string; icon: IconName; size: number; value: number }[] = [
    { key: 'likes', icon: 'heart', size: 18, value: post.favourites_count ?? 0 },
    { key: 'comments', icon: 'chatbubble', size: 17, value: post.reply_count ?? 0 },
    { key: 'shares', icon: 'sync', size: 18, value: post.reblogs_count ?? 0 },
  ]
  return all.filter((count) => count.value > 0).map((count) => ({ ...count, text: formatShortCount(count.value) }))
})
</script>

<template>
  <span
    v-if="counts.length"
    aria-hidden="true"
    class="pointer-events-none absolute inset-0 hidden flex-wrap content-center items-center justify-center gap-x-5 gap-y-1 bg-black/40 px-3 text-[15px] font-bold text-white tabular-nums [text-shadow:0_1px_2px_rgb(0_0_0/0.35)] group-hover/tile:flex group-focus-visible/tile:flex"
    data-grid-counts
  >
    <span v-for="count in counts" :key="count.key" class="flex items-center gap-1.5" :data-count="count.key">
      <AppIcon :name="count.icon" :size="count.size" />
      {{ count.text }}
    </span>
  </span>
</template>
