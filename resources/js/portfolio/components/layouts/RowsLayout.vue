<script setup lang="ts">
import { computed, ref } from 'vue'
import { mediaAspect } from '../../theme'
import type { PortfolioPost } from '../../types'
import { useElementWidth } from '../../useElementWidth'
import PfText from '../PfText.vue'
import PhotoTile from '../PhotoTile.vue'

const props = withDefaults(
  defineProps<{
    posts: PortfolioPost[]
    gap: number
    gallery: string | null
    rounded: string
    maxRows?: number
    fillLast?: boolean
    captions?: boolean
  }>(),
  {
    maxRows: 0,
    fillLast: false,
    captions: false,
  },
)

const root = ref<HTMLElement | null>(null)
const width = useElementWidth(root)

const rows = computed(() => {
  const available = width.value || 1120
  const target = available < 640 ? 170 : available < 1000 ? 240 : 300
  const result: { height: number; full: boolean; items: { post: PortfolioPost; aspect: number }[] }[] = []
  let row: { post: PortfolioPost; aspect: number }[] = []
  let sum = 0

  for (const post of props.posts) {
    const aspect = mediaAspect(post.media[0])
    row.push({ post, aspect })
    sum += aspect
    if (sum * target + props.gap * (row.length - 1) >= available) {
      result.push({ height: (available - props.gap * (row.length - 1)) / sum, full: true, items: row })
      row = []
      sum = 0
    }
  }

  if (row.length) {
    const fitted = (available - props.gap * (row.length - 1)) / sum
    result.push(
      props.fillLast
        ? { height: Math.min(fitted, target * 1.6), full: fitted <= target * 1.6, items: row }
        : { height: target, full: false, items: row },
    )
  }

  return props.maxRows ? result.slice(0, props.maxRows) : result
})
</script>

<template>
  <div ref="root" class="flex flex-col gap-(--pf-gap)">
    <div v-for="(row, index) in rows" :key="index" class="flex gap-(--pf-gap)">
      <figure
        v-for="item in row.items"
        :key="item.post.id"
        class="m-0 flex min-w-0 flex-col gap-2.5"
        :style="row.full ? { flex: `${item.aspect} 1 0` } : { width: `${item.aspect * row.height}px`, flex: 'none' }"
      >
        <div :style="{ height: `${row.height}px` }">
          <PhotoTile :post="item.post" :gallery="gallery" :rounded="rounded" />
        </div>
        <figcaption v-if="captions && item.post.caption" class="line-clamp-2 text-[13px] text-(--pf-mute)">
          <PfText :text="item.post.caption" :emojis="item.post.emojis" />
        </figcaption>
      </figure>
    </div>
  </div>
</template>
