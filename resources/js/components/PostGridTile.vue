<script setup lang="ts">
import { ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GifLoop from '@/components/GifLoop.vue'
import GridCounts from '@/components/GridCounts.vue'
import PostLink from '@/components/PostLink.vue'
import PostTextTile from '@/components/PostTextTile.vue'
import VideoStill from '@/components/VideoStill.vue'
import VisibilityBadge from '@/components/VisibilityBadge.vue'
import type { Status } from '@/types/pixelfed'
import type { Tile } from '@/utils/gridTiles'
import { postIcon } from '@/utils/media'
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

const hovered = ref(false)
</script>

<template>
  <PostLink
    :status="tile.item"
    :siblings="siblings"
    :data-hero="`post:${(tile.item.reblog ?? tile.item).id}`"
    class="group/tile relative block overflow-hidden bg-tile"
    :style="{ aspectRatio: String(aspect) }"
    @pointerenter="hovered = $event.pointerType === 'mouse'"
    @pointerleave="hovered = false"
  >
    <PostTextTile
      v-if="tile.kind === 'text'"
      :text="tile.text"
      :warning="tile.warning"
      :account="tile.account"
      :pinned="tile.pinned"
      :limited="visibility ? visibilityMeta(tile.item.reblog ?? tile.item) : null"
      :emojis="(tile.item.reblog ?? tile.item).emojis"
    />
    <template v-else-if="!tile.hidden">
      <VideoStill v-if="tile.still" :src="tile.still" :position="tile.position" />
      <img
        v-else
        :src="tile.src"
        :alt="tile.alt"
        loading="lazy"
        class="absolute inset-0 size-full object-cover"
        :style="tile.position ? { objectPosition: tile.position } : undefined"
      />
      <GifLoop v-if="tile.gif" :src="tile.gif" :hovered="hovered" :position="tile.position" :chip="!tile.album" />
      <GridCounts :status="tile.item" />
    </template>
    <template v-else>
      <img v-if="tile.cover" :src="tile.cover" alt="" class="absolute inset-0 size-full object-cover" />
      <span
        class="absolute inset-0 flex items-center justify-center"
        :class="tile.cover ? 'bg-black/25 text-white' : 'text-mute'"
      >
        <AppIcon name="eye-off-outline" :size="24" />
        <span class="sr-only">{{ tile.filtered ? `Filtered: ${tile.filtered}` : 'Sensitive content' }}</span>
      </span>
    </template>
    <VisibilityBadge v-if="visibility && tile.kind === 'media' && !tile.pinned" :status="tile.item" />
    <span v-if="tile.kind === 'media' && tile.pinned" class="absolute top-2.5 left-2.5 text-white drop-shadow">
      <AppIcon name="pin" :size="18" />
      <span class="sr-only">Pinned</span>
    </span>
    <span
      v-if="tile.kind === 'media' && (tile.album || tile.video || tile.quote)"
      class="absolute top-2.5 right-2.5 flex items-center gap-1.5 text-white drop-shadow"
    >
      <AppIcon v-if="tile.quote" name="quote" :size="18" />
      <span v-if="tile.quote" class="sr-only">Quote</span>
      <AppIcon
        v-if="tile.album || tile.video"
        :name="postIcon((tile.item.reblog ?? tile.item).media_attachments, tile.video)"
        :size="20"
      />
    </span>
    <span
      v-if="tile.kind === 'media' && tile.badge && !tile.hidden"
      class="absolute right-2 bottom-2 flex h-5 items-center rounded-md px-1.5 text-[11px] font-bold text-white tabular-nums"
      :class="tile.live ? 'bg-badge' : 'bg-black/70'"
      data-tile-badge
    >
      {{ tile.badge }}
    </span>
  </PostLink>
</template>
