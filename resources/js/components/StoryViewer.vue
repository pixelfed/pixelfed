<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import { useStoryViewer } from '@/composables/useStoryViewer'
import type { StoryNode } from '@/types/stories'
import { timeAgo } from '@/utils/format'

const DEFAULT_DURATION = 5

const { node, item, itemIndex, previousNode, nextNode, close, next, previous, jump, markSeen, reply } = useStoryViewer()

const root = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const progress = ref(0)
const paused = ref(false)
const typing = ref(false)
const text = ref('')
const sent = ref(false)

let frame = 0
let last = 0
let restore: HTMLElement | null = null

const halted = computed(() => paused.value || typing.value || reply.isPending.value)
const duration = computed(() =>
  item.value?.duration && item.value.duration > 0 ? item.value.duration : DEFAULT_DURATION,
)
const profile = computed(() =>
  node.value ? { name: 'profile', params: { username: node.value.username_acct } } : null,
)

function cover(target: StoryNode): string | null {
  return target.stories.find((story) => story.type === 'photo')?.url ?? null
}

function tick(now: number) {
  const delta = last ? now - last : 0
  last = now

  if (item.value?.type === 'photo' && !halted.value) {
    progress.value = Math.min(1, progress.value + delta / (duration.value * 1000))
    if (progress.value >= 1) {
      next()
    }
  }

  frame = requestAnimationFrame(tick)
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

function submit() {
  const caption = text.value.trim()
  if (!caption || !item.value || reply.isPending.value) {
    return
  }
  reply.mutate(
    { id: item.value.id, caption },
    {
      onSuccess: () => {
        text.value = ''
        sent.value = true
      },
    },
  )
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    close()
    return
  }
  if (event.target instanceof HTMLInputElement) {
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
  (id) => {
    progress.value = 0
    sent.value = false
    reply.reset()
    if (id && !item.value?.viewed) {
      markSeen(id)
    }
  },
  { immediate: true },
)

watch(halted, (value) => {
  const el = video.value
  if (!el) {
    return
  }
  if (value) {
    el.pause()
  } else {
    el.play().catch(() => {})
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

      <article
        class="relative h-full w-full shrink-0 overflow-hidden bg-[#1c1c1e] sm:aspect-[9/16] sm:w-auto sm:max-w-full sm:rounded-xl"
      >
        <video
          v-if="item.type === 'video'"
          :key="item.id"
          ref="video"
          :src="item.url"
          autoplay
          playsinline
          class="absolute inset-0 size-full object-cover"
          @timeupdate="onVideoTime"
          @ended="next"
        />
        <img v-else :key="`photo-${item.id}`" :src="item.url" alt="" class="absolute inset-0 size-full object-cover" />

        <div
          aria-hidden="true"
          class="absolute inset-0 bg-[linear-gradient(rgb(0_0_0/0.5),transparent_22%,transparent_76%,rgb(0_0_0/0.55))]"
        />

        <button type="button" aria-label="Previous story" class="absolute inset-y-0 left-0 w-1/3" @click="previous" />
        <button type="button" aria-label="Next story" class="absolute inset-y-0 right-0 w-1/3" @click="next" />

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
            <button type="button" aria-label="Close stories" class="sm:hidden" :class="control" @click="close">
              <AppIcon name="close" :size="28" />
            </button>
          </div>
        </div>

        <form
          v-if="!node.is_author"
          :aria-label="`Reply to ${node.username}`"
          class="absolute inset-x-0 bottom-0 flex items-center gap-1 pr-2 pb-4 pl-4"
          @submit.prevent="submit"
        >
          <input
            v-model="text"
            type="text"
            :placeholder="sent ? 'Reply sent' : `Reply to ${node.username}`"
            :aria-label="`Reply to ${node.username}`"
            autocomplete="off"
            class="h-12 min-w-0 flex-1 rounded-full border-[1.5px] border-white/70 bg-transparent px-5 text-[15px] text-white outline-none placeholder:text-white/90 focus-visible:border-white"
            @focus="typing = true"
            @blur="typing = false"
          />
          <button
            type="submit"
            aria-label="Send reply"
            :class="[control, 'disabled:opacity-40']"
            :disabled="!text.trim() || reply.isPending.value"
          >
            <AppIcon name="paper-plane-outline" :size="26" />
          </button>
        </form>
      </article>

      <button type="button" aria-label="Next" :class="arrow" @click="next">
        <AppIcon name="chevron-forward" :size="22" />
      </button>

      <button
        v-if="nextNode"
        type="button"
        :aria-label="`Stories from ${nextNode.username}`"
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
</template>
