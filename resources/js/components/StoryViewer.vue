<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import { attachKlipy, type KlipyItem } from '@/api/klipy'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import EmojiText from '@/components/EmojiText.vue'
import KlipyPicker from '@/components/KlipyPicker.vue'
import ReportModal from '@/components/ReportModal.vue'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useStoryPollVoters, useStoryViewer, useStoryViewers } from '@/composables/useStoryViewer'
import { getErrorMessage } from '@/lib/http'
import type { StoryItem, StoryNode } from '@/types/stories'
import { formatCount, timeAgo } from '@/utils/format'
import { groupPostRoute } from '@/utils/groups'
import { isTyping } from '@/utils/keyboard'
import { linkLabel, overlayBox, STORY_HEIGHT, STORY_WIDTH } from '@/utils/storyCanvas'

const DEFAULT_DURATION_MS = 5000
const SLOW_MS = 250
const PRELOAD_LIMIT = 4

const STICKER_SLOP = 20
const TIP_ROOM = 260

interface StoryHotspot {
  key: string
  name: string
  tip: string
  sub: string | null
  to: RouteLocationRaw | null
  href: string | null
  box: Record<string, string>
  tipAt: Record<string, string>
  below: boolean
}

const {
  node,
  item,
  itemIndex,
  previousNode,
  nextNode,
  close,
  dismiss,
  next,
  previous,
  jump,
  markSeen,
  reply,
  remove,
  vote,
} = useStoryViewer()
const composer = useStoryComposerState()
const { config } = useSiteConfig()

const root = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const image = ref<HTMLImageElement | null>(null)
const readyFor = ref<string | null>(null)
const failedFor = ref<string | null>(null)
const buffering = ref(false)
const slow = ref(false)
const attempt = ref(0)
const progress = ref(0)
const paused = ref(false)
const typing = ref(false)
const emojiOpen = ref(false)
const gifOpen = ref(false)
const gifSending = ref(false)
const failedGif = ref<KlipyItem | null>(null)
const replyInput = ref<HTMLInputElement | null>(null)
const text = ref('')
const sent = ref<string | null>(null)
const replyError = ref('')
const postTip = ref(false)
const reporting = ref(false)
const activeSticker = ref<string | null>(null)
const sheet = ref<'viewers' | 'delete' | null>(null)
const sheetTab = ref<'viewers' | 'poll'>('viewers')
const voteError = ref('')
const sheetRoot = ref<HTMLElement | null>(null)
const ownBar = ref<HTMLElement | null>(null)

let frame = 0
let last = 0
let restore: HTMLElement | null = null
let slowTimer = 0
const preloaded = new Map<string, HTMLImageElement | HTMLVideoElement>()

const ready = computed(() => !!item.value && readyFor.value === item.value.id)
const failed = computed(() => !!item.value && failedFor.value === item.value.id)
const loading = computed(() => !failed.value && (!ready.value || buffering.value))
const halted = computed(
  () =>
    paused.value ||
    typing.value ||
    emojiOpen.value ||
    gifOpen.value ||
    gifSending.value ||
    reply.isPending.value ||
    vote.isPending.value ||
    sheet.value !== null ||
    postTip.value ||
    reporting.value ||
    activeSticker.value !== null,
)
const post = computed(() => item.value?.post ?? null)
const postRoute = computed<RouteLocationRaw | null>(() => {
  if (!post.value?.id) {
    return null
  }
  if (post.value.group_id) {
    return groupPostRoute(post.value.group_id, post.value.id)
  }
  return post.value.username ? { name: 'post', params: { username: post.value.username, id: post.value.id } } : null
})

function percent(value: number): string {
  return `${Math.round(value * 10000) / 100}%`
}
const upcoming = computed<StoryItem | null>(() => {
  const current = node.value
  if (!current) {
    return null
  }
  const following = current.stories[itemIndex.value + 1]
  if (following) {
    return following
  }
  const after = nextNode.value
  return after ? (after.stories.find((story) => !story.viewed) ?? after.stories[0] ?? null) : null
})
const duration = computed(() => {
  const value = item.value?.duration ?? 0
  if (value <= 0) {
    return DEFAULT_DURATION_MS
  }
  return value < 1000 ? value * 1000 : value
})
const viewers = useStoryViewers(
  () => item.value?.id ?? null,
  () => sheet.value === 'viewers',
)
const viewerList = computed(() => viewers.data.value?.pages.flatMap((page) => page.data) ?? [])
const poll = computed(() => item.value?.poll ?? null)
const pollResults = computed(() => !!poll.value && (!!node.value?.is_author || poll.value.voted !== null))
const pollVoters = useStoryPollVoters(
  () => (poll.value ? (item.value?.id ?? null) : null),
  () => sheet.value === 'viewers' && sheetTab.value === 'poll',
)
const pollVoterList = computed(() => pollVoters.data.value?.pages.flatMap((page) => page.data) ?? [])
const pollStyle = computed(() => {
  const box = poll.value?.box
  return box
    ? {
        left: percent(box.x),
        top: percent(box.y),
        width: percent(box.w),
        height: percent(box.h),
        transform: `translate(-50%, -50%) rotate(${box.rotation ?? 0}deg)`,
      }
    : null
})
const pollHintStyle = computed(() => {
  const box = poll.value?.box
  if (!box) {
    return null
  }
  const bottom = box.y + box.h / 2
  return bottom > 0.9
    ? { left: percent(box.x), top: `calc(${percent(box.y - box.h / 2)} - 30px)` }
    : { left: percent(box.x), top: `calc(${percent(bottom)} + 10px)` }
})

