<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { Status } from '@/types/pixelfed'
import { feedAspect, isVideo } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    status: Status
    rounded?: string
    fill?: boolean
  }>(),
  {
    rounded: 'rounded-md',
    fill: false,
  },
)

const index = ref(0)
const revealed = ref(false)

const media = computed(() => props.status.media_attachments ?? [])
const current = computed(() => media.value[index.value])
const aspect = computed(() => feedAspect(media.value[0]))
const hidden = computed(() => !!props.status.sensitive && !revealed.value)

function step(delta: number) {
  index.value = Math.min(media.value.length - 1, Math.max(0, index.value + delta))
}
</script>

<template>
  <div
    v-if="current"
    class="relative w-full overflow-hidden"
    :class="[rounded, fill ? 'h-full bg-surface' : 'bg-tile']"
    :style="fill ? undefined : { aspectRatio: String(aspect) }"
  >
    <template v-if="!hidden">
      <video
        v-if="isVideo(current)"
        :key="current.id"
        :src="current.url"
        :poster="current.preview_url"
        controls
        playsinline
        preload="metadata"
        class="absolute inset-0 size-full object-contain"
      />
      <img
        v-else
        :key="current.id"
        :src="current.url"
        :alt="current.description ?? ''"
        loading="lazy"
        class="absolute inset-0 size-full"
        :class="fill ? 'object-contain' : 'object-cover'"
      />
    </template>

    <button
      v-else
      type="button"
      class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-mute"
      @click="revealed = true"
    >
      <AppIcon name="eye-off-outline" :size="28" />
      <span class="text-label text-ink">Sensitive content</span>
      <span class="text-small">{{ status.spoiler_text || 'Select to show' }}</span>
    </button>

    <template v-if="media.length > 1 && !hidden">
      <span
        class="absolute top-2.5 right-2.5 rounded-full bg-black/60 px-2 py-0.5 text-caption font-semibold text-white"
      >
        {{ index + 1 }}/{{ media.length }}
      </span>
      <button
        v-if="index > 0"
        type="button"
        aria-label="Previous photo"
        class="absolute top-1/2 left-2 flex size-touch -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white"
        @click="step(-1)"
      >
        <AppIcon name="chevron-back" :size="20" />
      </button>
      <button
        v-if="index < media.length - 1"
        type="button"
        aria-label="Next photo"
        class="absolute top-1/2 right-2 flex size-touch -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white"
        @click="step(1)"
      >
        <AppIcon name="chevron-forward" :size="20" />
      </button>
    </template>
  </div>
</template>
