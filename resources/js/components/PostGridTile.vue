<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import PostLink from '@/components/PostLink.vue'
import PostTextTile from '@/components/PostTextTile.vue'
import VisibilityBadge from '@/components/VisibilityBadge.vue'
import type { Status } from '@/types/pixelfed'
import type { Tile } from '@/utils/gridTiles'
import { visibilityMeta } from '@/utils/visibility'

withDefaults(
  defineProps<{
    tile: Tile
    siblings: Status[]
    aspect: number
    visibility?: boolean
  }>(),
  {
    visibility: false,
  },
)
</script>

<template>
  <PostLink
    :status="tile.item"
    :siblings="siblings"
    :data-hero="`post:${(tile.item.reblog ?? tile.item).id}`"
    class="relative block overflow-hidden bg-tile"
    :style="{ aspectRatio: String(aspect) }"
  >
    <PostTextTile
      v-if="tile.kind === 'text'"
      :text="tile.text"
      :warning="tile.warning"
      :account="tile.account"
      :pinned="tile.pinned"
      :limited="visibility ? visibilityMeta(tile.item.reblog ?? tile.item) : null"
    />
    <img
      v-else-if="!tile.hidden"
      :src="tile.src"
      :alt="tile.alt"
      loading="lazy"
      class="absolute inset-0 size-full object-cover"
      :style="tile.position ? { objectPosition: tile.position } : undefined"
    />
    <template v-else>
      <img v-if="tile.cover" :src="tile.cover" alt="" class="absolute inset-0 size-full object-cover" />
      <span
        class="absolute inset-0 flex items-center justify-center"
        :class="tile.cover ? 'bg-black/25 text-white' : 'text-mute'"
      >
        <AppIcon name="eye-off-outline" :size="24" />
        <span class="sr-only">Sensitive content</span>
      </span>
    </template>
    <VisibilityBadge v-if="visibility && tile.kind === 'media' && !tile.pinned" :status="tile.item" />
    <span v-if="tile.kind === 'media' && tile.pinned" class="absolute top-2.5 left-2.5 text-white drop-shadow">
      <AppIcon name="pin" :size="18" />
      <span class="sr-only">Pinned</span>
    </span>
    <span
      v-if="tile.kind === 'media' && (tile.album || tile.video)"
      class="absolute top-2.5 right-2.5 text-white drop-shadow"
    >
      <AppIcon :name="tile.video ? 'play' : 'albums-outline'" :size="20" />
    </span>
  </PostLink>
</template>
