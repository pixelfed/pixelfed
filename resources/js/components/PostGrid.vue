<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GifLoop from '@/components/GifLoop.vue'
import GridCounts from '@/components/GridCounts.vue'
import PostGridTile from '@/components/PostGridTile.vue'
import PostLink from '@/components/PostLink.vue'
import PostTextTile from '@/components/PostTextTile.vue'
import VideoStill from '@/components/VideoStill.vue'
import VisibilityBadge from '@/components/VisibilityBadge.vue'
import { cornerClass, useFeedSettings, type CornerSurface, type FeedCorners } from '@/composables/useFeedSettings'
import { useStatusFilters } from '@/composables/useStatusFilters'
import { cropSrc, focusPosition, hasFocus } from '@/lib/focus'
import type { ProfileSpacing, Status } from '@/types/pixelfed'
import type { FilterContext } from '@/types/settings'
import { blurhashUrl } from '@/utils/blurhash'
import type { Tile } from '@/utils/gridTiles'
import { feedAspect, isGif, isVideo, markLoaded, masonryAspect, needsFrame, postIcon } from '@/utils/media'
import { videoAspect, videoBadge } from '@/utils/remoteVideo'
import { contentWarning, plainText } from '@/utils/statuses'
import { visibilityMeta } from '@/utils/visibility'

const props = withDefaults(
  defineProps<{
    statuses: Status[]
    variant?: 'square' | 'masonry'
    feature?: boolean
    featureId?: string | null
    columns?: number
    pinned?: string[]
    showText?: boolean
    contain?: boolean
    portrait?: boolean
    spacing?: ProfileSpacing
    corners?: FeedCorners
    visibility?: boolean
    revealed?: boolean
    filterContext?: FilterContext | null
  }>(),
  {
    variant: 'square',
    feature: false,
    featureId: null,
    columns: 3,
    pinned: () => [],
    showText: false,
    contain: false,
    portrait: false,
    spacing: undefined,
    corners: undefined,
    visibility: false,
    revealed: false,
    filterContext: null,
  },
)

const { settings, corner } = useFeedSettings()
const { verdict } = useStatusFilters(() => props.filterContext)
const hovered = ref<string | null>(null)

const GAPS: Record<ProfileSpacing, string> = { none: 'gap-0', small: 'gap-1', large: 'gap-3' }
const GAP_PX: Record<ProfileSpacing, number> = { none: 0, small: 4, large: 12 }
const squareGap = computed(() => GAPS[props.spacing ?? 'small'])
const masonryGap = computed(() => GAPS[props.spacing ?? 'large'])
const featureHeight = computed(() => {
  const gap = GAP_PX[props.spacing ?? 'small']
  const ratio = props.portrait ? 1.25 : 1
  return `calc((100cqw - ${(props.columns - 1) * gap}px) / ${props.columns} * ${ratio * 2} + ${gap}px)`
})

function tileCorner(surface: CornerSurface): string {
  return props.corners ? cornerClass(surface, props.corners) : corner(surface)
}

const tiles = computed<Tile[]>(() =>
  props.statuses.flatMap((item): Tile[] => {
    const status = item.reblog ?? item
    const filter = verdict(item)
    if (filter?.action === 'hide') {
      return []
    }
    const filtered = filter ? filter.title : null
    const media = status.media_attachments?.[0]
    const video = media ? null : (status.video ?? null)
    if (video) {
      return [
        {
          kind: 'media',
          key: item.id,
          item,
          src: video.thumbnail?.url ?? '',
          alt: video.thumbnail ? video.title : '',
          aspect: videoAspect(video, props.variant === 'masonry' ? 'masonry' : 'feed'),
          album: false,
          video: true,
          quote: !!status.quote,
          gif: null,
          still: null,
          hidden:
            !!filtered ||
            (!props.revealed && !!status.sensitive && (settings.value.blurSensitive || !!status.spoiler_text?.trim())),
          cover: null,
          pinned: props.pinned.includes(item.id),
          filtered,
          badge: videoBadge(video),
          live: video.live,
        },
      ]
    }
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
          warning: filtered ? `Filtered: ${filtered}` : contentWarning(status),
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
        src: cropSrc(media),
        position: hasFocus(media) ? focusPosition(media) : undefined,
        alt: media.description ?? '',
        aspect,
        album: (status.media_attachments?.length ?? 0) > 1,
        video: isVideo(media) && !isGif(media),
        quote: !!status.quote,
        gif: isGif(media) ? media.url : null,
        still: needsFrame(media) && media ? media.url : null,
        hidden:
          !!filtered ||
          (!props.revealed && !!status.sensitive && (settings.value.blurSensitive || !!status.spoiler_text?.trim())),
        cover: status.sensitive || filtered ? blurhashUrl(media.blurhash, aspect) : null,
        pinned: props.pinned.includes(item.id),
        filtered,
      },
    ]
  }),
)

