<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GifPlayer from '@/components/GifPlayer.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import LinkCard from '@/components/linkcards/LinkCard.vue'
import LinkCardRow from '@/components/linkcards/LinkCardRow.vue'
import MessageMenu from '@/components/MessageMenu.vue'
import MessageText from '@/components/MessageText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import { useLikeMessage } from '@/composables/useDirect'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useSession } from '@/composables/useSession'
import { useTranslatable } from '@/composables/useTranslation'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { DirectMessage } from '@/types/direct'
import type { Account } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { likedByLabel, messageText, storyContext } from '@/utils/direct'
import { fallBack, isKlipy, klipyFallback } from '@/utils/klipy'
import { withoutUrls } from '@/utils/linkCards'
import { feedAspect, isGif, isVideo, posterUrl, videoSrc } from '@/utils/media'

const PRESS_MS = 450
const PRESS_SLOP = 10
const RELEASE_MS = 400
const DOUBLE_TAP_MS = 320
const POP_MS = 650

const props = withDefaults(
  defineProps<{
    message: DirectMessage
    surface?: 'tile' | 'bg'
    participants?: Account[]
  }>(),
  {
    surface: 'tile',
    participants: () => [],
  },
)

const story = computed(() => storyContext(props.message))
const storyGone = ref(false)
const storyLive = computed(() => !!story.value && !story.value.expired && !storyGone.value)
const text = computed(() => messageText(props.message))
const tr = useTranslatable(() => ({
  kind: 'message',
  id: props.message.id,
  text: text.value,
  language: props.message.language,
  mine: props.message.is_author,
}))
const cards = computed(() => (story.value ? [] : (props.message.cards ?? [])))
const alone = computed(
  () =>
    cards.value.length === 1 &&
    !!cards.value[0]?.data &&
    props.message.media.length === 0 &&
    withoutUrls(text.value) === '',
)

const { settings } = useFeedSettings()
const revealed = ref(false)
const covered = computed(
  () =>
    props.message.sensitive &&
    !props.message.is_author &&
    props.message.media.length > 0 &&
    settings.value.blurSensitive &&
    !revealed.value,
)
const cover = computed(() => {
  const first = props.message.media[0]
  return first ? blurhashUrl(first.blurhash, feedAspect(first)) : null
})

const menu = ref<InstanceType<typeof MessageMenu> | null>(null)
const like = useLikeMessage()
const { user } = useSession()
const likes = computed(() => props.message.likes_count ?? 0)
const likedLabel = computed(() => likedByLabel(props.message, props.participants, user.value?.id))
const popping = ref(false)

let pressTimer: ReturnType<typeof setTimeout> | null = null
let releaseTimer: ReturnType<typeof setTimeout> | null = null
let popTimer: ReturnType<typeof setTimeout> | null = null
let pressStart: { x: number; y: number } | null = null
let pressed = false
let moved = false
let lastTap: { at: number; x: number; y: number } | null = null
let lastTouch = -Infinity

function toggleLike() {
  const next = !props.message.liked
  like.mutate({ message: props.message, like: next })
  if (next) {
    pop()
  }
}

function pop() {
  popping.value = true
  if (popTimer) {
    clearTimeout(popTimer)
  }
  popTimer = setTimeout(() => {
    popping.value = false
    popTimer = null
  }, POP_MS)
}

function interactive(target: EventTarget | null): boolean {
  return target instanceof Element && !!target.closest('a, button, video, input, textarea, [role="button"]')
}

function onDoubleClick(event: MouseEvent) {
  if (interactive(event.target) || event.timeStamp - lastTouch < 1000) {
    return
  }
  window.getSelection()?.removeAllRanges()
  toggleLike()
}

function onMouseDown(event: MouseEvent) {
  if (event.detail > 1 && !interactive(event.target)) {
    event.preventDefault()
  }
}

function onTap(event: PointerEvent) {
  if (event.type !== 'pointerup' || event.pointerType !== 'touch' || moved || interactive(event.target)) {
    lastTap = null
    return
  }
  const tap = { at: event.timeStamp, x: event.clientX, y: event.clientY }
  if (
    lastTap &&
    tap.at - lastTap.at < DOUBLE_TAP_MS &&
    Math.hypot(tap.x - lastTap.x, tap.y - lastTap.y) < PRESS_SLOP * 3
  ) {
    lastTap = null
    toggleLike()
    return
  }
  lastTap = tap
}

function blockClick(event: Event) {
  event.preventDefault()
  event.stopPropagation()
  unblock()
}

function unblock() {
  window.removeEventListener('click', blockClick, true)
  if (releaseTimer) {
    clearTimeout(releaseTimer)
    releaseTimer = null
  }
}

