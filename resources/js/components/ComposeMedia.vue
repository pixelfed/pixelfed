<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FocusPreviews from '@/components/FocusPreviews.vue'
import FocusStage from '@/components/FocusStage.vue'
import PhotoEditor from '@/components/PhotoEditor.vue'
import VideoEditor from '@/components/VideoEditor.vue'
import { useAltRequired } from '@/composables/useAltRequired'
import { useCompose, type ComposeItem } from '@/composables/useCompose'
import { useReorder } from '@/composables/useReorder'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { fromPoint, pointPosition, toPoint, type FocusPoint } from '@/lib/focus'
import type { PhotoEdits } from '@/lib/photoEdits'
import { defaultEdits, formatBytes, formatClock, resolutionLabel, type VideoEdits } from '@/lib/videoTools'
import type { MediaFocus } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    limit: number
    accept: string[]
    variant?: 'rail' | 'dock'
  }>(),
  {
    variant: 'rail',
  },
)

const emit = defineEmits<{
  files: [files: File[]]
}>()

const input = ref<HTMLInputElement | null>(null)
const preview = ref<HTMLVideoElement | null>(null)
const playing = ref(false)
const editing = ref<string | null>(null)
const focusing = ref<string | null>(null)
const {
  items,
  selected,
  selectedIndex,
  selectedKey,
  sharing,
  draft,
  swap,
  takeSwap,
  dropSwap,
  moveItem,
  removeItem,
  retry,
  applyVideoEdits,
  applyPhotoEdits,
  setPhotoFocus,
  photoExif,
  uploadRules,
} = useCompose()

const MASTODON_LIMIT = 4

const { config } = useSiteConfig()
const altRequired = useAltRequired()
const reorder = useReorder(moveItem, () => items.value.length)

function move(key: string, offset: number) {
  const index = items.value.findIndex((item) => item.key === key)
  moveItem(index, index + offset)
}

const videoCount = computed(() => items.value.filter((item) => item.kind === 'video').length)
const federates = computed(
  () =>
    config.value?.activitypub?.enabled !== false &&
    draft.visibility !== 'circle' &&
    !draft.localOnly &&
    !draft.quote?.local_only,
)
const unseen = computed(() =>
  federates.value ? items.value.findIndex((item, index) => item.kind === 'video' && index >= MASTODON_LIMIT) : -1,
)

function needsAlt(item: ComposeItem): boolean {
  return altRequired.value && item.kind === 'image' && item.state !== 'error' && !item.alt.trim()
}

const focusItem = computed(() =>
  selected.value && selected.value.key === focusing.value && selected.value.photo ? selected.value : null,
)
const focusPoint = computed(() => toPoint(focusItem.value?.photo?.focus))

watch(selectedKey, () => {
  focusing.value = null
})

watch(sharing, (value) => {
  if (value) {
    focusing.value = null
  }
})

const editingItem = computed(() => items.value.find((item) => item.key === editing.value) ?? null)
const editorProps = computed(() => {
  const item = editingItem.value
  const info = item?.video?.info
  if (!item || !info) {
    return null
  }
  const rules = uploadRules()
  return {
    file: item.original,
    url: item.previewUrl,
    info,
    edits: item.video?.edits ?? defaultEdits(info),
    maxBytes: rules.maxBytes,
    allowedTypes: rules.allowedTypes,
  }
})

const photoProps = computed(() => {
  const item = editingItem.value
  if (!item?.photo) {
    return null
  }
  const key = item.key
  return {
    file: item.original,
    url: item.photo.originalUrl,
    edits: item.photo.edits,
    rules: uploadRules(),
    exif: () => photoExif(key),
    focus: item.photo.focus,
  }
})

function canEdit(item: ComposeItem): boolean {
  return !!item.video?.info && item.state !== 'checking' && item.video.problem !== 'unsupported'
}

function canEditPhoto(item: ComposeItem): boolean {
  return !!item.photo && !sharing.value && item.state !== 'uploading'
}

function canFocus(item: ComposeItem): boolean {
  return !!item.photo && !sharing.value && item.state !== 'error'
}

function photoPosition(item: ComposeItem): { objectPosition: string } | undefined {
  const position = pointPosition(toPoint(item.photo?.focus))
  return position ? { objectPosition: position } : undefined
}

function moveFocus(point: FocusPoint) {
  if (focusItem.value) {
    setPhotoFocus(focusItem.value.key, fromPoint(point))
  }
}

function centerFocus() {
  if (focusItem.value) {
    setPhotoFocus(focusItem.value.key, null)
  }
}

