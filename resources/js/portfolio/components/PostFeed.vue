<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PortfolioViewModel } from '../model'
import { GAPS } from '../theme'
import type { PortfolioLayout } from '../types'
import GridLayout from './layouts/GridLayout.vue'
import MasonryLayout from './layouts/MasonryLayout.vue'
import RowsLayout from './layouts/RowsLayout.vue'
import SlideshowLayout from './layouts/SlideshowLayout.vue'

const props = withDefaults(
  defineProps<{
    model: PortfolioViewModel
    rounded?: string
    caption?: 'none' | 'plain' | 'index'
    layout?: PortfolioLayout | null
    slide?: number
  }>(),
  {
    rounded: '',
    caption: 'none',
    layout: null,
    slide: 0,
  },
)

const emit = defineEmits<{
  more: []
  slide: [index: number]
}>()

const { t } = useI18n()
const sentinel = ref<HTMLElement | null>(null)
let observer: IntersectionObserver | null = null

const active = computed(() => props.layout ?? props.model.settings.layout)
const gap = computed(() => GAPS[props.model.settings.spacing] ?? GAPS.small)

watch(
  [sentinel, () => props.model.interactive, () => props.model.done],
  ([el, interactive, done]) => {
    observer?.disconnect()
    observer = null
    if (!el || !interactive || done) {
      return
    }
    observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          emit('more')
        }
      },
      { rootMargin: '800px 0px' },
    )
    observer.observe(el)
  },
  { immediate: true },
)

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <div class="flex flex-col">
    <p v-if="!model.posts.length && model.done" class="py-16 text-center text-(--pf-mute)">
      {{ t('webui.portfolio.post_feed.empty') }}
    </p>

    <SlideshowLayout
      v-else-if="active === 'slideshow'"
      :posts="model.posts"
      :gallery="model.galleryId"
      :done="model.done"
      :interactive="model.interactive"
      :start="slide"
      @more="emit('more')"
      @change="emit('slide', $event)"
    />
    <MasonryLayout
      v-else-if="active === 'masonry'"
      :posts="model.posts"
      :columns="model.settings.columns"
      :gallery="model.galleryId"
      :rounded="rounded"
      :caption="caption"
    />
    <RowsLayout
      v-else-if="active === 'rows'"
      :posts="model.posts"
      :gap="gap"
      :gallery="model.galleryId"
      :rounded="rounded"
      :captions="caption !== 'none'"
    />
    <GridLayout
      v-else
      :posts="model.posts"
      :columns="model.settings.columns"
      :shape="model.settings.shape"
      :gallery="model.galleryId"
      :rounded="rounded"
      :caption="caption"
    />

    <div v-if="active !== 'slideshow' && !model.done" ref="sentinel" class="h-px" aria-hidden="true" />
    <p v-if="model.loading" class="py-8 text-center text-[13px] text-(--pf-mute)" role="status">
      {{ t('webui.common.loading') }}
    </p>
  </div>
</template>
