<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCompose, useComposeModal } from '@/composables/useCompose'
import {
  describeDrop,
  dropDrag,
  dropPending,
  onePhotoChoice,
  resolveDrop,
  summarizeTypes,
  unpostable,
  type DropChoice,
  type DropRoute,
  type DropSummary,
} from '@/composables/useFileDrop'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { STORY_PHOTO_TYPES, useStoryComposerState } from '@/composables/useStoryComposer'
import { useToast } from '@/composables/useToast'
import { uploadableTypes } from '@/lib/videoTools'
import { isTyping } from '@/utils/keyboard'
import { pastedImages } from '@/utils/paste'

const IDLE_MS = 1500

const { config, limits } = useSiteConfig()
const { items, draft, addFiles, reset } = useCompose()
const composer = useComposeModal()
const stories = useStoryComposerState()
const toast = useToast()

const list = ref<HTMLElement | null>(null)
const active = ref(0)
const thumb = shallowRef<{ url: string; kind: 'image' | 'video' } | null>(null)

let depth = 0
let internal = false
let dragKey = ''
let idle: ReturnType<typeof setTimeout> | undefined

const pending = computed(() => dropPending.value)
const veil = computed(() => (dropDrag.value?.kind === 'page' ? dropDrag.value.summary : null))
const veilBlocked = computed(() => (veil.value ? unpostable(veil.value) : false))
const veilCount = computed(() =>
  veil.value ? veil.value.photos + veil.value.videos + veil.value.other + veil.value.unknown : 0,
)
const summary = computed(() =>
  pending.value ? describeDrop(summarizeTypes(pending.value.files.map((file) => file.type))) : '',
)
const extra = computed(() => Math.max(0, (pending.value?.files.length ?? 0) - 1))

function postDetail(postable: number, total: number, limit: number): string {
  if (postable > limit) {
    return `The first ${limit} of ${postable}. Posts hold up to ${limit}.`
  }
  if (postable < total) {
    return `${postable} of ${total}. The rest can't be posted.`
  }
  return total > 1 ? `All ${total}` : 'On your profile'
}

function postChoices(files: File[]): DropChoice[] {
  const accept = uploadableTypes(limits.value.mimeTypes)
  const postable = files.filter((file) => accept.includes(file.type)).length
  const limit = limits.value.albumLimit
  const used = items.value.length
  const none = postable === 0
  const add = () => {
    addFiles(files, limit, limits.value.mimeTypes, limits.value.maxUploadBytes, limits.value.videoLimit)
    composer.open()
  }

  if (used === 0 && !draft.caption.trim() && !draft.quote) {
    return [
      {
        key: 'post',
        icon: 'add-circle-outline',
        label: 'Start a new post',
        detail: none ? 'Posts take photos and videos' : postDetail(postable, files.length, limit),
        blocked: none,
        take: add,
      },
    ]
  }

  const room = Math.max(0, limit - used)
  return [
    {
      key: 'draft',
      icon: 'create-outline',
      label: 'Add to your draft post',
      detail: none
        ? 'Posts take photos and videos'
        : room === 0
          ? `Your draft already has ${limit}`
          : `${used + Math.min(room, postable)} of ${limit} used`,
      blocked: none || room === 0,
      take: add,
    },
    {
      key: 'fresh',
      icon: 'add-circle-outline',
      label: 'Start over with these',
      detail: none ? 'Posts take photos and videos' : 'Discards your draft',
      blocked: none,
      take: () => {
        reset()
        add()
      },
    },
  ]
}

function storyChoices(files: File[]): DropChoice[] {
  if (config.value?.features?.stories !== true) {
    return []
  }
  const choice = onePhotoChoice(files, STORY_PHOTO_TYPES, 'Stories', 'JPEG, PNG or WebP')
  return [
    {
      key: 'story',
      icon: 'add-outline',
      story: true,
      label: 'Add to your story',
      detail: choice.blocked ? choice.detail : 'For 24 hours',
      blocked: choice.blocked,
      take: () => {
        if (choice.file) {
          stories.openWithFile(choice.file)
        }
      },
    },
  ]
}

function deliver(files: File[]) {
  const route = resolveDrop()
  if (route.kind === 'off') {
    return
  }
  if (route.kind === 'owner') {
    route.take(files)
    return
  }
  const choices = [...route.choices(files), ...postChoices(files), ...storyChoices(files)]
  const open = choices.filter((choice) => !choice.blocked)
  if (open.length === 0) {
    toast.show({
      message: files.length === 1 ? "This file can't be posted here." : "These files can't be posted here.",
      icon: 'alert-circle-outline',
    })
    return
  }
  if (open.length === 1) {
    open[0].take()
    return
  }
  dropPending.value = { files, choices }
}