function applyFocus(focus: MediaFocus | null) {
  if (editing.value) {
    setPhotoFocus(editing.value, focus)
  }
}

function applyPhoto(edits: PhotoEdits | null, file: File | null) {
  if (editing.value) {
    applyPhotoEdits(editing.value, edits, file)
  }
  editing.value = null
}

function photoChip(item: ComposeItem): string {
  const optimized = item.photo?.optimized
  return optimized && item.file === optimized.file
    ? `${formatBytes(optimized.from)} to ${formatBytes(optimized.to)}`
    : ''
}

function videoChip(item: ComposeItem): string {
  const video = item.video
  if (video?.optimized) {
    return `${formatBytes(video.optimized.from)} to ${formatBytes(video.optimized.to)}`
  }
  if (video?.info) {
    return `${resolutionLabel(video.info.width, video.info.height)} · ${formatBytes(item.file.size)}`
  }
  return ''
}

function applyEdits(edits: VideoEdits) {
  if (editing.value) {
    applyVideoEdits(editing.value, edits)
  }
  editing.value = null
}

function togglePreview() {
  const el = preview.value
  if (!el) {
    return
  }
  if (el.paused) {
    void el.play()
  } else {
    el.pause()
  }
}

function onPick(event: Event) {
  const target = event.target as HTMLInputElement
  const files = Array.from(target.files ?? [])
  target.value = ''
  if (files.length > 0) {
    emit('files', files)
  }
}

const overlay = 'flex items-center justify-center rounded-full bg-black/60 text-white'
</script>

