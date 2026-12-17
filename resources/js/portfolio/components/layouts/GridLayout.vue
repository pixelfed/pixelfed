<script setup lang="ts">
import { computed, ref } from 'vue'
import { fitColumns, tileAspect } from '../../theme'
import type { PortfolioPost, PortfolioShape } from '../../types'
import { useElementWidth } from '../../useElementWidth'
import TileFigure from '../TileFigure.vue'

const props = withDefaults(
  defineProps<{
    posts: PortfolioPost[]
    columns: number
    shape: PortfolioShape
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
const count = computed(() => fitColumns('grid', props.columns, width.value))
</script>

<template>
  <div
    ref="root"
    class="grid gap-(--pf-gap)"
    :class="shape === 'original' ? 'items-start' : ''"
    :style="{ gridTemplateColumns: `repeat(${count}, minmax(0, 1fr))` }"
  >
    <TileFigure
      v-for="(post, index) in posts"
      :key="post.id"
      :post="post"
      :gallery="gallery"
      :aspect="tileAspect(shape, post.media[0])"
      :rounded="rounded"
      :caption="caption"
      :number="index + 1"
    />
  </div>
</template>
