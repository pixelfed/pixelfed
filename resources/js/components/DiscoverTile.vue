<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GifLoop from '@/components/GifLoop.vue'
import PostLink from '@/components/PostLink.vue'
import VideoStill from '@/components/VideoStill.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { DiscoverHideKind, Status } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'
import { isGif, isVideo, needsFrame, postIcon } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    status: Status
    siblings: Status[]
    compact?: boolean
    canHide?: boolean
    dismissed?: DiscoverHideKind | null
  }>(),
  {
    compact: false,
    canHide: true,
    dismissed: null,
  },
)

const emit = defineEmits<{
  hide: [kind: DiscoverHideKind]
  undo: [kind: DiscoverHideKind]
  copy: []
}>()

const LONG_PRESS_MS = 450
const MOVE_SLOP = 10

const menu = ref<InstanceType<typeof DropdownMenu> | null>(null)
const media = computed(() => props.status.media_attachments?.[0])
const src = computed(() => cropSrc(media.value))
const album = computed(() => (props.status.media_attachments?.length ?? 0) > 1)
const gif = computed(() => (isGif(media.value) ? (media.value?.url ?? null) : null))
const video = computed(() => isVideo(media.value) && !gif.value)
const still = computed(() => (needsFrame(media.value) ? (media.value?.url ?? null) : null))
const hovered = ref(false)
const acct = computed(() => props.status.account.acct)
const likes = computed(() => formatCount(props.status.favourites_count ?? 0))
const replies = computed(() => formatCount(props.status.reply_count ?? 0))

let timer: ReturnType<typeof setTimeout> | undefined
let start: { x: number; y: number } | null = null
let pressed = false
let touch = false

function onPointerDown(event: PointerEvent) {
  touch = event.pointerType === 'touch'
  if (!touch) {
    return
  }
  pressed = false
  start = { x: event.clientX, y: event.clientY }
  clearTimeout(timer)
  timer = setTimeout(() => {
    pressed = true
    start = null
    navigator.vibrate?.(10)
    menu.value?.open()
  }, LONG_PRESS_MS)
}

function onPointerMove(event: PointerEvent) {
  if (start && Math.hypot(event.clientX - start.x, event.clientY - start.y) > MOVE_SLOP) {
    cancelPress()
  }
}

function cancelPress() {
  clearTimeout(timer)
  start = null
}

function onLeave() {
  cancelPress()
  hovered.value = false
}

function onClickCapture(event: MouseEvent) {
  if (pressed) {
    event.preventDefault()
    event.stopPropagation()
    pressed = false
  }
}

function onContextMenu(event: MouseEvent) {
  if (touch) {
    event.preventDefault()
  }
}

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div
    class="group relative size-full overflow-hidden bg-tile"
    data-discover-tile
    :data-status-id="status.id"
    @click.capture="onClickCapture"
  >
    <div
      v-if="dismissed"
      class="absolute inset-0 flex flex-col items-center justify-center gap-1.5 px-3 text-center"
      data-discover-dismissed
    >
      <AppIcon name="eye-off-outline" :size="22" class="text-mute" />
      <span class="text-small font-semibold">{{ dismissed === 'author' ? `Hiding ${acct}` : 'Post hidden' }}</span>
      <span class="text-caption text-pretty text-mute">
        {{ dismissed === 'author' ? "You'll see fewer of their posts." : "You'll see fewer like this." }}
      </span>
      <button
        type="button"
        class="min-h-touch px-2 text-small font-semibold text-accent"
        @click="emit('undo', dismissed)"
      >
        Undo
      </button>
    </div>

    <template v-else>
      <PostLink
        :status="status"
        :siblings="siblings"
        :data-hero="`post:${status.id}`"
        class="absolute inset-0 block touch-manipulation select-none [-webkit-touch-callout:none]"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="cancelPress"
        @pointercancel="cancelPress"
        @pointerenter="hovered = $event.pointerType === 'mouse'"
        @pointerleave="onLeave"
        @contextmenu="onContextMenu"
      >
        <VideoStill v-if="still" :src="still" :position="cropStyle(media)?.objectPosition" />
        <img
          v-else-if="src"
          :src="src"
          :alt="media?.description ?? ''"
          loading="lazy"
          draggable="false"
          class="absolute inset-0 size-full object-cover"
          :style="cropStyle(media)"
        />
        <GifLoop v-if="gif" :src="gif" :hovered="hovered" :chip="!album" chip-class="top-2.5 left-2.5" />
        <span v-if="album || video" class="absolute top-2.5 left-2.5 text-white drop-shadow">
          <AppIcon :name="postIcon(status.media_attachments, video)" :size="20" />
        </span>
        <span
          v-if="!compact"
          aria-hidden="true"
          class="pointer-events-none absolute inset-0 hidden items-center justify-center gap-5 bg-black/40 text-[15px] font-bold text-white [text-shadow:0_1px_2px_rgb(0_0_0/0.35)] group-hover:flex"
          data-discover-counts
        >
          <span class="flex items-center gap-1.5">
            <AppIcon name="heart" :size="18" />
            {{ likes }}
          </span>
          <span class="flex items-center gap-1.5">
            <AppIcon name="chatbubble" :size="17" />
            {{ replies }}
          </span>
        </span>
      </PostLink>

      <span class="absolute top-2 right-2" :class="compact ? 'sr-only' : ''">
        <DropdownMenu ref="menu" label="Post options" :title="acct">
          <template #trigger="{ toggle, expanded }">
            <button
              type="button"
              aria-label="Post options"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              class="flex size-9 items-center justify-center rounded-full bg-black/45 text-white opacity-0 group-hover:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
              :class="expanded ? 'opacity-100' : ''"
              data-discover-menu
              @click="toggle"
            >
              <AppIcon name="ellipsis-horizontal" :size="18" />
            </button>
          </template>
          <template v-if="canHide">
            <DropdownItem icon="eye-off-outline" @select="emit('hide', 'post')">Not interested</DropdownItem>
            <DropdownItem icon="person-remove-outline" @select="emit('hide', 'author')">
              Show fewer from {{ acct }}
            </DropdownItem>
          </template>
          <DropdownItem icon="link-outline" @select="emit('copy')">Copy link</DropdownItem>
        </DropdownMenu>
      </span>
    </template>
  </div>
</template>
