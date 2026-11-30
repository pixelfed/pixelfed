<script setup lang="ts">
import { computed, ref } from 'vue'
import { fitColumns, mediaAspect } from '../../theme'
import type { PortfolioPost } from '../../types'
import { useElementWidth } from '../../useElementWidth'
import TileFigure from '../TileFigure.vue'

const props = withDefaults(
  defineProps<{
    posts: PortfolioPost[]
    columns: number
    gallery: string | null
    rounded: string
    caption?: 'none' | 'plain' | 'index'
  }>(),
  {
    caption: 'none',
  },
)

const root = ref<HTMLElement | null>(null)
const width = useElementWidth(root)

const stacks = computed(() => {
  const count = fitColumns('masonry', props.columns, width.value)
  const extra = props.caption === 'none' ? 0 : 0.12
  const columns = Array.from({ length: count }, () => ({
    height: 0,
    items: [] as { post: PortfolioPost; number: number }[],
  }))
  props.posts.forEach((post, index) => {
    const shortest = columns.reduce((min, column) => (column.height < min.height ? column : min), columns[0])
    shortest.items.push({ post, number: index + 1 })
    shortest.height += 1 / mediaAspect(post.media[0]) + extra
  })
  return columns
})
</script>

<template>
  <div ref="root" class="flex items-start gap-(--pf-gap)">
    <div v-for="(column, index) in stacks" :key="index" class="flex min-w-0 flex-1 flex-col gap-(--pf-gap)">
      <TileFigure
        v-for="item in column.items"
        :key="item.post.id"
        :post="item.post"
        :gallery="gallery"
        :aspect="mediaAspect(item.post.media[0])"
        :rounded="rounded"
        :caption="caption"
        :number="item.number"
      />
    </div>
  </div>
</template>