function setDrag(kind: 'owner' | 'page' | null, value: DropSummary | null) {
  const key = kind && value ? `${kind}:${value.photos}:${value.videos}:${value.other}:${value.unknown}` : ''
  if (key === dragKey) {
    return
  }
  dragKey = key
  dropDrag.value = kind && value ? { kind, summary: value } : null
}

function stop() {
  depth = 0
  clearTimeout(idle)
  setDrag(null, null)
}

function carriesFiles(event: DragEvent): boolean {
  return !internal && Array.from(event.dataTransfer?.types ?? []).includes('Files')
}

function track(event: DragEvent): DropRoute {
  clearTimeout(idle)
  idle = setTimeout(stop, IDLE_MS)
  const route = dropPending.value ? ({ kind: 'off' } as const) : resolveDrop()
  if (route.kind === 'off') {
    setDrag(null, null)
    return route
  }
  const types = Array.from(event.dataTransfer?.items ?? [])
    .filter((item) => item.kind === 'file')
    .map((item) => item.type)
  setDrag(route.kind, summarizeTypes(types))
  return route
}

function onDragStart() {
  internal = true
}

function onDragEnd() {
  internal = false
  stop()
}

function onDragEnter(event: DragEvent) {
  if (!carriesFiles(event)) {
    return
  }
  depth += 1
  track(event)
}

function onDragLeave(event: DragEvent) {
  if (!carriesFiles(event)) {
    return
  }
  depth = Math.max(0, depth - 1)
  if (depth === 0) {
    stop()
  }
}

function onDragOver(event: DragEvent) {
  if (!carriesFiles(event)) {
    return
  }
  const route = track(event)
  if (event.defaultPrevented) {
    return
  }
  event.preventDefault()
  if (event.dataTransfer) {
    const blocked = route.kind === 'off' || (dropDrag.value ? unpostable(dropDrag.value.summary) : false)
    event.dataTransfer.dropEffect = blocked ? 'none' : 'copy'
  }
}

function onDrop(event: DragEvent) {
  if (!carriesFiles(event)) {
    internal = false
    return
  }
  stop()
  if (event.defaultPrevented) {
    return
  }
  event.preventDefault()
  const files = Array.from(event.dataTransfer?.files ?? [])
  if (files.length > 0 && !dropPending.value) {
    deliver(files)
  }
}

function onPaste(event: ClipboardEvent) {
  if (event.defaultPrevented || dropPending.value || isTyping(event.target) || isTyping(document.activeElement)) {
    return
  }
  const files = pastedImages(event)
  if (files.length === 0 || resolveDrop().kind === 'off') {
    return
  }
  event.preventDefault()
  deliver(files)
}

function enabled(): HTMLButtonElement[] {
  return Array.from(list.value?.querySelectorAll<HTMLButtonElement>('button:not(:disabled)') ?? [])
}

function move(step: number) {
  const buttons = enabled()
  if (buttons.length === 0) {
    return
  }
  const index = buttons.indexOf(document.activeElement as HTMLButtonElement)
  const next = buttons[(index + step + buttons.length) % buttons.length]
  next.focus()
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'ArrowDown') {
    event.preventDefault()
    move(1)
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    move(-1)
  }
}

function pick(choice: DropChoice) {
  if (choice.blocked) {
    return
  }
  dropPending.value = null
  void nextTick(() => choice.take())
}

function cancel() {
  dropPending.value = null
}

function clearThumb() {
  if (thumb.value) {
    URL.revokeObjectURL(thumb.value.url)
  }
  thumb.value = null
}

watch(dropPending, async (value) => {
  clearThumb()
  if (!value) {
    return
  }
  const first = value.files[0]
  if (first?.type.startsWith('image/') || first?.type.startsWith('video/')) {
    thumb.value = { url: URL.createObjectURL(first), kind: first.type.startsWith('video/') ? 'video' : 'image' }
  }
  active.value = Math.max(
    0,
    value.choices.findIndex((choice) => !choice.blocked),
  )
  await nextTick()
  enabled()[0]?.focus()
})

onMounted(() => {
  window.addEventListener('dragstart', onDragStart)
  window.addEventListener('dragend', onDragEnd)
  window.addEventListener('dragenter', onDragEnter)
  window.addEventListener('dragleave', onDragLeave)
  window.addEventListener('dragover', onDragOver)
  window.addEventListener('drop', onDrop)
  window.addEventListener('paste', onPaste)
})

