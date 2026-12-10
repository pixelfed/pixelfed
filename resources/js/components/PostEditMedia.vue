<script setup lang="ts">
import { computed, ref, useSlots, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FocusPreviews from '@/components/FocusPreviews.vue'
import FocusStage from '@/components/FocusStage.vue'
import { useAltRequired } from '@/composables/useAltRequired'
import type { EditableMedia, MediaListEditor } from '@/composables/usePostEditor'
import { fromPoint, pointPosition, toPoint, type FocusPoint } from '@/lib/focus'

const props = withDefaults(
  defineProps<{
    editor: MediaListEditor
    minimum?: number
    focusable?: boolean
  }>(),
  {
    minimum: 1,
    focusable: false,
  },
)

const slots = useSlots()

const { media, removed, selected, selectedId, selectedIndex, move, moveTo, remove, restore } = props.editor
const altRequired = useAltRequired()

const dragFrom = ref<number | null>(null)
const dragOver = ref<number | null>(null)
const focusing = ref<string | null>(null)

const focusItem = computed(() =>
  props.focusable && selected.value?.kind === 'image' && selected.value.id === focusing.value ? selected.value : null,
)
const focusPoint = computed(() => toPoint(focusItem.value?.focus))

watch(selectedId, () => {
  focusing.value = null
})

function moveFocus(point: FocusPoint) {
  if (focusItem.value) {
    focusItem.value.focus = fromPoint(point)
  }
}

function thumbPosition(item: EditableMedia): { objectPosition: string } | undefined {
  const position = props.focusable && item.kind === 'image' ? pointPosition(toPoint(item.focus)) : undefined
  return position ? { objectPosition: position } : undefined
}

const kindLabel = computed(() => (selected.value?.kind === 'video' ? 'video' : 'photo'))
const removedLabel = computed(() => {
  const count = removed.value.length
  const kinds = new Set(removed.value.map((entry) => entry.item.kind))
  const noun = kinds.size > 1 ? 'file' : kinds.has('video') ? 'video' : 'photo'
  return `${count} ${noun}${count === 1 ? '' : 's'} will be deleted when you save.`
})

const listed = computed(() => media.value.length > 1 || (!!slots.default && media.value.length > 0))

function onDragStart(event: DragEvent, index: number) {
  dragFrom.value = index
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', media.value[index]?.id ?? '')
  }
}

function onDrop(index: number) {
  if (dragFrom.value !== null) {
    moveTo(dragFrom.value, index)
  }
  onDragEnd()
}

function onDragEnd() {
  dragFrom.value = null
  dragOver.value = null
}

const overlay = 'flex items-center justify-center rounded-full bg-black/60 text-white disabled:opacity-40'
</script>

