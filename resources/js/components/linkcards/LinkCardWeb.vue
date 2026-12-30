<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { LinkPreviewData } from '@/types/direct'
import { blurhashUrl } from '@/utils/blurhash'
import { wideImage } from '@/utils/linkCards'

const props = defineProps<{
  url: string
  data: LinkPreviewData
}>()

const layout = computed(() => (props.data.image ? (wideImage(props.data) ? 'large' : 'side') : 'text'))
const title = computed(() => props.data.title || props.data.host)
const placeholder = computed(() => blurhashUrl(props.data.image?.blurhash, layout.value === 'large' ? 1.91 : 1))
</script>

<template>
  <article
    class="relative flex w-[300px] max-w-full overflow-hidden rounded-[18px] border border-line bg-surface text-left text-ink"
    :class="layout === 'side' ? 'min-h-[104px] flex-row' : 'flex-col'"
    data-link-card="link"
    :data-layout="layout"
  >
    <a
      :href="url"
      target="_blank"
      rel="noopener noreferrer nofollow ugc"
      :aria-label="`${title}, ${data.host}`"
      class="absolute inset-0 z-10 rounded-[18px]"
    />
    <span
      v-if="data.image"
      class="relative block shrink-0 overflow-hidden bg-tile bg-cover bg-center"
      :class="layout === 'large' ? 'aspect-[1.91/1] w-full' : 'w-[104px]'"
      :style="placeholder ? { backgroundImage: `url(${placeholder})` } : undefined"
    >
      <img
        :src="data.image.url"
        alt=""
        class="absolute inset-0 size-full object-cover"
        loading="lazy"
        decoding="async"
      />
    </span>
    <span
      class="flex min-w-0 flex-1 flex-col"
      :class="layout === 'side' ? 'gap-[3px] px-3 pt-2.5 pb-[11px]' : 'gap-1 px-3.5 pt-3 pb-3.5'"
    >
      <b
        class="line-clamp-2 leading-[1.3] font-semibold tracking-[-0.01em] wrap-anywhere"
        :class="layout === 'side' ? 'text-[14px]' : 'text-[15px]'"
      >
        {{ title }}
      </b>
      <span
        v-if="data.description"
        class="text-small leading-[1.4] wrap-anywhere text-mute"
        :class="layout === 'side' ? 'line-clamp-1' : 'line-clamp-2'"
      >
        {{ data.description }}
      </span>
      <span class="mt-1 flex min-w-0 items-center gap-1.5 text-caption text-mute">
        <AppIcon name="globe-outline" :size="13" />
        <span class="truncate">{{ data.host }}</span>
      </span>
    </span>
  </article>
</template>