onBeforeUnmount(() => {
  window.removeEventListener('dragstart', onDragStart)
  window.removeEventListener('dragend', onDragEnd)
  window.removeEventListener('dragenter', onDragEnter)
  window.removeEventListener('dragleave', onDragLeave)
  window.removeEventListener('dragover', onDragOver)
  window.removeEventListener('drop', onDrop)
  window.removeEventListener('paste', onPaste)
  stop()
  clearThumb()
  dropPending.value = null
})
</script>

<template>
  <Teleport to="body">
    <div
      v-if="veil"
      class="pointer-events-none fixed inset-0 z-[70] flex items-center justify-center bg-bg/80 text-ink backdrop-blur-[2px]"
      aria-hidden="true"
      data-drop-veil
    >
      <div
        class="absolute inset-3.5 rounded-[14px] border-2 border-dashed"
        :class="veilBlocked ? 'border-edge' : 'border-accent'"
      />
      <div class="flex flex-col items-center gap-2 px-6 text-center">
        <span
          class="flex size-14 items-center justify-center rounded-[17px]"
          :class="veilBlocked ? 'bg-tile text-mute' : 'bg-accent text-on-accent'"
        >
          <AppIcon :name="veilBlocked ? 'document-text-outline' : 'images-outline'" :size="28" />
        </span>
        <p class="text-[19px] font-semibold">
          {{
            veilBlocked
              ? veilCount === 1
                ? "This file can't be posted"
                : "These files can't be posted"
              : 'Drop anywhere'
          }}
        </p>
        <p class="text-[14px] text-ink-soft">{{ veilBlocked ? 'Use photos or videos.' : describeDrop(veil) }}</p>
      </div>
    </div>
  </Teleport>

  <ModalShell v-if="pending" label="Where should this go?" padding="p-4" panel="w-full max-w-[360px]" @close="cancel">
    <div class="flex w-full flex-col gap-3 rounded-[22px] bg-surface p-[18px]" data-drop-chooser @keydown="onKeydown">
      <div class="flex items-center gap-3">
        <span class="relative size-[52px] shrink-0">
          <img
            v-if="thumb?.kind === 'image'"
            :src="thumb.url"
            alt=""
            class="size-full rounded-xl bg-tile object-cover"
          />
          <video
            v-else-if="thumb?.kind === 'video'"
            :src="thumb.url"
            muted
            playsinline
            preload="metadata"
            class="size-full rounded-xl bg-tile object-cover"
          />
          <span v-else class="flex size-full items-center justify-center rounded-xl bg-tile text-mute">
            <AppIcon name="images-outline" :size="24" />
          </span>
          <span
            v-if="extra"
            class="absolute -right-1.5 -bottom-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-semibold text-on-primary ring-2 ring-surface"
          >
            +{{ extra }}
          </span>
        </span>
        <span class="flex min-w-0 flex-col gap-0.5">
          <h2 class="text-[16px] font-semibold">Where should this go?</h2>
          <span class="text-caption text-mute">{{ summary }}</span>
        </span>
      </div>

      <div ref="list" class="flex flex-col gap-1">
        <button
          v-for="(choice, index) in pending.choices"
          :key="choice.key"
          type="button"
          :disabled="choice.blocked"
          class="group flex min-h-14 items-center gap-3 rounded-[14px] px-3 py-2 text-left outline-none disabled:cursor-default"
          :class="
            index === active && !choice.blocked
              ? 'bg-accent/10 shadow-[inset_0_0_0_1.5px_var(--color-accent)]'
              : 'enabled:hover:bg-hover'
          "
          :data-drop-choice="choice.key"
          @focus="active = index"
          @mouseenter="!choice.blocked && (active = index)"
          @click="pick(choice)"
        >
          <span
            class="flex size-9 shrink-0 items-center justify-center"
            :class="[
              choice.story ? 'rounded-full shadow-[inset_0_0_0_2px_currentColor]' : 'rounded-[11px]',
              choice.blocked
                ? 'bg-tile text-off'
                : choice.story
                  ? 'text-accent'
                  : index === active
                    ? 'bg-accent text-on-accent'
                    : 'bg-tile text-ink',
            ]"
          >
            <AppIcon :name="choice.icon" :size="20" />
          </span>
          <span class="flex min-w-0 flex-col">
            <span class="text-[15px] font-semibold" :class="choice.blocked ? 'text-mute' : ''">{{ choice.label }}</span>
            <span class="text-[13px]" :class="index === active && !choice.blocked ? 'text-ink-soft' : 'text-mute'">
              {{ choice.detail }}
            </span>
          </span>
        </button>
      </div>

      <button
        type="button"
        class="h-9 self-center px-3 text-[14px] font-semibold text-mute hover:text-ink"
        @click="cancel"
      >
        Cancel
      </button>
    </div>
  </ModalShell>
</template>
