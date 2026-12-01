<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import type { MediaAttachment } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    media: MediaAttachment[]
    to?: RouteLocationRaw | null
    full?: boolean
  }>(),
  {
    to: null,
    full: false,
  },
)

const items = computed(() => props.media.slice(0, 4))
const single = computed(() => items.value.length === 1)

const singleStyle = computed(() => {
  const aspect = items.value[0]?.meta?.original?.aspect
  const ratio = aspect ? Math.min(Math.max(aspect, 0.8), 1.91) : 1.6
  return { aspectRatio: String(ratio) }
})

const gridClass = computed(() =>
  items.value.length === 3 ? 'grid-cols-2 grid-rows-2 aspect-[4/3]' : 'grid-cols-2 auto-rows-fr',
)

function tileClass(index: number): string {
  if (items.value.length === 3 && index === 0) {
    return 'row-span-2'
  }
  return items.value.length === 3 ? '' : 'aspect-square'
}

function src(item: MediaAttachment): string {
  return item.preview_url || item.url
}
</script>

<template>
  <div v-if="full" class="flex flex-col gap-2">
    <img
      v-for="item in items"
      :key="item.id"
      :src="item.url"
      :alt="item.description || ''"
      loading="lazy"
      class="block w-full rounded-2xl bg-tile"
    />
  </div>

  <div v-else-if="single" class="overflow-hidden rounded-2xl bg-tile" :style="singleStyle">
    <component :is="to ? 'RouterLink' : 'div'" :to="to ?? undefined" class="block size-full">
      <img :src="src(items[0])" :alt="items[0].description || ''" loading="lazy" class="size-full object-cover" />
    </component>
  </div>

  <div v-else-if="items.length > 1" class="grid gap-1 overflow-hidden rounded-2xl" :class="gridClass">
    <component
      :is="to ? 'RouterLink' : 'div'"
      v-for="(item, index) in items"
      :key="item.id"
      :to="to ?? undefined"
      class="block min-h-0 overflow-hidden bg-tile"
      :class="tileClass(index)"
    >
      <img :src="src(item)" :alt="item.description || ''" loading="lazy" class="size-full object-cover" />
    </component>
  </div>
</template>