function pollShare(index: number): number {
  const total = poll.value?.votes_count ?? 0
  const count = poll.value?.options[index]?.votes_count ?? 0
  return total > 0 ? Math.round((count * 100) / total) : 0
}

function votesLabel(count: number): string {
  return count === 1 ? '1 vote' : `${formatCount(count)} votes`
}

function castVote(choice: number) {
  const story = item.value
  if (!story || vote.isPending.value) {
    return
  }
  voteError.value = ''
  vote.mutate(
    { id: story.id, choice },
    {
      onError: (error) => {
        voteError.value = getErrorMessage(error, 'Your vote was not counted. Try again.')
      },
    },
  )
}

function openPollResults() {
  sheetTab.value = 'poll'
  void openSheet('viewers', false)
}
const viewsLabel = computed(() => {
  const count = item.value?.view_count
  if (count === undefined) {
    return 'Viewers'
  }
  return count === 1 ? 'Seen by 1' : `Seen by ${formatCount(count)}`
})
const altText = computed(() =>
  (item.value?.overlays ?? [])
    .filter((overlay) => overlay.type === 'text' && overlay.content)
    .map((overlay) => overlay.content.replace(/\s+/g, ' ').trim())
    .join('. '),
)
const hotspots = computed<StoryHotspot[]>(() =>
  (item.value?.overlays ?? []).flatMap((overlay, index): StoryHotspot[] => {
    const content = overlay.content?.trim() ?? ''
    if (!content || overlay.type === 'text') {
      return []
    }
    let hotspot: Pick<StoryHotspot, 'name' | 'tip' | 'sub' | 'to' | 'href'>
    if (overlay.type === 'mention') {
      const username = content.replace(/^@+/, '')
      hotspot = {
        name: `@${username}`,
        tip: 'View profile',
        sub: null,
        to: { name: 'profile', params: { username } },
        href: null,
      }
    } else if (overlay.type === 'hashtag') {
      const name = content.replace(/^#+/, '')
      hotspot = { name: `#${name}`, tip: `View #${name}`, sub: null, to: { name: 'tag', params: { name } }, href: null }
    } else if (overlay.type === 'url' && /^https:\/\//i.test(content)) {
      const label = linkLabel(content)
      hotspot = { name: `Link to ${label}`, tip: `Open ${label}`, sub: 'Opens in a new tab', to: null, href: content }
    } else {
      return []
    }
    const box = overlayBox(overlay)
    const angle = (box.rotation * Math.PI) / 180
    const reach = (box.width * Math.abs(Math.sin(angle)) + box.height * Math.abs(Math.cos(angle))) / 2
    const below = box.y - reach < TIP_ROOM
    return [
      {
        key: `${index}:${overlay.type}`,
        ...hotspot,
        box: {
          left: percent(box.x / STORY_WIDTH),
          top: percent(box.y / STORY_HEIGHT),
          width: percent((box.width + STICKER_SLOP * 2) / STORY_WIDTH),
          height: percent((box.height + STICKER_SLOP * 2) / STORY_HEIGHT),
          transform: `translate(-50%, -50%) rotate(${box.rotation}deg)`,
        },
        tipAt: {
          left: percent(Math.min(Math.max(box.x / STORY_WIDTH, 0.2), 0.8)),
          top: percent((below ? box.y + reach : box.y - reach) / STORY_HEIGHT),
        },
        below,
      },
    ]
  }),
)
const activeHotspot = computed(() => hotspots.value.find((spot) => spot.key === activeSticker.value) ?? null)

function toggleSticker(key: string) {
  postTip.value = false
  activeSticker.value = activeSticker.value === key ? null : key
}

function onZone(direction: 'previous' | 'next') {
  if (activeSticker.value !== null) {
    activeSticker.value = null
    return
  }
  if (direction === 'next') {
    next()
  } else {
    previous()
  }
}
const deleteError = computed(() => (remove.isError.value ? 'This story was not deleted. Try again.' : ''))
const profile = computed(() =>
  node.value ? { name: 'profile', params: { username: node.value.username_acct } } : null,
)

function cover(target: StoryNode): string | null {
  return target.stories.find((story) => story.type === 'photo')?.url ?? null
}

function tick(now: number) {
  const delta = last ? now - last : 0
  last = now

  if (item.value?.type === 'photo' && ready.value && !halted.value) {
    progress.value = Math.min(1, progress.value + delta / duration.value)
    if (progress.value >= 1) {
      next()
    }
  }

  frame = requestAnimationFrame(tick)
}

function markReady(id: string) {
  if (item.value?.id !== id || readyFor.value === id) {
    return
  }
  readyFor.value = id
  failedFor.value = null
}

async function onImageLoad(id: string, event: Event) {
  const el = event.target
  if (el instanceof HTMLImageElement) {
    await el.decode().catch(() => undefined)
  }
  markReady(id)
}

function onMediaError(id: string) {
  if (item.value?.id === id && readyFor.value !== id) {
    failedFor.value = id
  }
}

function retry() {
  failedFor.value = null
  attempt.value += 1
}

function preload(story: StoryItem) {
  if (preloaded.has(story.url)) {
    return
  }
  if (story.type === 'photo') {
    const img = new Image()
    img.decoding = 'async'
    img.src = story.url
    preloaded.set(story.url, img)
  } else {
    const clip = document.createElement('video')
    clip.preload = 'auto'
    clip.muted = true
    clip.src = story.url
    preloaded.set(story.url, clip)
  }
  for (const [url, el] of preloaded) {
    if (preloaded.size <= PRELOAD_LIMIT) {
      break
    }
    release(el)
    preloaded.delete(url)
  }
}

function release(el: HTMLImageElement | HTMLVideoElement) {
  if (el instanceof HTMLVideoElement) {
    el.removeAttribute('src')
    el.load()
  }
}

function play() {
  video.value?.play().catch(() => {})
}

function onVideoTime() {
  const el = video.value
  if (el && el.duration > 0) {
    progress.value = Math.min(1, el.currentTime / el.duration)
  }
}

function barWidth(index: number): string {
  if (index < itemIndex.value) {
    return '100%'
  }
  return index === itemIndex.value ? `${Math.round(progress.value * 1000) / 10}%` : '0%'
}

const canReply = computed(() => !!node.value && !node.value.is_author && item.value?.can_reply !== false)
const gifs = computed(() => !!config.value?.features?.gifs)
const replyBusy = computed(() => reply.isPending.value || gifSending.value)

async function sendGif(gif: KlipyItem) {
  gifOpen.value = false
  const story = item.value
  if (!story || replyBusy.value) {
    return
  }
  replyError.value = ''
  failedGif.value = null
  gifSending.value = true
  try {
    const media = await attachKlipy(gif)
    const result = await reply.mutateAsync({ id: story.id, text: text.value.trim(), mediaId: media.id })
    text.value = ''
    sent.value = result.conversation_id
  } catch (error) {
    failedGif.value = gif
    replyError.value = getErrorMessage(error, 'Your GIF could not be sent.')
  } finally {
    gifSending.value = false
  }
}

function retryReply() {
  if (failedGif.value) {
    void sendGif(failedGif.value)
  } else {
    submit()
  }
}

function submit() {
  const body = text.value.trim()
  if (!body || !item.value || replyBusy.value) {
    return
  }
  replyError.value = ''
  failedGif.value = null
  reply.mutate(
    { id: item.value.id, text: body },
    {
      onSuccess: (result) => {
        text.value = ''
        sent.value = result.conversation_id
      },
      onError: (error) => {
        replyError.value = getErrorMessage(error, 'Your reply could not be sent.')
      },
    },
  )
}

async function openSheet(name: 'viewers' | 'delete', resetTab = true) {
  remove.reset()
  if (resetTab) {
    sheetTab.value = 'viewers'
  }
  sheet.value = name
  await nextTick()
  sheetRoot.value?.querySelector<HTMLElement>('[data-autofocus]')?.focus()
}

function closeSheet() {
  sheet.value = null
  nextTick(() => ownBar.value?.querySelector<HTMLElement>('button')?.focus())
}

function addMore() {
  dismiss()
  composer.open()
}

function confirmDelete() {
  if (!item.value || remove.isPending.value) {
    return
  }
  remove.mutate(item.value.id, {
    onSuccess: () => {
      sheet.value = null
    },
  })
}

function onKeydown(event: KeyboardEvent) {
  if (gifOpen.value || reporting.value) {
    return
  }
  if (event.key === 'Escape') {
    if (sheet.value) {
      closeSheet()
    } else if (activeSticker.value !== null) {
      activeSticker.value = null
    } else {
      close()
    }
    return
  }
  if (sheet.value) {
    return
  }
  if (isTyping(event.target)) {
    return
  }
  if (event.key === 'ArrowRight') {
    next()
  } else if (event.key === 'ArrowLeft') {
    previous()
  } else if (event.key === ' ') {
    event.preventDefault()
    paused.value = !paused.value
  }
}

watch(
  () => item.value?.id,
  async (id) => {
    progress.value = 0
    sent.value = null
    replyError.value = ''
    failedGif.value = null
    postTip.value = false
    activeSticker.value = null
    sheet.value = null
    voteError.value = ''
    buffering.value = false
    slow.value = false
    reply.reset()
    window.clearTimeout(slowTimer)
    slowTimer = window.setTimeout(() => {
      slow.value = true
    }, SLOW_MS)
    await nextTick()
    const el = image.value
    if (id && el?.complete && el.naturalWidth > 0) {
      await el.decode().catch(() => undefined)
      markReady(id)
    }
  },
  { immediate: true },
)

watch(ready, (value) => {
  const current = item.value
  if (!value || !current) {
    return
  }
  if (!current.viewed) {
    markSeen(current.id)
  }
  if (current.type === 'video' && !halted.value) {
    play()
  }
})

watch([ready, upcoming], ([value, story]) => {
  if (value && story) {
    preload(story)
  }
})

watch(halted, (value) => {
  const el = video.value
  if (!el) {
    return
  }
  if (value) {
    el.pause()
  } else if (ready.value) {
    play()
  }
})

onMounted(() => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  document.documentElement.style.overflow = 'hidden'
  window.addEventListener('keydown', onKeydown)
  root.value?.focus()
  frame = requestAnimationFrame(tick)
})