function pressDown(event: PointerEvent) {
  pressed = false
  moved = false
  if (event.pointerType !== 'touch') {
    return
  }
  lastTouch = event.timeStamp
  pressStart = { x: event.clientX, y: event.clientY }
  pressTimer = setTimeout(() => {
    pressTimer = null
    pressed = true
    window.addEventListener('click', blockClick, true)
    menu.value?.open()
  }, PRESS_MS)
}

function pressCancel() {
  if (pressTimer) {
    clearTimeout(pressTimer)
    pressTimer = null
  }
}

function pressUp(event: PointerEvent) {
  const longPress = pressed
  pressCancel()
  if (pressed) {
    pressed = false
    releaseTimer = setTimeout(unblock, RELEASE_MS)
  }
  if (longPress) {
    lastTap = null
    return
  }
  onTap(event)
}

function pressMove(event: PointerEvent) {
  if (pressStart && Math.hypot(event.clientX - pressStart.x, event.clientY - pressStart.y) > PRESS_SLOP) {
    moved = true
    pressCancel()
  }
}

function onContextMenu(event: Event) {
  if (pressTimer || pressed) {
    event.preventDefault()
  }
}

onBeforeUnmount(() => {
  pressCancel()
  unblock()
  if (popTimer) {
    clearTimeout(popTimer)
  }
})
</script>