<template>
  <div class="flex min-w-0 flex-col" :class="variant === 'dock' ? 'gap-4' : 'gap-3'">
    <div
      v-if="selected"
      class="relative overflow-hidden"
      :class="[
        variant === 'dock' ? 'aspect-[4/5] rounded-tile' : 'aspect-square rounded-xl',
        selected.kind === 'video' ? 'bg-black' : 'bg-screen',
      ]"
    >
      <template v-if="selected.kind === 'video'">
        <video
          ref="preview"
          :key="selected.key"
          :src="selected.previewUrl"
          playsinline
          muted
          loop
          class="absolute inset-0 size-full object-contain"
          @play="playing = true"
          @pause="playing = false"
        />
        <button
          v-if="selected.state === 'ready' || selected.state === 'uploading'"
          type="button"
          :aria-label="playing ? 'Pause' : 'Play'"
          class="absolute inset-0 flex items-center justify-center"
          @click="togglePreview"
        >
          <span v-if="!playing" class="flex size-16 items-center justify-center rounded-full bg-black/45 text-white">
            <AppIcon name="play" :size="30" class="ml-1" />
          </span>
        </button>
      </template>
      <FocusStage
        v-else-if="focusItem"
        :src="focusItem.previewUrl"
        :alt="focusItem.alt"
        :frame="props.variant === 'dock' ? 4 / 5 : 1"
        :model-value="focusPoint"
        @update:model-value="moveFocus"
      />
      <img
        v-else
        :src="selected.previewUrl"
        :alt="selected.alt"
        class="absolute inset-0 size-full object-cover"
        :style="photoPosition(selected)"
      />

      <div
        v-if="selected.state === 'checking'"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2.5 bg-black/45 p-6 text-center text-white"
        role="status"
      >
        <span class="size-[34px] rounded-full border-[3px] border-white/30 border-t-white motion-safe:animate-spin" />
        <span class="text-[15px] font-bold">Checking the video</span>
      </div>

      <div
        v-else-if="selected.state === 'optimizing'"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2.5 bg-black/55 p-6 text-center text-white"
        role="progressbar"
        :aria-label="selected.kind === 'video' ? 'Optimizing the video' : 'Optimizing the photo'"
        :aria-valuenow="Math.round(selected.progress * 100)"
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <span
          class="flex size-[72px] items-center justify-center rounded-full"
          :style="{
            background: `conic-gradient(#fff ${selected.progress * 360}deg, rgba(255,255,255,.25) 0)`,
          }"
        >
          <span class="flex size-[62px] items-center justify-center rounded-full bg-black/55 text-[15px] font-bold">
            {{ Math.round(selected.progress * 100) }}%
          </span>
        </span>
        <span class="text-[15px] font-bold">Optimizing</span>
        <span v-if="selected.video?.estimate" class="text-small opacity-85">
          {{ formatBytes(selected.original.size) }}, about {{ formatBytes(selected.video.estimate) }} when done
        </span>
        <span v-else-if="selected.photo" class="text-small opacity-85">
          {{ formatBytes(selected.original.size) }}, fitting it under {{ formatBytes(uploadRules().maxBytes) }}
        </span>
      </div>

      <div
        v-if="selected.state === 'uploading'"
        class="absolute inset-x-0 bottom-0 h-1 bg-black/30"
        role="progressbar"
        aria-label="Uploading"
        :aria-valuenow="Math.round(selected.progress * 100)"
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <div class="h-full bg-white transition-[width]" :style="{ width: `${Math.round(selected.progress * 100)}%` }" />
      </div>

      <div
        v-if="selected.state === 'error' && selected.video?.problem === 'too-long'"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2.5 bg-black/65 p-6 text-center text-white"
      >
        <AppIcon name="time-outline" :size="30" />
        <p class="text-[15px] font-bold">Too long to fit</p>
        <p class="max-w-[320px] text-small opacity-90">{{ selected.error }}</p>
        <div class="flex gap-2">
          <button
            type="button"
            class="inline-flex h-10 items-center rounded-full bg-white px-[18px] text-small font-semibold text-black"
            @click="editing = selected.key"
          >
            Trim
          </button>
          <button
            type="button"
            class="inline-flex h-10 items-center rounded-full bg-white/15 px-[18px] text-small font-semibold text-white"
            @click="removeItem(selected.key)"
          >
            Remove
          </button>
        </div>
      </div>

      <div
        v-else-if="selected.state === 'error' && selected.video?.problem === 'unsupported'"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2.5 bg-black/70 p-6 text-center text-white"
      >
        <AppIcon name="alert-circle-outline" :size="30" />
        <p class="text-[15px] font-bold">This browser can’t shrink videos</p>
        <p class="max-w-[320px] text-small opacity-90">{{ selected.error }}</p>
        <button
          type="button"
          class="inline-flex h-10 items-center rounded-full bg-white px-[18px] text-small font-semibold text-black"
          @click="removeItem(selected.key)"
        >
          Remove
        </button>
      </div>

      <div
        v-else-if="selected.state === 'error'"
        class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-black/60 p-6 text-center text-white"
      >
        <AppIcon name="alert-circle-outline" :size="32" />
        <p class="text-[15px]">{{ selected.error }}</p>
        <button
          type="button"
          class="inline-flex h-touch items-center rounded-full bg-white px-[18px] text-[15px] font-semibold text-black"
          @click="retry(selected.key)"
        >
          Try again
        </button>
      </div>

      <button
        v-if="selected.kind === 'video' && canEdit(selected) && selected.video?.problem !== 'too-long'"
        type="button"
        class="absolute top-4 left-4 inline-flex h-9 items-center gap-[7px] rounded-full bg-black/60 px-3.5 text-[14px] font-semibold text-white hover:bg-black/75"
        @click="editing = selected.key"
      >
        <AppIcon name="create-outline" :size="16" />
        Edit video
      </button>

      <template v-if="focusItem">
        <button
          type="button"
          data-focus-done
          class="absolute top-4 left-4 inline-flex h-9 items-center gap-[7px] rounded-full bg-white px-3.5 text-[14px] font-semibold text-black shadow-[0_1px_4px_rgba(0,0,0,.18)]"
          @click="focusing = null"
        >
          <AppIcon name="locate-outline" :size="16" />
          Done
        </button>
        <button
          v-if="focusItem.photo?.focus"
          type="button"
          data-focus-center
          class="absolute top-4 right-4 inline-flex h-9 items-center gap-[7px] rounded-full bg-black/60 px-3.5 text-[14px] font-semibold text-white hover:bg-black/75"
          @click="centerFocus"
        >
          <AppIcon name="refresh-outline" :size="16" />
          Center
        </button>
      </template>

      <div
        v-else-if="selected.kind === 'image' && (canEditPhoto(selected) || canFocus(selected))"
        class="absolute top-4 left-4 flex gap-2"
      >
        <button
          v-if="canEditPhoto(selected)"
          type="button"
          class="inline-flex h-9 items-center gap-[7px] rounded-full bg-black/60 px-3.5 text-[14px] font-semibold text-white hover:bg-black/75"
          @click="editing = selected.key"
        >
          <AppIcon name="options-outline" :size="16" />
          Edit
        </button>
        <button
          v-if="canFocus(selected)"
          type="button"
          data-focus-open
          :aria-pressed="!!selected.photo?.focus"
          class="inline-flex h-9 items-center gap-[7px] rounded-full bg-black/60 px-3.5 text-[14px] font-semibold text-white hover:bg-black/75"
          @click="focusing = selected.key"
        >
          <AppIcon name="locate-outline" :size="16" />
          Focus
        </button>
      </div>

      <button
        v-if="!focusItem"
        type="button"
        aria-label="Remove this file"
        class="absolute top-4 right-4 size-touch"
        :class="overlay"
        @click="removeItem(selected.key)"
      >
        <AppIcon name="trash-outline" :size="20" />
      </button>

      <div v-if="items.length > 1 && !focusItem" class="absolute right-4 bottom-4 flex gap-2">
        <button
          type="button"
          aria-label="Move earlier"
          class="size-touch disabled:opacity-40"
          :class="overlay"
          :disabled="selectedIndex <= 0"
          @click="move(selected.key, -1)"
        >
          <AppIcon name="chevron-back" :size="20" />
        </button>
        <button
          type="button"
          aria-label="Move later"
          class="size-touch disabled:opacity-40"
          :class="overlay"
          :disabled="selectedIndex >= items.length - 1"
          @click="move(selected.key, 1)"
        >
          <AppIcon name="chevron-forward" :size="20" />
        </button>
      </div>

      <div
        v-if="!focusItem"
        class="pointer-events-none absolute bottom-5 left-5 flex flex-wrap items-center gap-2"
        :class="items.length > 1 ? 'right-28' : 'right-5'"
      >
        <span v-if="items.length > 1" class="h-8 px-3 text-small font-semibold" :class="overlay">
          {{ selectedIndex + 1 }} / {{ items.length }}
        </span>
        <span
          v-if="
            selected.kind === 'video' &&
            (selected.state === 'ready' || selected.state === 'uploading') &&
            videoChip(selected)
          "
          class="h-[26px] gap-[5px] px-2.5 text-caption font-semibold"
          :class="overlay"
        >
          <AppIcon v-if="selected.video?.optimized" name="checkmark-circle" :size="13" />
          {{
            selected.state === 'uploading' ? `Uploading ${Math.round(selected.progress * 100)}%` : videoChip(selected)
          }}
        </span>
        <span
          v-if="
            selected.kind === 'image' &&
            selected.state !== 'optimizing' &&
            selected.state !== 'error' &&
            photoChip(selected)
          "
          data-photo-optimized
          class="h-[26px] gap-[5px] px-2.5 text-caption font-semibold"
          :class="overlay"
        >
          <AppIcon name="checkmark-circle" :size="13" />
          {{
            selected.state === 'uploading' ? `Uploading ${Math.round(selected.progress * 100)}%` : photoChip(selected)
          }}
        </span>
      </div>
    </div>

    <div role="list" aria-label="Files in this post" class="flex flex-wrap items-center gap-2">
      <button
        v-for="(item, index) in items"
        :key="item.key"
        type="button"
        role="listitem"
        v-bind="reorder.bind(index)"
        :aria-label="`File ${index + 1}${item.key === selectedKey ? ', selected' : ''}${needsAlt(item) ? ', needs alt text' : ''}`"
        :aria-current="item.key === selectedKey ? 'true' : undefined"
        class="relative block p-0.5"
        :class="[
          variant === 'dock' ? 'rounded-md' : 'rounded-[10px]',
          item.key === selectedKey ? 'shadow-[0_0_0_2px_var(--color-ink)]' : '',
          reorder.over.value === index && reorder.from.value !== index ? 'shadow-[0_0_0_2px_var(--color-accent)]' : '',
          reorder.from.value === index ? 'opacity-40' : '',
        ]"
        @click="selectedKey = item.key"
      >
        <video
          v-if="item.kind === 'video'"
          :src="item.previewUrl"
          muted
          playsinline
          preload="metadata"
          draggable="false"
          class="block size-16 bg-tile object-cover"
          :class="variant === 'dock' ? 'rounded-sm' : 'rounded-lg'"
        />
        <img
          v-else
          :src="item.previewUrl"
          alt=""
          draggable="false"
          class="block size-16 bg-tile object-cover"
          :class="variant === 'dock' ? 'rounded-sm' : 'rounded-lg'"
          :style="photoPosition(item)"
        />
        <span
          v-if="item.kind === 'video' && item.video?.info"
          class="pointer-events-none absolute bottom-2 left-2 flex h-[18px] items-center gap-0.5 rounded-[5px] bg-black/60 px-[5px] text-[10px] font-bold text-white"
        >
          <AppIcon name="videocam-outline" :size="11" />
          {{ formatClock((item.video.edits?.end ?? item.video.info.duration) - (item.video.edits?.start ?? 0)) }}
        </span>
        <span
          v-if="needsAlt(item)"
          aria-hidden="true"
          class="pointer-events-none absolute top-2 left-2 flex h-[18px] items-center rounded-[5px] bg-black/70 px-[5px] text-[10px] font-bold text-white"
          data-alt-missing
        >
          +ALT
        </span>
        <span
          v-if="item.photo?.edits && item.state !== 'error'"
          aria-label="Edited"
          class="pointer-events-none absolute right-2 bottom-2 flex size-[18px] items-center justify-center rounded-[5px] bg-black/60 text-white"
        >
          <AppIcon name="options-outline" :size="11" />
        </span>
        <span
          v-if="item.state === 'checking' || item.state === 'optimizing' || item.state === 'uploading'"
          class="absolute inset-0.5 flex items-center justify-center rounded-lg bg-black/45 text-white"
          :aria-label="
            item.state === 'optimizing' ? 'Optimizing' : item.state === 'uploading' ? 'Uploading' : 'Checking'
          "
        >
          <span class="size-5 rounded-full border-2 border-white/30 border-t-white motion-safe:animate-spin" />
        </span>
        <span
          v-if="item.state === 'error'"
          class="absolute inset-0.5 flex items-center justify-center rounded-lg bg-black/60 text-white"
        >
          <AppIcon name="alert-circle-outline" :size="20" />
        </span>
      </button>

      <template v-if="items.length < limit">
        <input
          ref="input"
          type="file"
          multiple
          :accept="accept.join(',')"
          class="sr-only"
          tabindex="-1"
          aria-hidden="true"
          @change="onPick"
        />
        <button
          type="button"
          aria-label="Add another file"
          class="m-0.5 flex size-16 items-center justify-center border-[1.5px] border-dashed border-edge text-mute hover:border-ink hover:text-ink"
          :class="variant === 'dock' ? 'rounded-sm' : 'rounded-lg'"
          @click="input?.click()"
        >
          <AppIcon name="add" :size="24" />
        </button>
      </template>

      <span class="ml-1 text-caption text-mute">
        {{ items.length }} of {{ limit
        }}{{ videoCount && items.length > 1 ? `, ${videoCount} ${videoCount === 1 ? 'video' : 'videos'}` : '' }}
      </span>
      <FocusPreviews v-if="focusItem" :src="focusItem.previewUrl" :point="focusPoint" size="sm" class="ml-auto" />
    </div>

    <p v-if="items.length > 1 && !focusItem" class="text-caption text-mute">
      <span class="pointer-coarse:hidden">Drag the thumbnails or use the arrows to change the order.</span>
      <span class="hidden pointer-coarse:inline">Press and hold a thumbnail to drag it, or use the arrows.</span>
    </p>

    <div
      v-if="swap"
      class="flex flex-wrap items-center justify-end gap-2 rounded-2xl bg-tile py-3 pr-3 pl-4"
      role="status"
      data-video-swap
    >
      <span class="flex min-w-0 flex-[1_1_200px] flex-col">
        <span class="font-semibold">A post can have one video</span>
        <span class="text-small wrap-anywhere text-mute">Swap yours for {{ swap.file.name }}?</span>
      </span>
      <button type="button" class="h-10 rounded-full px-4 text-small font-semibold hover:bg-line" @click="dropSwap">
        Keep mine
      </button>
      <button
        type="button"
        class="h-10 rounded-full bg-primary px-[18px] text-small font-semibold text-on-primary disabled:opacity-40"
        :disabled="sharing"
        @click="takeSwap"
      >
        Swap
      </button>
    </div>

    <div
      v-else-if="unseen >= 0"
      class="flex flex-wrap items-center justify-end gap-2 rounded-2xl bg-tile py-3 pr-3 pl-4"
      role="status"
      data-mastodon-hint
    >
      <span class="flex min-w-0 flex-[1_1_220px] flex-col">
        <span class="font-semibold">Mastodon only shows the first {{ MASTODON_LIMIT }}</span>
        <span class="text-small text-mute">Your video is number {{ unseen + 1 }}, so people there won’t see it.</span>
      </span>
      <button
        type="button"
        class="h-10 rounded-full bg-primary px-[18px] text-small font-semibold text-on-primary disabled:opacity-40"
        :disabled="sharing"
        @click="moveItem(unseen, MASTODON_LIMIT - 1)"
      >
        Move it to number {{ MASTODON_LIMIT }}
      </button>
    </div>

    <VideoEditor v-if="editorProps" v-bind="editorProps" @close="editing = null" @apply="applyEdits" />
    <PhotoEditor
      v-if="photoProps"
      v-bind="photoProps"
      @close="editing = null"
      @apply="applyPhoto"
      @focus="applyFocus"
    />
  </div>
</template>
