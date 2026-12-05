<script setup lang="ts">
import { computed } from 'vue'
import CollectionCover from '@/components/CollectionCover.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { CollectionThumbnail, PinnedCollection, ProfileCollectionStyle } from '@/types/pixelfed'
import { collectionHidden } from '@/utils/collections'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    collection: PinnedCollection
    kind: ProfileCollectionStyle
    size: number
    compact?: boolean
  }>(),
  {
    compact: false,
  },
)

const { settings } = useFeedSettings()

const hidden = computed(() => collectionHidden(props.collection, settings.value.blurSensitive))
const previews = computed<CollectionThumbnail[]>(() =>
  props.collection.previews?.length
    ? props.collection.previews
    : props.collection.thumbnail
      ? [props.collection.thumbnail]
      : [],
)
const backs = computed(() => [
  previews.value[1] ?? props.collection.thumbnail,
  previews.value[2] ?? props.collection.thumbnail,
])
const title = computed(() => props.collection.title?.trim() || 'Untitled')
const count = computed(() => pluralize(props.collection.post_count, 'post', 'posts'))
const height = computed(() => {
  if (props.kind === 'portrait') {
    return Math.round(props.size * 1.25)
  }
  if (props.kind === 'overlay') {
    return Math.round(props.size * 0.75)
  }
  return props.size
})
const px = (value: number) => `${value}px`

function cellHidden(thumb: CollectionThumbnail): boolean {
  return props.collection.sensitive || (settings.value.blurSensitive && !!thumb.sensitive)
}
</script>

<template>
  <span
    v-if="kind === 'overlay'"
    data-pinned-card
    class="relative block overflow-hidden rounded-[14px]"
    :style="{ width: px(size), height: px(height) }"
  >
    <CollectionCover :thumb="collection.thumbnail" :hidden="hidden" :aspect="4 / 3" />
    <span aria-hidden="true" class="absolute inset-0 bg-linear-to-b from-transparent from-40% to-black/60" />
    <span class="absolute inset-x-3 bottom-2.5 flex flex-col text-left text-white">
      <span class="truncate font-bold" :class="compact ? 'text-[14px]' : 'text-[15px]'">{{ title }}</span>
      <span class="text-caption opacity-85">{{ count }}</span>
    </span>
  </span>

  <span
    v-else
    data-pinned-card
    class="flex flex-col gap-2 text-left"
    :class="kind === 'circle' ? 'items-center text-center' : ''"
    :style="{ width: px(kind === 'circle' ? size + 12 : size) }"
  >
    <span v-if="kind === 'circle'" class="rounded-full p-[3px] shadow-[inset_0_0_0_2px_var(--color-line)]">
      <span class="relative block overflow-hidden rounded-full" :style="{ width: px(size - 6), height: px(size - 6) }">
        <CollectionCover :thumb="collection.thumbnail" :hidden="hidden" :icon-size="18" />
      </span>
    </span>

    <span
      v-else-if="kind === 'mosaic'"
      class="relative grid grid-cols-2 gap-0.5 overflow-hidden rounded-xl bg-tile"
      :style="{ width: px(size), height: px(size) }"
    >
      <span v-if="collection.sensitive && hidden" class="absolute inset-0">
        <CollectionCover :thumb="collection.thumbnail" hidden />
      </span>
      <template v-else>
        <span v-for="index in 4" :key="index" class="relative">
          <CollectionCover
            v-if="previews[index - 1]"
            :thumb="previews[index - 1]"
            :hidden="cellHidden(previews[index - 1])"
            :icon-size="16"
          />
        </span>
      </template>
    </span>

    <span v-else-if="kind === 'stack'" class="relative mt-2 block" :style="{ width: px(size), height: px(size) }">
      <span
        v-for="(thumb, index) in backs"
        :key="index"
        aria-hidden="true"
        class="absolute inset-0 overflow-hidden rounded-xl shadow-[0_1px_3px_rgb(0_0_0/0.18)]"
        :style="{ transform: `rotate(${index === 0 ? -7 : 5}deg)`, transformOrigin: '50% 90%' }"
      >
        <CollectionCover :thumb="thumb" :hidden="hidden || (!!thumb && cellHidden(thumb))" :icon-size="16" />
        <span class="absolute inset-0" :class="index === 0 ? 'bg-surface/45' : 'bg-surface/25'" />
      </span>
      <span class="relative block size-full overflow-hidden rounded-xl shadow-[0_2px_6px_rgb(0_0_0/0.2)]">
        <CollectionCover :thumb="collection.thumbnail" :hidden="hidden" />
      </span>
    </span>

    <span v-else class="relative block overflow-hidden rounded-xl" :style="{ width: px(size), height: px(height) }">
      <CollectionCover :thumb="collection.thumbnail" :hidden="hidden" :aspect="kind === 'portrait' ? 0.8 : 1" />
    </span>

    <span class="flex w-full min-w-0 flex-col gap-0.5" :class="kind === 'circle' ? 'items-center' : ''">
      <span
        class="w-full truncate leading-tight font-semibold"
        :class="kind === 'circle' ? (compact ? 'text-[12px]' : 'text-[13px]') : compact ? 'text-[13px]' : 'text-[14px]'"
      >
        {{ title }}
      </span>
      <span v-if="kind !== 'circle'" class="text-caption text-mute">{{ count }}</span>
    </span>
  </span>
</template>
