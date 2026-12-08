<script setup lang="ts">
import { computed } from 'vue'
import type { PortfolioPost } from '../types'
import PfText from './PfText.vue'
import PhotoTile from './PhotoTile.vue'

const props = withDefaults(
  defineProps<{
    post: PortfolioPost
    gallery: string | null
    aspect: number
    rounded: string
    caption?: 'none' | 'plain' | 'index'
    number?: number
  }>(),
  {
    caption: 'none',
    number: 0,
  },
)

const text = computed(() => props.post.caption?.split('\n')[0] ?? '')
const label = computed(() => String(props.number).padStart(2, '0'))
</script>

<template>
  <PhotoTile v-if="caption === 'none'" :post="post" :gallery="gallery" :aspect="aspect" :rounded="rounded" />
  <figure v-else class="m-0 flex min-w-0 flex-col gap-2.5">
    <PhotoTile :post="post" :gallery="gallery" :aspect="aspect" :rounded="rounded" />
    <figcaption v-if="caption === 'index'" class="pf-mono flex justify-between gap-3 text-[12px] text-(--pf-mute)">
      <span class="min-w-0 truncate text-(--pf-ink)"><PfText :text="text" :emojis="post.emojis" /></span>
      <span class="shrink-0">{{ label }}</span>
    </figcaption>
    <figcaption v-else-if="text" class="line-clamp-2 text-[13px] text-(--pf-mute)">
      <PfText :text="text" :emojis="post.emojis" />
    </figcaption>
  </figure>
</template>
