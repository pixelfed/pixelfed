<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import PostLink from '@/components/PostLink.vue'
import PostTextTile from '@/components/PostTextTile.vue'
import { cornerClass, useFeedSettings, type CornerSurface, type FeedCorners } from '@/composables/useFeedSettings'
import type { Account, ProfileSpacing, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { feedAspect, isVideo, masonryAspect } from '@/utils/media'
import { contentWarning, plainText } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    statuses: Status[]
    variant?: 'square' | 'masonry'
    feature?: boolean
    columns?: number
    pinned?: string[]
    showText?: boolean
    contain?: boolean
    portrait?: boolean
    spacing?: ProfileSpacing
    corners?: FeedCorners
  }>(),
  {
    variant: 'square',
    feature: false,
    columns: 3,
    pinned: () => [],
    showText: false,
    contain: false,
    portrait: false,
    spacing: undefined,
    corners: undefined,
  },
)

interface TextTile {
  kind: 'text'
  key: string
  item: Status
  aspect: number
  text: string
  warning: string | null
  account: Account
  pinned: boolean
}

interface MediaTile {
  kind: 'media'
  key: string
  item: Status
  src: string
  alt: string
  aspect: number
  album: boolean
  video: boolean
  hidden: boolean
  cover: string | null
  pinned: boolean
}

type Tile = TextTile | MediaTile

const { settings, corner } = useFeedSettings()

const GAPS: Record<ProfileSpacing, string> = { none: 'gap-0', small: 'gap-1', large: 'gap-3' }
const squareGap = computed(() => GAPS[props.spacing ?? 'small'])
const masonryGap = computed(() => GAPS[props.spacing ?? 'large'])

function tileCorner(surface: CornerSurface): string {
  return props.corners ? cornerClass(surface, props.corners) : corner(surface)
}

const tiles = computed<Tile[]>(() =>
  props.statuses.flatMap((item): Tile[] => {
    const status = item.reblog ?? item
    const media = status.media_attachments?.[0]
    if (!media) {
      if (!props.showText) {
        return []
      }
      const text = plainText(status)
      if (!text) {
        return []
      }
      return [
        {
          kind: 'text',
          key: item.id,
          item,
          aspect: 1,
          text,
          warning: contentWarning(status),
          account: status.account,
          pinned: props.pinned.includes(item.id),
        },
      ]
    }
    const aspect = props.variant === 'masonry' ? masonryAspect(media) : feedAspect(media)
    return [
      {
        kind: 'media',
        key: item.id,
        item,
        src: media.preview_url || media.url,
        alt: media.description ?? '',
        aspect,
        album: (status.media_attachments?.length ?? 0) > 1,
        video: isVideo(media),
        hidden: !!status.sensitive && (settings.value.blurSensitive || !!status.spoiler_text?.trim()),
        cover: status.sensitive ? blurhashUrl(media.blurhash, aspect) : null,
        pinned: props.pinned.includes(item.id),
      },
    ]
  }),
)

const stacks = computed(() => {
  const out: Tile[][] = Array.from({ length: props.columns }, () => [])
  const heights = out.map(() => 0)
  for (const tile of tiles.value) {
    const target = heights.indexOf(Math.min(...heights))
    out[target].push(tile)
    heights[target] += 1 / tile.aspect
  }
  return out
})
</script>

<template>
  <div
    v-if="variant === 'square'"
    class="grid"
    :class="squareGap"
    :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
  >
    <PostLink
      v-for="(tile, index) in tiles"
      :key="tile.key"
      :status="tile.item"
      :siblings="statuses"
      :data-hero="`post:${(tile.item.reblog ?? tile.item).id}`"
      class="relative block overflow-hidden bg-tile"
      :class="[
        portrait ? 'aspect-[4/5]' : 'aspect-square',
        tileCorner('tile'),
        feature && index === 0 ? 'col-span-2 row-span-2' : '',
      ]"
    >
      <PostTextTile
        v-if="tile.kind === 'text'"
        :text="tile.text"
        :warning="tile.warning"
        :account="tile.account"
        :pinned="tile.pinned"
      />
      <template v-else-if="!tile.hidden">
        <img
          v-if="contain"
          :src="tile.src"
          alt=""
          aria-hidden="true"
          loading="lazy"
          data-grid-fill
          class="absolute inset-0 size-full scale-125 object-cover blur-2xl saturate-[1.15]"
        />
        <img
          :src="tile.src"
          :alt="tile.alt"
          loading="lazy"
          class="absolute inset-0 size-full"
          :class="contain ? 'object-contain' : 'object-cover'"
        />
      </template>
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
  </div>

  <div v-else class="grid" :class="masonryGap" :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }">
    <div v-for="(stack, column) in stacks" :key="column" class="flex flex-col" :class="masonryGap">
      <PostLink
        v-for="tile in stack"
        :key="tile.key"
        :status="tile.item"
        :siblings="statuses"
        :data-hero="`post:${(tile.item.reblog ?? tile.item).id}`"
        class="relative block overflow-hidden bg-tile"
        :class="tileCorner('masonry')"
        :style="{ aspectRatio: String(tile.aspect) }"
      >
        <PostTextTile
          v-if="tile.kind === 'text'"
          :text="tile.text"
          :warning="tile.warning"
          :account="tile.account"
          :pinned="tile.pinned"
        />
        <img
          v-else-if="!tile.hidden"
          :src="tile.src"
          :alt="tile.alt"
          loading="lazy"
          class="absolute inset-0 size-full object-cover"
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
    </div>
  </div>
</template>