<template>
  <div
    class="group/message flex w-full items-center gap-1.5"
    :class="message.is_author ? 'flex-row-reverse' : ''"
    :data-message="message.id"
  >
    <div
      class="relative flex max-w-[min(440px,78%)] min-w-0 touch-manipulation flex-col gap-1 [-webkit-touch-callout:none] [@media(hover:none)]:select-none"
      :class="message.is_author ? 'items-end' : 'items-start'"
      @pointerdown="pressDown"
      @pointermove="pressMove"
      @pointerup="pressUp"
      @pointercancel="pressUp"
      @contextmenu="onContextMenu"
      @mousedown="onMouseDown"
      @dblclick="onDoubleClick"
    >
      <template v-if="story">
        <span class="mt-1.5 text-caption text-mute" data-story-label>{{ story.label }}</span>
        <span class="relative" :class="story.reaction ? 'mb-2' : ''">
          <RouterLink
            v-if="storyLive && story.profileId"
            :to="{ name: 'remoteStories', params: { id: story.profileId } }"
            :aria-label="message.is_author ? 'Open their story' : 'Open your story'"
            class="block"
          >
            <video
              v-if="story.video"
              :src="`${story.mediaUrl}#t=0.1`"
              muted
              playsinline
              preload="metadata"
              class="block h-[185px] w-[104px] rounded-[14px] bg-tile object-cover"
              @error="storyGone = true"
            />
            <img
              v-else
              :src="story.mediaUrl ?? ''"
              alt=""
              class="block h-[185px] w-[104px] rounded-[14px] bg-tile object-cover"
              @error="storyGone = true"
            />
          </RouterLink>
          <span
            v-else-if="storyLive"
            class="block h-[185px] w-[104px] overflow-hidden rounded-[14px] bg-tile"
            aria-hidden="true"
          >
            <video
              v-if="story.video"
              :src="`${story.mediaUrl}#t=0.1`"
              muted
              playsinline
              preload="metadata"
              class="size-full object-cover"
              @error="storyGone = true"
            />
            <img v-else :src="story.mediaUrl ?? ''" alt="" class="size-full object-cover" @error="storyGone = true" />
          </span>
          <span
            v-else
            class="flex h-[185px] w-[104px] flex-col items-center justify-center gap-1.5 rounded-[14px] bg-tile p-2.5 text-center text-mute"
            data-story-gone
          >
            <AppIcon name="eye-off-outline" :size="20" />
            <span class="text-caption leading-tight">Story no longer available</span>
          </span>
          <span
            v-if="story.reaction"
            class="absolute -bottom-2.5 text-[30px] leading-none"
            :class="message.is_author ? '-right-2' : '-left-2'"
            :aria-label="`Reacted ${story.reaction}`"
            role="img"
          >
            {{ story.reaction }}
          </span>
        </span>
      </template>
      <button
        v-if="covered && message.media[0]"
        type="button"
        class="relative flex w-60 max-w-full flex-col items-center justify-center gap-1.5 overflow-hidden rounded-[20px] bg-tile p-4 text-center"
        :class="cover ? 'text-white/85' : 'text-mute'"
        :style="{ aspectRatio: String(feedAspect(message.media[0])) }"
        data-message-sensitive
        @click="revealed = true"
      >
        <img v-if="cover" :src="cover" alt="" aria-hidden="true" class="absolute inset-0 size-full object-cover" />
        <span v-if="cover" aria-hidden="true" class="absolute inset-0 bg-black/35" />
        <AppIcon name="eye-off-outline" :size="24" class="relative" />
        <span class="relative text-label" :class="cover ? 'text-white' : 'text-ink'">Sensitive content</span>
        <span class="relative text-caption">Select to show</span>
      </button>
      <template v-for="item in covered ? [] : message.media" :key="item.id">
        <div
          v-if="isGif(item)"
          class="relative w-60 max-w-full overflow-hidden rounded-[20px] bg-tile"
          :style="{ aspectRatio: String(feedAspect(item)) }"
        >
          <GifPlayer :media="item" fit="cover" />
        </div>
        <div
          v-else-if="isKlipy(item)"
          class="relative w-60 max-w-full overflow-hidden rounded-[20px]"
          :class="isVideo(item) ? 'bg-black' : 'bg-tile'"
          :style="{ aspectRatio: String(feedAspect(item)) }"
          data-message-klipy
        >
          <video
            v-if="isVideo(item)"
            :src="item.url"
            :poster="item.preview_url"
            controls
            playsinline
            class="block size-full"
          />
          <img
            v-else
            :src="item.url"
            :alt="item.description ?? ''"
            referrerpolicy="no-referrer"
            class="block size-full object-cover"
            @error="fallBack($event, klipyFallback(item))"
          />
          <span
            class="pointer-events-none absolute flex"
            :class="isVideo(item) ? 'top-2.5 left-2.5' : 'bottom-2 left-2.5'"
          >
            <KlipyMark :placed="false" />
          </span>
        </div>
        <video
          v-else-if="isVideo(item)"
          :src="videoSrc(item)"
          :poster="posterUrl(item)"
          controls
          playsinline
          class="block w-60 max-w-full rounded-[20px] bg-black"
          :style="{ aspectRatio: String(feedAspect(item)) }"
        />
        <a v-else :href="item.url" target="_blank" rel="noopener" aria-label="Open photo">
          <img
            :src="cropSrc(item)"
            :alt="item.description ?? ''"
            class="block w-60 max-w-full rounded-[20px] bg-tile object-cover"
            :style="{ aspectRatio: String(feedAspect(item)), ...cropStyle(item) }"
          />
        </a>
      </template>

      <LinkCard v-if="alone && cards[0]" :card="cards[0]" />
      <template v-else>
        <p
          v-if="text"
          class="rounded-[20px] px-3.5 py-2.5 text-[15px] leading-[1.4] text-pretty wrap-anywhere whitespace-pre-line"
          :class="message.is_author ? 'bg-primary text-on-primary' : surface === 'bg' ? 'bg-bg' : 'bg-tile'"
        >
          <MessageText :text="tr.text.value ?? text" :emojis="message.emojis" :groups="message.groups" />
        </p>
        <TranslateLine v-if="text && !message.is_author" :t="tr" size="sm" class="px-1.5" />
        <LinkCardRow v-for="card in cards" :key="card.url" :card="card" :surface="surface" />
      </template>

      <span
        v-if="likes > 0"
        role="img"
        :aria-label="likedLabel"
        :title="likedLabel"
        class="z-[1] -mt-2.5 flex h-[22px] items-center gap-0.5 rounded-full bg-bg px-1.5 text-caption font-semibold shadow-[0_1px_4px_rgba(0,0,0,0.16)] ring-2"
        :class="[message.is_author ? 'mr-2.5' : 'ml-2.5', surface === 'bg' ? 'ring-tile' : 'ring-bg']"
        data-message-likes
      >
        <AppIcon name="heart" :size="13" class="text-like" />
        <span v-if="likes > 1">{{ likes }}</span>
      </span>

      <Transition
        enter-from-class="scale-50 opacity-0"
        enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
        leave-active-class="transition duration-300 ease-in motion-reduce:transition-none"
        leave-to-class="scale-125 opacity-0"
      >
        <span
          v-if="popping"
          class="pointer-events-none absolute inset-0 z-[2] flex items-center justify-center"
          aria-hidden="true"
          data-message-like-pop
        >
          <AppIcon name="heart" :size="44" class="text-like drop-shadow-[0_2px_6px_rgba(0,0,0,0.25)]" />
        </span>
      </Transition>
    </div>
    <button
      type="button"
      :aria-label="message.liked ? 'Unlike' : 'Like'"
      :aria-pressed="!!message.liked"
      class="relative flex size-7 shrink-0 items-center justify-center rounded-full opacity-0 transition-opacity group-hover/message:opacity-100 before:absolute before:-inset-1.5 before:content-[''] hover:bg-hover focus-visible:opacity-100 [@media(hover:none)]:hidden"
      :class="message.liked ? 'text-like' : 'text-mute hover:text-ink'"
      data-message-like
      @click="toggleLike"
    >
      <AppIcon :name="message.liked ? 'heart' : 'heart-outline'" :size="16" />
    </button>
    <MessageMenu ref="menu" :message="message" :participants="participants" @like="toggleLike" />
  </div>
</template>
