<script setup lang="ts">
import { computed } from 'vue'
import PostLink from '@/components/PostLink.vue'
import { focusStyle, mediaFocus } from '@/lib/focus'
import type { ProfileBannerPhoto, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'

const props = withDefaults(
  defineProps<{
    photos: ProfileBannerPhoto[]
    statuses?: Status[]
    wide?: boolean
  }>(),
  {
    statuses: () => [],
    wide: true,
  },
)

const tiles = computed(() => props.photos.slice(0, props.wide ? 5 : 3))
const large = computed(() => tiles.value.length <= (props.wide ? 2 : 1))
const byId = computed(() => new Map(props.statuses.map((status) => [status.id, status])))

function source(photo: ProfileBannerPhoto): string {
  return large.value || mediaFocus(photo) ? photo.url : photo.preview_url
}

function placeholder(photo: ProfileBannerPhoto): string | null {
  const aspect = photo.width && photo.height ? photo.width / photo.height : 1
  return blurhashUrl(photo.blurhash, aspect)
}
</script>

<template>
  <div
    class="flex w-full gap-[3px] overflow-hidden"
    :class="wide ? 'h-[200px] rounded-[20px]' : 'h-[120px] rounded-2xl'"
  >
    <div v-if="!tiles.length" aria-hidden="true" class="size-full bg-linear-to-br from-screen via-tile to-tile" />
    <component
      :is="byId.get(photo.status_id) ? PostLink : 'div'"
      v-for="photo in tiles"
      :key="photo.status_id"
      v-bind="byId.get(photo.status_id) ? { status: byId.get(photo.status_id), siblings: statuses } : {}"
      class="relative block h-full min-w-0 flex-1 overflow-hidden bg-tile"
      tabindex="-1"
      aria-hidden="true"
    >
      <img
        v-if="placeholder(photo)"
        :src="placeholder(photo) ?? undefined"
        alt=""
        class="absolute inset-0 size-full object-cover"
        :style="focusStyle(photo)"
      />
      <img
        :src="source(photo)"
        alt=""
        loading="lazy"
        decoding="async"
        class="absolute inset-0 size-full object-cover"
        :style="focusStyle(photo)"
      />
    </component>
  </div>
</template>