function hover(event: PointerEvent, tile: Tile) {
  if (event.pointerType === 'mouse' && tile.kind === 'media' && tile.gif) {
    hovered.value = tile.key
  }
}

const featured = computed(() => props.feature && (!props.featureId || tiles.value[0]?.item.id === props.featureId))
const masonryFeature = computed(() =>
  props.variant === 'masonry' && featured.value && props.columns >= 2 ? (tiles.value[0] ?? null) : null,
)
const featureAspect = computed(() => Math.min(1.91, Math.max(0.8, masonryFeature.value?.aspect ?? 1)))

const stacks = computed(() => {
  const out: Tile[][] = Array.from({ length: props.columns }, () => [])
  const heights = out.map(() => 0)
  let list = tiles.value
  if (masonryFeature.value) {
    list = tiles.value.slice(1)
    heights[0] = 2 / featureAspect.value
    heights[1] = 2 / featureAspect.value
  }
  for (const tile of list) {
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
    :class="[squareGap, featured ? '@container' : '']"
    :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
  >
    <PostLink
      v-for="(tile, index) in tiles"
      :key="tile.key"
      :status="tile.item"
      :siblings="statuses"
      :data-hero="`post:${(tile.item.reblog ?? tile.item).id}`"
      class="group/tile relative block overflow-hidden bg-tile has-[img[data-loaded]]:bg-transparent"
      :class="[
        featured && index === 0 ? 'col-span-2 row-span-2' : portrait ? 'aspect-[4/5]' : 'aspect-square',
        tileCorner('tile'),
      ]"
      :style="featured && index === 0 ? { height: featureHeight } : undefined"
      :data-feature="featured && index === 0 ? '' : undefined"
      @pointerenter="hover($event, tile)"
      @pointerleave="hovered = null"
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
        <VideoStill
          v-if="tile.kind === 'media' && tile.still"
          :src="tile.still"
          :fit="contain ? 'contain' : 'cover'"
          :position="!contain ? tile.position : undefined"
        />
        <template v-else>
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
            :style="!contain && tile.position ? { objectPosition: tile.position } : undefined"
            @load="markLoaded"
          />
        </template>
        <GifLoop
          v-if="tile.kind === 'media' && tile.gif"
          :src="tile.gif"
          :hovered="hovered === tile.key"
          :fit="contain ? 'contain' : 'cover'"
          :position="!contain ? tile.position : undefined"
          :chip="!tile.album"
        />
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
  </div>

  <div v-else class="grid" :class="masonryGap" :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }">
    <div v-if="masonryFeature" class="col-span-2 flex flex-col" :class="masonryGap">
      <PostGridTile
        :tile="masonryFeature"
        :siblings="statuses"
        :aspect="featureAspect"
        :visibility="visibility"
        :class="tileCorner('masonry')"
        data-feature
      />
      <div class="grid grid-cols-2" :class="masonryGap">
        <div v-for="column in [0, 1]" :key="column" class="flex flex-col" :class="masonryGap">
          <PostGridTile
            v-for="tile in stacks[column]"
            :key="tile.key"
            :tile="tile"
            :siblings="statuses"
            :aspect="tile.aspect"
            :visibility="visibility"
            :class="tileCorner('masonry')"
          />
        </div>
      </div>
    </div>
    <template v-for="(stack, column) in stacks" :key="column">
      <div v-if="!masonryFeature || column >= 2" class="flex flex-col" :class="masonryGap">
        <PostGridTile
          v-for="tile in stack"
          :key="tile.key"
          :tile="tile"
          :siblings="statuses"
          :aspect="tile.aspect"
          :visibility="visibility"
          :class="tileCorner('masonry')"
        />
      </div>
    </template>
  </div>
</template>
