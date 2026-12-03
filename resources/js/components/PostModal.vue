<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import ConversationView from '@/components/ConversationView.vue'
import ModalShell from '@/components/ModalShell.vue'
import PostDetail from '@/components/PostDetail.vue'
import { openModalCount } from '@/composables/useModalStack'
import { usePostModal } from '@/composables/usePostModal'
import { useStatus } from '@/composables/useStatus'
import type { MediaAttachment } from '@/types/pixelfed'
import { aspectFor, isVideo } from '@/utils/media'

const SIDEBAR_WIDTH = 420
const MAX_WIDTH = 1180
const MIN_HEIGHT = 420
const MIN_MEDIA_WIDTH = 400
const GUTTER_X = 176
const GUTTER_Y = 96

const route = useRoute()
const { previous, next, go, close } = usePostModal()

const id = computed(() => String(route.params.id ?? ''))
const status = useStatus(id)

const viewport = ref({ width: window.innerWidth, height: window.innerHeight })
const measured = ref<Record<string, number>>({})

const media = computed(() => status.data.value?.media_attachments?.[0])
const conversation = computed(() => {
  const value = status.data.value
  const post = value ? (value.reblog ?? value) : null
  return post && !post.media_attachments?.length ? post : null
})
const panel = ref<HTMLElement | null>(null)
const aspect = computed(() => (media.value && measured.value[media.value.id]) || aspectFor(media.value))

function hasDimensions(item: MediaAttachment): boolean {
  const original = item.meta?.original
  return !!(original?.aspect || (original?.width && original?.height))
}

watch(
  media,
  (item) => {
    if (!item || hasDimensions(item) || measured.value[item.id]) {
      return
    }
    const src = isVideo(item) ? item.preview_url : item.url
    if (!src) {
      return
    }
    const probe = new Image()
    probe.onload = () => {
      if (probe.naturalWidth > 0 && probe.naturalHeight > 0) {
        measured.value = { ...measured.value, [item.id]: probe.naturalWidth / probe.naturalHeight }
      }
    }
    probe.src = src
  },
  { immediate: true },
)

const size = computed(() => {
  const maxHeight = Math.max(0, viewport.value.height - GUTTER_Y)
  const maxMedia = Math.max(0, Math.min(MAX_WIDTH, viewport.value.width - GUTTER_X) - SIDEBAR_WIDTH)
  const minHeight = Math.min(MIN_HEIGHT, maxHeight)
  const minMedia = Math.min(MIN_MEDIA_WIDTH, maxMedia)
  const height = Math.min(maxHeight, Math.max(minHeight, maxMedia / aspect.value))
  const mediaWidth = Math.min(maxMedia, Math.max(minMedia, height * aspect.value))

  return {
    width: `${Math.round(mediaWidth + SIDEBAR_WIDTH)}px`,
    height: `${Math.round(height)}px`,
  }
})

const float = 'absolute z-10 flex size-touch items-center justify-center rounded-full text-white'

function onKeydown(event: KeyboardEvent) {
  if (event.target instanceof HTMLInputElement || openModalCount.value > 1) {
    return
  }
  if (event.key === 'ArrowLeft') {
    go(previous.value)
  }
  if (event.key === 'ArrowRight') {
    go(next.value)
  }
}

function onResize() {
  viewport.value = { width: window.innerWidth, height: window.innerHeight }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('resize', onResize)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('resize', onResize)
})
</script>

<template>
  <ModalShell
    :label="status.data.value ? `Post by ${status.data.value.account.acct}` : 'Post'"
    padding="px-[88px] py-12"
    panel="max-w-full"
    @close="close"
  >
    <template #outside>
      <button type="button" aria-label="Close" :class="[float, 'top-3 right-4']" @click="close">
        <AppIcon name="close" :size="28" />
      </button>
      <button
        v-if="previous"
        type="button"
        aria-label="Previous post"
        :class="[float, 'top-1/2 left-[22px] -translate-y-1/2 bg-white/15']"
        @click="go(previous)"
      >
        <AppIcon name="chevron-back" :size="22" />
      </button>
      <button
        v-if="next"
        type="button"
        aria-label="Next post"
        :class="[float, 'top-1/2 right-[22px] -translate-y-1/2 bg-white/15']"
        @click="go(next)"
      >
        <AppIcon name="chevron-forward" :size="22" />
      </button>
    </template>

    <div
      v-if="conversation"
      ref="panel"
      class="max-h-[calc(100dvh-96px)] w-[680px] max-w-full overflow-y-auto rounded-2xl bg-surface px-6 py-7 sm:px-10"
    >
      <ConversationView :key="conversation.id" :status="conversation" :scroll-root="panel" />
    </div>

    <div
      v-else
      class="max-w-full overflow-hidden rounded-2xl bg-surface transition-[width,height] duration-200 ease-out motion-reduce:transition-none"
      :style="size"
    >
      <PostDetail v-if="status.data.value" :key="status.data.value.id" :status="status.data.value" variant="split" />
      <p v-else class="flex size-full items-center justify-center text-mute">
        {{ status.isError.value ? 'This post did not load.' : 'Loading.' }}
      </p>
    </div>
  </ModalShell>
</template>
