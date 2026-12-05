<script setup lang="ts">
import { computed, ref, useSlots } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { MediaListEditor } from '@/composables/usePostEditor'

const props = withDefaults(
  defineProps<{
    editor: MediaListEditor
    minimum?: number
  }>(),
  {
    minimum: 1,
  },
)

const slots = useSlots()

const { media, removed, selected, selectedId, selectedIndex, move, moveTo, remove, restore } = props.editor

const dragFrom = ref<number | null>(null)
const dragOver = ref<number | null>(null)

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
      <img
        v-else
        :key="selected.id"
        :src="selected.url"
        :alt="selected.description"
        class="absolute inset-0 size-full object-contain"
      />

      <button
        v-if="media.length > minimum"
        type="button"
        :aria-label="`Remove this ${kindLabel}`"
        class="absolute top-4 right-4 size-touch"
        :class="overlay"
        @click="remove(selected.id)"
      >
        <AppIcon name="trash-outline" :size="20" />
      </button>

      <template v-if="media.length > 1">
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

    <div v-if="listed || slots.default" class="flex flex-wrap items-center gap-2">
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
          <img :src="item.previewUrl" alt="" draggable="false" class="block size-16 rounded-lg bg-tile object-cover" />
          <span
            v-if="item.kind === 'video'"
            class="absolute top-1.5 right-1.5 flex size-5 items-center justify-center rounded-full bg-black/60 text-white"
          >
            <AppIcon name="play" :size="10" />
          </span>
          <span
            v-if="item.description.trim()"
            class="absolute bottom-1.5 left-1.5 rounded bg-black/60 px-1 text-[10px] leading-4 font-semibold text-white"
          >
            ALT
          </span>
        </button>
      </div>
      <slot />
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