<template>
  <div class="flex min-w-0 flex-col gap-3">
    <div
      v-if="selected"
      class="relative aspect-square overflow-hidden rounded-xl"
      :class="selected.kind === 'video' ? 'bg-black' : 'bg-screen'"
    >
      <video
        v-if="selected.kind === 'video'"
        :key="selected.id"
        :src="selected.url"
        :poster="selected.previewUrl"
        controls
        playsinline
        muted
        class="absolute inset-0 size-full object-contain"
      />
      <FocusStage
        v-else-if="focusItem"
        :key="`focus-${selected.id}`"
        :src="focusItem.url"
        :alt="focusItem.description"
        :frame="1"
        :model-value="focusPoint"
        @update:model-value="moveFocus"
      />
      <img
        v-else
        :key="selected.id"
        :src="selected.url"
        :alt="selected.description"
        class="absolute inset-0 size-full object-contain"
      />

      <div
        v-if="selected.optimizing"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2.5 bg-black/55 p-6 text-center text-white"
        role="status"
      >
        <span class="size-8 rounded-full border-2 border-white/30 border-t-white motion-safe:animate-spin" />
        <span class="text-[15px] font-bold">Optimizing</span>
      </div>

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
          v-if="focusItem.focus"
          type="button"
          data-focus-center
          class="absolute top-4 right-4 inline-flex h-9 items-center gap-[7px] rounded-full bg-black/60 px-3.5 text-[14px] font-semibold text-white hover:bg-black/75"
          @click="focusItem.focus = null"
        >
          <AppIcon name="refresh-outline" :size="16" />
          Center
        </button>
      </template>
      <button
        v-else-if="focusable && selected.kind === 'image'"
        type="button"
        data-focus-open
        :aria-pressed="!!selected.focus"
        class="absolute top-4 left-4 inline-flex h-9 items-center gap-[7px] rounded-full bg-black/60 px-3.5 text-[14px] font-semibold text-white hover:bg-black/75"
        @click="focusing = selected.id"
      >
        <AppIcon name="locate-outline" :size="16" />
        Focus
      </button>

      <button
        v-if="media.length > minimum && !focusItem"
        type="button"
        :aria-label="`Remove this ${kindLabel}`"
        class="absolute top-4 right-4 size-touch"
        :class="overlay"
        @click="remove(selected.id)"
      >
        <AppIcon name="trash-outline" :size="20" />
      </button>

      <template v-if="media.length > 1 && !focusItem">
        <span class="absolute bottom-4 left-4 h-8 px-3 text-small font-semibold" :class="overlay">
          {{ selectedIndex + 1 }} / {{ media.length }}
        </span>
        <div class="absolute right-4 bottom-4 flex gap-2">
          <button
            type="button"
            aria-label="Move earlier"
            class="size-touch"
            :class="overlay"
            :disabled="selectedIndex <= 0"
            @click="move(selected.id, -1)"
          >
            <AppIcon name="chevron-back" :size="20" />
          </button>
          <button
            type="button"
            aria-label="Move later"
            class="size-touch"
            :class="overlay"
            :disabled="selectedIndex >= media.length - 1"
            @click="move(selected.id, 1)"
          >
            <AppIcon name="chevron-forward" :size="20" />
          </button>
        </div>
      </template>
    </div>

    <div v-if="listed || slots.default || focusItem" class="flex flex-wrap items-center gap-2">
      <div v-if="listed" role="list" aria-label="Media in this post" class="flex flex-wrap items-center gap-2">
        <button
          v-for="(item, index) in media"
          :key="item.id"
          type="button"
          role="listitem"
          draggable="true"
          :aria-label="`${item.kind === 'video' ? 'Video' : 'Photo'} ${index + 1}${item.id === selectedId ? ', selected' : ''}`"
          :aria-current="item.id === selectedId ? 'true' : undefined"
          class="relative block rounded-[10px] p-0.5"
          :class="[
            item.id === selectedId ? 'shadow-[0_0_0_2px_var(--color-ink)]' : '',
            dragOver === index && dragFrom !== index ? 'shadow-[0_0_0_2px_var(--color-accent)]' : '',
            dragFrom === index ? 'opacity-40' : '',
          ]"
          @click="selectedId = item.id"
          @dragstart="onDragStart($event, index)"
          @dragenter.prevent="dragOver = index"
          @dragover.prevent
          @drop.prevent="onDrop(index)"
          @dragend="onDragEnd"
        >
          <img
            :src="thumbPosition(item) ? item.url : item.previewUrl"
            alt=""
            draggable="false"
            class="block size-16 rounded-lg bg-tile object-cover"
            :style="thumbPosition(item)"
          />
          <span
            v-if="item.kind === 'video'"
            class="absolute top-1.5 right-1.5 flex size-5 items-center justify-center rounded-full bg-black/60 text-white"
          >
            <AppIcon name="play" :size="10" />
          </span>
          <span
            v-if="item.optimizing"
            class="absolute inset-0.5 flex items-center justify-center rounded-lg bg-black/45 text-white"
            aria-label="Optimizing"
          >
            <span class="size-5 rounded-full border-2 border-white/30 border-t-white motion-safe:animate-spin" />
          </span>
          <span
            v-if="item.description.trim()"
            class="absolute bottom-1.5 left-1.5 rounded bg-black/60 px-1 text-[10px] leading-4 font-semibold text-white"
          >
            ALT
          </span>
          <span
            v-else-if="altRequired && item.kind === 'image'"
            class="absolute bottom-1.5 left-1.5 rounded bg-black/70 px-1 text-[10px] leading-4 font-bold text-white"
            data-alt-missing
          >
            +ALT
          </span>
        </button>
      </div>
      <slot />
      <FocusPreviews v-if="focusItem" :src="focusItem.url" :point="focusPoint" size="sm" class="ml-auto" />
    </div>

    <p v-if="removed.length > 0" class="flex flex-wrap items-center gap-x-3 text-small text-mute" role="status">
      {{ removedLabel }}
      <button type="button" class="min-h-touch font-semibold text-accent" @click="restore">Undo</button>
    </p>
    <p v-else-if="media.length > 1" class="text-caption text-mute">
      <span class="pointer-coarse:hidden">Drag the thumbnails or use the arrows to change the order.</span>
      <span class="hidden pointer-coarse:inline">Use the arrows to change the order.</span>
    </p>
  </div>
</template>
