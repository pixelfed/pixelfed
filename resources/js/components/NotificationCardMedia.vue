<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import PostLink from '@/components/PostLink.vue'
import VideoStill from '@/components/VideoStill.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'
import { isGif, isMixed, isVideo, needsFrame } from '@/utils/media'

const props = defineProps<{
  status: Status
  hidden: boolean
}>()

const emit = defineEmits<{
  show: []
}>()

const media = computed(() => props.status.media_attachments?.[0] ?? null)
const count = computed(() => props.status.media_attachments?.length ?? 0)
const src = computed(() => cropSrc(media.value) || props.status.video?.thumbnail?.url || '')
const still = computed(() => (needsFrame(media.value) ? (media.value?.url ?? '') : ''))
const chip = computed<{ icon: IconName | null; label: string } | null>(() => {
  if (isGif(media.value)) {
    return { icon: null, label: 'GIF' }
  }
  if (isMixed(props.status.media_attachments)) {
    return { icon: 'albums-play', label: `1/${count.value}` }
  }
  if (isVideo(media.value) || (!media.value && props.status.video)) {
    return { icon: 'play', label: 'Video' }
  }
  return count.value > 1 ? { icon: 'albums-outline', label: `1/${count.value}` } : null
})
</script>

<template>
  <div class="relative aspect-[6/5] w-full shrink-0 overflow-hidden bg-tile" data-notification-card-media>
    <component
      :is="hidden ? 'div' : PostLink"
      v-bind="hidden ? {} : { status, thread: true, 'aria-label': 'Open post' }"
      class="absolute inset-0 block"
    >
      <VideoStill
        v-if="still"
        :src="still"
        :position="cropStyle(media)?.objectPosition"
        :class="hidden ? 'scale-110 blur-xl' : ''"
      />
      <img
        v-else-if="src"
        :src="src"
        :alt="hidden ? '' : (media?.description ?? '')"
        class="absolute inset-0 size-full object-cover"
        :class="hidden ? 'scale-110 blur-xl' : ''"
        :style="cropStyle(media)"
      />
      <span
        v-if="chip && !hidden"
        class="absolute top-2.5 right-2.5 flex h-6 items-center gap-1 rounded-full bg-black/60 px-2 text-caption font-semibold text-white"
      >
        <AppIcon v-if="chip.icon" :name="chip.icon" :size="12" />
        {{ chip.label }}
      </span>
    </component>

    <div
      v-if="hidden"
      class="absolute inset-0 flex flex-col items-center justify-center gap-2.5 bg-black/40 px-4 text-center text-white"
    >
      <AppIcon name="eye-off-outline" :size="26" />
      <span class="line-clamp-2 font-semibold wrap-anywhere">
        <EmojiText :text="status.spoiler_text?.trim() || 'Sensitive content'" :emojis="status.emojis" />
      </span>
      <button
        type="button"
        class="h-8 rounded-full bg-white/90 px-3.5 text-small font-semibold text-[#111113]"
        @click="emit('show')"
      >
        Show
      </button>
    </div>
  </div>
</template>