onBeforeUnmount(() => {
  cancelAnimationFrame(frame)
  window.clearTimeout(slowTimer)
  preloaded.forEach(release)
  preloaded.clear()
  window.removeEventListener('keydown', onKeydown)
  document.documentElement.style.overflow = ''
  restore?.focus()
})

const control = 'flex size-touch shrink-0 items-center justify-center rounded-full text-white hover:bg-white/15'
const side =
  'relative hidden h-[44dvh] aspect-[9/16] shrink-0 flex-col items-center justify-center gap-2 overflow-hidden rounded-xl bg-[#1c1c1e] text-white lg:flex'
const arrow =
  'hidden size-touch shrink-0 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25 disabled:invisible sm:flex'
</script>

<template>
  <Teleport to="body">
    <div
      v-if="node && item"
      ref="root"
      role="dialog"
      aria-modal="true"
      :aria-label="`Story by ${node.username}`"
      tabindex="-1"
      data-vt-overlay
      class="fixed inset-0 z-50 flex items-center justify-center gap-6 bg-[#0b0b0c] text-white outline-none sm:p-6"
    >
      <span class="absolute top-3.5 left-[22px] hidden size-nav-item items-center justify-center sm:flex">
        <img :src="markUrl" alt="" class="size-8 invert" />
      </span>
      <button
        type="button"
        aria-label="Close stories"
        class="absolute top-[18px] right-[22px] hidden sm:flex"
        :class="control"
        @click="close"
      >
        <AppIcon name="close" :size="30" />
      </button>

      <button
        v-if="previousNode"
        type="button"
        :aria-label="`Stories from ${previousNode.username}`"
        :data-hero="`story:${previousNode.id}`"
        :class="side"
        @click="jump(previousNode)"
      >
        <img
          v-if="cover(previousNode)"
          :src="cover(previousNode) ?? ''"
          alt=""
          class="absolute inset-0 size-full object-cover opacity-40"
        />
        <span class="relative flex rounded-full border-2 border-white/60 p-[3px]">
          <Avatar :src="previousNode.avatar" :name="previousNode.username" :size="56" />
        </span>
        <span class="relative max-w-[90%] truncate text-[15px] font-semibold">{{ previousNode.username }}</span>
      </button>
      <span v-else aria-hidden="true" :class="[side, 'invisible']" />

      <button
        type="button"
        aria-label="Previous"
        :class="arrow"
        :disabled="!previousNode && itemIndex === 0"
        @click="previous"
      >
        <AppIcon name="chevron-back" :size="22" />
      </button>

      <div class="flex max-w-full shrink-0 flex-col items-center" data-story-column>
        <article
          data-hero-detail
          :data-hero="`story:${node.id}`"
          class="relative aspect-[9/16] w-[min(100vw,calc((100dvh-72px)*9/16))] max-w-full shrink-0 overflow-hidden bg-[#1c1c1e] sm:w-[calc((100dvh-120px)*9/16)] sm:rounded-xl"
          data-story-frame
        >
          <video
            v-if="item.type === 'video'"
            :key="`video-${item.id}-${attempt}`"
            ref="video"
            :src="item.url"
            preload="auto"
            playsinline
            class="absolute inset-0 size-full object-cover"
            :class="ready ? '' : 'invisible'"
            @canplay="markReady(item.id)"
            @waiting="buffering = true"
            @playing="buffering = false"
            @error="onMediaError(item.id)"
            @timeupdate="onVideoTime"
            @ended="next"
          />
          <img
            v-else
            :key="`photo-${item.id}-${attempt}`"
            ref="image"
            :src="item.url"
            :alt="altText"
            class="absolute inset-0 size-full object-cover"
            :class="ready ? '' : 'invisible'"
            @load="onImageLoad(item.id, $event)"
            @error="onMediaError(item.id)"
          />

          <div aria-hidden="true" class="absolute inset-0 bg-[linear-gradient(rgb(0_0_0/0.5),transparent_22%)]" />

          <span
            v-if="loading && slow"
            role="status"
            aria-label="Loading story"
            class="pointer-events-none absolute inset-0 flex items-center justify-center"
          >
            <span class="size-10 rounded-full border-[3px] border-white/25 border-t-white motion-safe:animate-spin" />
          </span>

          <button
            type="button"
            aria-label="Previous story"
            class="absolute inset-y-0 left-0 w-1/3"
            @click="onZone('previous')"
          />
          <button
            type="button"
            aria-label="Next story"
            class="absolute inset-y-0 right-0 w-1/3"
            @click="onZone('next')"
          />

          <button
            v-for="spot in hotspots"
            :key="spot.key"
            type="button"
            :aria-label="spot.name"
            :aria-expanded="activeSticker === spot.key"
            class="absolute rounded-[14px] focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-white"
            :style="spot.box"
            data-story-sticker
            @click="toggleSticker(spot.key)"
          />
          <div v-if="poll && pollStyle" class="@container absolute z-[4]" :style="pollStyle" data-story-poll>
            <component
              :is="node.is_author ? 'button' : 'div'"
              :type="node.is_author ? 'button' : undefined"
              :aria-label="node.is_author ? 'See who voted' : undefined"
              class="flex size-full flex-col rounded-[6.3cqw] bg-white p-[5.3cqw] text-left text-black shadow-[0_10px_30px_rgb(0_0_0/0.25)]"
              @click="node.is_author ? openPollResults() : undefined"
            >
              <p class="text-center text-[6.8cqw] leading-[1.2] font-extrabold tracking-[-0.02em]">
                {{ poll.question }}
              </p>
              <div class="mt-[3.2cqw] flex min-h-0 flex-1 flex-col gap-[2.6cqw]">
                <template v-for="(option, index) in poll.options" :key="index">
                  <div
                    v-if="pollResults"
                    class="relative flex min-h-0 flex-1 items-center overflow-hidden rounded-[3.4cqw] bg-[#F2F2F7] px-[3.4cqw] text-[5.5cqw]"
                    data-poll-result
                  >
                    <span
                      class="absolute inset-y-0 left-0"
                      :class="poll.voted === index ? 'bg-[#0A84FF]/22' : 'bg-[#D1D1D6]/70'"
                      :style="{ width: `${pollShare(index)}%` }"
                    />
                    <span
                      class="relative flex min-w-0 flex-1 items-center gap-[1.4cqw] truncate"
                      :class="poll.voted === index ? 'font-bold' : 'font-semibold'"
                    >
                      <span class="truncate">{{ option.title }}</span>
                      <AppIcon
                        v-if="poll.voted === index"
                        name="checkmark-circle"
                        class="size-[5cqw] shrink-0 text-[#0A84FF]"
                      />
                      <span v-if="poll.voted === index" class="sr-only">Your vote</span>
                    </span>
                    <span class="relative shrink-0 font-bold">{{ pollShare(index) }}%</span>
                  </div>
                  <button
                    v-else
                    type="button"
                    class="flex min-h-0 flex-1 items-center justify-center rounded-[3.4cqw] bg-[#F2F2F7] px-[3cqw] text-[5.5cqw] font-bold hover:bg-[#E5E5EA] disabled:opacity-60"
                    :disabled="vote.isPending.value"
                    data-poll-option
                    @click="castVote(index)"
                  >
                    <span class="truncate">{{ option.title }}</span>
                  </button>
                </template>
              </div>
              <p
                v-if="pollResults"
                class="mt-[2.2cqw] text-center text-[3.8cqw] font-semibold text-[#6E6E73]"
                data-poll-total
              >
                {{ votesLabel(poll.votes_count ?? 0) }}
              </p>
            </component>
          </div>
          <p
            v-if="poll && pollHintStyle && (!pollResults || voteError)"
            class="absolute z-[4] w-max max-w-[90%] -translate-x-1/2 text-center text-[12.5px] [text-shadow:0_1px_6px_rgb(0_0_0/0.5)]"
            :class="voteError ? 'font-semibold text-[#ffb3b3]' : 'text-white/90'"
            :style="pollHintStyle"
            :role="voteError ? 'alert' : undefined"
          >
            {{ voteError || `Tap to vote. Only ${node.username} sees who voted.` }}
          </p>
          <div
            v-if="activeHotspot"
            class="absolute z-[5] flex -translate-x-1/2 flex-col items-center"
            :class="activeHotspot.below ? 'mt-2' : '-translate-y-full pb-2'"
            :style="activeHotspot.tipAt"
            data-story-sticker-tip
          >
            <RouterLink
              v-if="activeHotspot.to"
              :to="activeHotspot.to"
              class="inline-flex h-9 items-center gap-1 rounded-full bg-white px-4 text-[14px] font-semibold whitespace-nowrap text-black shadow-[0_8px_24px_rgb(0_0_0/0.3)]"
              @click="close"
            >
              {{ activeHotspot.tip }}
              <AppIcon name="chevron-forward" :size="15" />
            </RouterLink>
            <a
              v-else-if="activeHotspot.href"
              :href="activeHotspot.href"
              target="_blank"
              rel="noopener noreferrer nofollow ugc"
              class="inline-flex min-h-10 items-center gap-2 rounded-full bg-white py-1.5 pr-4 pl-5 whitespace-nowrap text-black shadow-[0_8px_24px_rgb(0_0_0/0.3)]"
              @click="activeSticker = null"
            >
              <span class="flex flex-col leading-tight">
                <span class="text-[14px] font-semibold">{{ activeHotspot.tip }}</span>
                <span class="text-[11.5px] text-[#555]">{{ activeHotspot.sub }}</span>
              </span>
              <AppIcon name="open-outline" :size="15" />
            </a>
          </div>

          <template v-if="post">
            <button
              v-if="post.box"
              type="button"
              class="absolute rounded-[16px] focus-visible:outline-2 focus-visible:outline-white"
              :style="{
                left: percent(post.box.x),
                top: percent(post.box.y),
                width: percent(post.box.w),
                height: percent(post.box.h),
              }"
              :aria-label="post.username ? `Post by ${post.username}` : 'Shared post'"
              :aria-expanded="postTip"
              data-story-post
              @click="postTip = !postTip"
            />
            <div
              v-if="postTip || !post.box"
              class="absolute -translate-x-1/2"
              :style="
                post.box
                  ? {
                      left: percent(post.box.x + post.box.w / 2),
                      top: `calc(${percent(post.box.y + post.box.h)} - 64px)`,
                    }
                  : { left: '50%', bottom: '28px' }
              "
              data-story-post-tip
            >
              <RouterLink
                v-if="post.available && postRoute"
                :to="postRoute"
                class="inline-flex h-9 items-center gap-1 rounded-full bg-white px-4 text-[14px] font-semibold whitespace-nowrap text-black shadow-[0_8px_24px_rgb(0_0_0/0.3)]"
                @click="close"
              >
                View post
                <AppIcon name="chevron-forward" :size="15" />
              </RouterLink>
              <a
                v-else-if="post.available"
                :href="post.url"
                target="_blank"
                rel="noopener"
                class="inline-flex h-9 items-center gap-1 rounded-full bg-white px-4 text-[14px] font-semibold whitespace-nowrap text-black shadow-[0_8px_24px_rgb(0_0_0/0.3)]"
              >
                View post
                <AppIcon name="open-outline" :size="15" />
              </a>
              <p
                v-else
                role="status"
                class="flex w-[230px] items-center gap-2.5 rounded-2xl bg-white px-3.5 py-3 text-black shadow-[0_8px_24px_rgb(0_0_0/0.3)]"
              >
                <AppIcon name="eye-off-outline" :size="20" />
                <span class="flex flex-col leading-tight">
                  <span class="text-[13.5px] font-semibold">Post no longer available</span>
                  <span class="text-[12px] text-[#555]">It was deleted or made private</span>
                </span>
              </p>
            </div>
          </template>

          <div
            v-if="failed"
            role="alert"
            class="absolute top-1/2 left-1/2 flex w-[min(260px,80%)] -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-3 rounded-2xl bg-black/60 px-5 py-5 text-center backdrop-blur-sm"
          >
            <AppIcon name="alert-circle-outline" :size="28" />
            <p class="text-[15px]">This story did not load.</p>
            <button
              type="button"
              class="inline-flex h-10 items-center rounded-full bg-white px-[18px] text-[14px] font-semibold text-black"
              @click="retry"
            >
              Try again
            </button>
          </div>

          <div class="absolute inset-x-0 top-0 flex flex-col gap-1.5 pt-3 pr-2 pl-3">
            <div role="img" :aria-label="`Story ${itemIndex + 1} of ${node.stories.length}`" class="flex gap-1 pr-1">
              <span
                v-for="(story, index) in node.stories"
                :key="story.id"
                class="h-[3px] flex-1 overflow-hidden rounded-full bg-white/40"
              >
                <span class="block h-full bg-white" :style="{ width: barWidth(index) }" />
              </span>
            </div>
            <div class="flex items-center gap-2.5">
              <Avatar :src="node.avatar" :name="node.username" :size="36" />
              <RouterLink v-if="profile" :to="profile" class="truncate text-[15px] font-semibold" @click="close">
                {{ node.username }}
              </RouterLink>
              <span class="flex-1 text-white/85">{{ timeAgo(item.created_at, 'short') }}</span>
              <button
                type="button"
                :aria-label="paused ? 'Play' : 'Pause'"
                :aria-pressed="paused"
                :class="control"
                @click="paused = !paused"
              >
                <AppIcon :name="paused ? 'play' : 'pause'" :size="22" />
              </button>
              <button
                v-if="!node.is_author"
                type="button"
                aria-label="Report story"
                :class="control"
                data-story-report
                @click="reporting = true"
              >
                <AppIcon name="flag-outline" :size="20" />
              </button>
              <button type="button" aria-label="Close stories" class="sm:hidden" :class="control" @click="close">
                <AppIcon name="close" :size="28" />
              </button>
            </div>
          </div>

          <section
            v-if="node.is_author && sheet === 'viewers'"
            ref="sheetRoot"
            role="dialog"
            aria-label="Viewers"
            class="absolute inset-x-0 bottom-0 z-10 flex max-h-[72%] flex-col rounded-t-2xl bg-[#1c1c1e] pb-3"
          >
            <header class="flex items-center justify-between gap-3 py-2 pr-2 pl-5">
              <h2 v-if="!poll" class="text-[17px] font-semibold">{{ viewsLabel }}</h2>
              <div v-else role="tablist" aria-label="Story activity" class="flex gap-1.5">
                <button
                  type="button"
                  role="tab"
                  :aria-selected="sheetTab === 'viewers'"
                  class="h-9 rounded-full px-4 text-[14px] font-semibold"
                  :class="
                    sheetTab === 'viewers' ? 'bg-white text-black' : 'bg-white/12 text-white/75 hover:bg-white/20'
                  "
                  @click="sheetTab = 'viewers'"
                >
                  {{ viewsLabel }}
                </button>
                <button
                  type="button"
                  role="tab"
                  :aria-selected="sheetTab === 'poll'"
                  class="h-9 rounded-full px-4 text-[14px] font-semibold"
                  :class="sheetTab === 'poll' ? 'bg-white text-black' : 'bg-white/12 text-white/75 hover:bg-white/20'"
                  data-poll-tab
                  @click="sheetTab = 'poll'"
                >
                  Poll {{ formatCount(poll.votes_count ?? 0) }}
                </button>
              </div>
              <button type="button" aria-label="Close viewers" data-autofocus :class="control" @click="closeSheet">
                <AppIcon name="close" :size="24" />
              </button>
            </header>
            <template v-if="!poll || sheetTab === 'viewers'">
              <p v-if="viewers.isPending.value" class="px-5 py-6 text-small text-white/70">Loading viewers.</p>
              <p v-else-if="viewers.isError.value" class="px-5 py-6 text-small text-white/70">Viewers did not load.</p>
              <p v-else-if="viewerList.length === 0" class="px-5 py-6 text-small text-white/70">
                No one has seen this story yet.
              </p>
              <ul v-else class="min-h-0 flex-1 overflow-y-auto px-2">
                <li v-for="viewer in viewerList" :key="viewer.id">
                  <RouterLink
                    :to="{ name: 'profile', params: { username: viewer.acct } }"
                    class="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-white/10"
                    @click="close"
                  >
                    <Avatar :src="viewer.avatar" :name="viewer.username" :size="40" />
                    <span class="flex min-w-0 flex-1 flex-col">
                      <span class="truncate text-[15px] font-semibold">{{ viewer.acct }}</span>
                      <span v-if="viewer.display_name" class="truncate text-small text-white/60">
                        <EmojiText :text="viewer.display_name" :emojis="viewer.emojis" />
                      </span>
                    </span>
                    <span class="shrink-0 text-small text-white/60">{{ timeAgo(viewer.viewed_at, 'short') }}</span>
                  </RouterLink>
                </li>
              </ul>
              <button
                v-if="viewers.hasNextPage.value"
                type="button"
                class="mx-auto mt-2 h-10 rounded-full px-4 text-small font-semibold hover:bg-white/10 disabled:opacity-60"
                :disabled="viewers.isFetchingNextPage.value"
                @click="viewers.fetchNextPage()"
              >
                {{ viewers.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
              </button>
            </template>
            <div v-else class="flex min-h-0 flex-1 flex-col overflow-y-auto px-5" data-poll-voters>
              <p class="pb-2 text-[17px] font-semibold">{{ poll.question }}</p>
              <section
                v-for="(option, index) in poll.options"
                :key="index"
                class="flex flex-col gap-1 border-t border-white/10 py-3"
                :aria-label="option.title"
              >
                <div class="flex items-center gap-2">
                  <h3 class="min-w-0 flex-1 truncate text-[15px] font-semibold">{{ option.title }}</h3>
                  <span class="shrink-0 text-small text-white/60">
                    {{ votesLabel(option.votes_count ?? 0) }} · {{ pollShare(index) }}%
                  </span>
                </div>
                <span class="mb-1 block h-[5px] rounded-full bg-white/12">
                  <span class="block h-full rounded-full bg-[#4da3ff]" :style="{ width: `${pollShare(index)}%` }" />
                </span>
                <RouterLink
                  v-for="voter in pollVoterList.filter((entry) => entry.choice === index)"
                  :key="voter.id"
                  :to="{ name: 'profile', params: { username: voter.account.acct } }"
                  class="-mx-2 flex items-center gap-3 rounded-xl px-2 py-1.5 hover:bg-white/10"
                  @click="close"
                >
                  <Avatar :src="voter.account.avatar" :name="voter.account.username" :size="36" />
                  <span class="flex min-w-0 flex-1 flex-col">
                    <span class="truncate text-[15px] font-semibold">{{ voter.account.acct }}</span>
                    <span v-if="voter.account.display_name" class="truncate text-small text-white/60">
                      <EmojiText :text="voter.account.display_name" :emojis="voter.account.emojis" />
                    </span>
                  </span>
                </RouterLink>
              </section>
              <p v-if="pollVoters.isPending.value" class="py-4 text-small text-white/70">Loading votes.</p>
              <p v-else-if="pollVoters.isError.value" class="py-4 text-small text-white/70">Votes did not load.</p>
              <button
                v-if="pollVoters.hasNextPage.value"
                type="button"
                class="mx-auto mt-2 h-10 rounded-full px-4 text-small font-semibold hover:bg-white/10 disabled:opacity-60"
                :disabled="pollVoters.isFetchingNextPage.value"
                @click="pollVoters.fetchNextPage()"
              >
                {{ pollVoters.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
              </button>
            </div>
          </section>

          <div
            v-if="node.is_author && sheet === 'delete'"
            class="absolute inset-0 z-10 flex items-end bg-black/50 sm:items-center sm:justify-center"
            @click.self="closeSheet"
          >
            <div
              ref="sheetRoot"
              role="alertdialog"
              aria-modal="true"
              aria-labelledby="story-delete-title"
              aria-describedby="story-delete-body"
              class="flex w-full flex-col gap-2 rounded-t-2xl bg-[#1c1c1e] p-6 text-center sm:max-w-[320px] sm:rounded-2xl"
            >
              <h2 id="story-delete-title" class="text-[17px] font-semibold">Delete this story?</h2>
              <p id="story-delete-body" class="text-small text-white/70">It will be removed for everyone right away.</p>
              <p v-if="deleteError" role="alert" class="text-small font-medium text-[#ff8a80]">{{ deleteError }}</p>
              <button
                type="button"
                data-autofocus
                class="mt-3 h-11 rounded-full bg-[#ff453a] text-[15px] font-semibold text-white disabled:opacity-60"
                :disabled="remove.isPending.value"
                @click="confirmDelete"
              >
                {{ remove.isPending.value ? 'Deleting' : 'Delete' }}
              </button>
              <button
                type="button"
                class="h-11 rounded-full text-[15px] font-semibold hover:bg-white/10"
                @click="closeSheet"
              >
                Cancel
              </button>
            </div>
          </div>
        </article>
        <div class="flex h-[72px] w-full shrink-0 flex-col justify-center" data-story-bar>
          <div v-if="node.is_author" ref="ownBar" class="flex items-center gap-1 pr-2 pl-3" data-story-own-bar>
            <button
              type="button"
              class="inline-flex h-11 items-center gap-2 rounded-full bg-black/40 px-4 text-[15px] font-semibold backdrop-blur-sm hover:bg-black/60"
              aria-haspopup="dialog"
              @click="openSheet('viewers')"
            >
              <AppIcon name="people-outline" :size="20" />
              {{ poll && poll.votes_count !== null ? `${viewsLabel} · ${votesLabel(poll.votes_count)}` : viewsLabel }}
            </button>
            <span class="flex-1" />
            <button type="button" aria-label="Add to your story" :class="control" @click="addMore">
              <AppIcon name="add-circle-outline" :size="26" />
            </button>
            <button
              type="button"
              aria-label="Delete this story"
              aria-haspopup="dialog"
              :class="control"
              @click="openSheet('delete')"
            >
              <AppIcon name="trash-outline" :size="24" />
            </button>
          </div>
          <div v-if="canReply" class="relative pr-2 pl-4" data-story-reply-bar>
            <p
              v-if="replyError"
              role="alert"
              class="absolute inset-x-4 bottom-full mb-1.5 flex items-center gap-1.5 px-1.5 text-[13px] text-[#ffb3b3] [text-shadow:0_1px_6px_rgb(0_0_0/0.6)]"
            >
              <AppIcon name="alert-circle-outline" :size="15" />
              <span>{{ replyError }}</span>
              <button
                type="button"
                class="font-semibold text-white underline-offset-2 hover:underline"
                @click="retryReply"
              >
                Try again
              </button>
            </p>
            <p
              v-else-if="sent"
              role="status"
              class="absolute inset-x-4 bottom-full mb-1.5 px-1.5 text-[13px] text-white/90 [text-shadow:0_1px_6px_rgb(0_0_0/0.6)]"
            >
              Sent to your messages with {{ node.username }}.
              <RouterLink
                :to="{ name: 'messages', params: { id: sent } }"
                class="font-semibold text-white underline-offset-2 hover:underline"
                @click="close"
              >
                Open
              </RouterLink>
            </p>
            <form :aria-label="`Reply to ${node.username}`" class="flex items-center gap-1" @submit.prevent="submit">
              <input
                ref="replyInput"
                v-model="text"
                type="text"
                :placeholder="gifSending ? 'Sending GIF' : sent ? 'Reply sent' : `Reply to ${node.username}`"
                :aria-label="`Reply to ${node.username}`"
                :aria-invalid="!!replyError"
                autocomplete="off"
                class="h-12 min-w-0 flex-1 rounded-full border-[1.5px] border-white/70 bg-transparent px-5 text-[15px] text-white outline-none placeholder:text-white/90 focus-visible:border-white aria-[invalid=true]:border-[#ff6b6b]"
                @focus="typing = true"
                @blur="typing = false"
                @input="replyError = ''"
              />
              <button
                v-if="gifs"
                type="button"
                aria-label="Reply with a GIF"
                aria-haspopup="dialog"
                data-gif-button
                :class="[control, 'disabled:opacity-40']"
                :disabled="replyBusy"
                @click="gifOpen = true"
              >
                <AppIcon name="gif-outline" :size="27" />
              </button>
              <EmojiButton
                :field="replyInput"
                quick
                :size="24"
                button-class="size-touch rounded-full"
                idle-class="text-white hover:bg-white/15"
                active-class="bg-white/20 text-white"
                @open="emojiOpen = true"
                @close="emojiOpen = false"
              />
              <button
                type="submit"
                aria-label="Send reply"
                :class="[control, 'disabled:opacity-40']"
                :disabled="!text.trim() || replyBusy"
              >
                <AppIcon name="paper-plane-outline" :size="26" />
              </button>
            </form>
            <KlipyPicker v-if="gifOpen" title="Reply with a GIF" @pick="sendGif" @close="gifOpen = false" />
          </div>
          <p v-else-if="!node.is_author" class="text-center text-[13px] text-white/85" data-replies-off>
            {{ node.username }} turned off replies
          </p>
        </div>
      </div>

      <button type="button" aria-label="Next" :class="arrow" @click="next">
        <AppIcon name="chevron-forward" :size="22" />
      </button>

      <button
        v-if="nextNode"
        type="button"
        :aria-label="`Stories from ${nextNode.username}`"
        :data-hero="`story:${nextNode.id}`"
        :class="side"
        @click="jump(nextNode)"
      >
        <img
          v-if="cover(nextNode)"
          :src="cover(nextNode) ?? ''"
          alt=""
          class="absolute inset-0 size-full object-cover opacity-40"
        />
        <span
          class="relative flex rounded-full border-2 p-[3px]"
          :class="nextNode.hasViewed ? 'border-white/60' : 'border-white'"
        >
          <Avatar :src="nextNode.avatar" :name="nextNode.username" :size="56" />
        </span>
        <span class="relative max-w-[90%] truncate text-[15px] font-semibold">{{ nextNode.username }}</span>
      </button>
      <span v-else aria-hidden="true" :class="[side, 'invisible']" />
    </div>
  </Teleport>
  <ReportModal
    v-if="reporting && node && item"
    object-type="story"
    :object-id="item.id"
    :name="node.username"
    @close="reporting = false"
  />
</template>
