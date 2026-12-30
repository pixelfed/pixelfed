<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { Status } from '@/types/pixelfed'
import { videoAspect, videoBadge } from '@/utils/remoteVideo'

const props = withDefaults(
  defineProps<{
    status: Status
    rounded?: string
    fill?: boolean
    minAspect?: number
    filterLabel?: string | null
  }>(),
  {
    rounded: 'rounded-md',
    fill: false,
    minAspect: undefined,
    filterLabel: null,
  },
)

const { settings } = useFeedSettings()

const playing = ref(false)
const revealed = ref(false)
const failed = ref(false)

const video = computed(() => props.status.video ?? null)
const badge = computed(() => videoBadge(video.value))
const thumbnail = computed(() => (failed.value ? null : (video.value?.thumbnail?.url ?? null)))
const warned = computed(() => !!props.status.spoiler_text?.trim())
const hidden = computed(
  () =>
    !revealed.value &&
    (!!props.filterLabel || (!!props.status.sensitive && (settings.value.blurSensitive || warned.value))),
)
const aspect = computed(() => {
  const base = video.value ? videoAspect(video.value) : 16 / 9
  return props.minAspect ? Math.max(base, props.minAspect) : base
})
const frameStyle = computed(() => (props.fill ? undefined : { aspectRatio: String(aspect.value) }))
const playLabel = computed(() => `Play ${video.value?.title ?? 'video'}`)

watch(
  () => props.status.id,
  () => {
    playing.value = false
    revealed.value = false
    failed.value = false
  },
)

function play() {
  if (video.value?.embed_url) {
    playing.value = true
  }
}
</script>

<template>
  <div
    v-if="video"
    class="relative w-full overflow-hidden bg-black"
    :class="[rounded, fill ? 'h-full' : '']"
    :style="frameStyle"
    data-remote-video
  >
    <iframe
      v-if="playing && video.embed_url && !hidden"
      :src="video.embed_url"
      :title="video.title"
      class="absolute inset-0 size-full border-0"
      sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation"
      allow="autoplay; fullscreen; picture-in-picture; encrypted-media"
      allowfullscreen
      referrerpolicy="no-referrer"
      data-remote-video-frame
    />

    <template v-else-if="!hidden">
      <img
        v-if="thumbnail"
        :src="thumbnail"
        alt=""
        loading="lazy"
        decoding="async"
        referrerpolicy="no-referrer"
        class="absolute inset-0 size-full"
        :class="fill ? 'object-contain' : 'object-cover'"
        @error="failed = true"
      />

      <template v-if="video.embed_url">
        <button
          type="button"
          class="group absolute inset-0 flex items-center justify-center"
          :aria-label="playLabel"
          data-remote-video-play
          @click="play"
        >
          <span
            class="flex size-14 items-center justify-center rounded-full bg-black/55 text-white transition-colors group-hover:bg-black/75"
          >
            <AppIcon name="play" :size="26" class="translate-x-px" />
          </span>
        </button>
        <span
          v-if="video.host"
          class="pointer-events-none absolute top-2.5 left-2.5 flex h-[22px] max-w-[70%] items-center gap-1 rounded-md bg-black/65 px-1.5 text-[11px] font-bold text-white"
        >
          <AppIcon name="videocam-outline" :size="13" class="shrink-0" />
          <span class="truncate">{{ video.host }}</span>
        </span>
      </template>

      <div
        v-else
        class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-black/55 px-6 text-center text-white"
        data-remote-video-blocked
      >
        <span class="text-label text-pretty">The uploader turned off embedding</span>
        <a
          :href="video.watch_url"
          target="_blank"
          rel="noopener noreferrer nofollow"
          class="flex h-9 items-center gap-1.5 rounded-full bg-white px-4 text-[14px] font-semibold text-black hover:bg-white/90"
        >
          Watch on {{ video.host }}
          <AppIcon name="open-outline" :size="15" />
        </a>
      </div>

      <span
        v-if="badge"
        class="pointer-events-none absolute right-2.5 bottom-2.5 flex h-[22px] items-center rounded-md px-1.5 text-[11px] font-bold text-white tabular-nums"
        :class="video.live ? 'bg-badge' : 'bg-black/70'"
        data-remote-video-badge
      >
        {{ badge }}
      </span>
    </template>

    <button
      v-else
      type="button"
      class="absolute inset-0 flex flex-col items-center justify-center gap-2 overflow-hidden text-white/80"
      @click="revealed = true"
    >
      <img
        v-if="thumbnail"
        :src="thumbnail"
        alt=""
        aria-hidden="true"
        referrerpolicy="no-referrer"
        class="absolute inset-0 size-full scale-110 object-cover blur-2xl"
        @error="failed = true"
      />
      <span aria-hidden="true" class="absolute inset-0 bg-black/45" />
      <AppIcon name="eye-off-outline" :size="28" class="relative" />
      <span class="relative text-label text-white">{{ filterLabel ? 'Filtered' : 'Sensitive content' }}</span>
      <span class="relative max-w-[80%] text-small text-pretty">
        <template v-if="filterLabel">{{ filterLabel }}</template>
        <EmojiText v-else-if="status.spoiler_text" :text="status.spoiler_text" :emojis="status.emojis" />
        <template v-else>Select to show</template>
      </span>
    </button>
  </div>
</template>
