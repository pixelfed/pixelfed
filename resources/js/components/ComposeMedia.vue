<script setup lang="ts">
import { ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { useCompose } from '@/composables/useCompose'

withDefaults(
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
const { items, selected, selectedIndex, selectedKey, removeItem, retry } = useCompose()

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
      class="relative overflow-hidden bg-screen"
      :class="variant === 'dock' ? 'aspect-[4/5] rounded-tile' : 'aspect-square rounded-xl'"
    >
      <video
        v-if="selected.kind === 'video'"
        :key="selected.key"
        :src="selected.previewUrl"
        controls
        playsinline
        muted
        class="absolute inset-0 size-full object-contain"
      />
      <img v-else :src="selected.previewUrl" :alt="selected.alt" class="absolute inset-0 size-full object-cover" />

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
        v-if="selected.state === 'error'"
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
        type="button"
        aria-label="Remove this file"
        class="absolute top-4 right-4 size-touch"
        :class="overlay"
        @click="removeItem(selected.key)"
      >
        <AppIcon name="trash-outline" :size="20" />
      </button>

      <span v-if="items.length > 1" class="absolute bottom-5 left-5 h-8 px-3 text-small font-semibold" :class="overlay">
        {{ selectedIndex + 1 }} / {{ items.length }}
      </span>
    </div>

    <div role="list" aria-label="Files in this post" class="flex flex-wrap items-center gap-2">
      <button
        v-for="(item, index) in items"
        :key="item.key"
        type="button"
        role="listitem"
        :aria-label="`File ${index + 1}${item.key === selectedKey ? ', selected' : ''}`"
        :aria-current="item.key === selectedKey ? 'true' : undefined"
        class="relative block p-0.5"
        :class="[
          variant === 'dock' ? 'rounded-md' : 'rounded-[10px]',
          item.key === selectedKey ? 'shadow-[0_0_0_2px_var(--color-ink)]' : '',
        ]"
        @click="selectedKey = item.key"
      >
        <video
          v-if="item.kind === 'video'"
          :src="item.previewUrl"
          muted
          playsinline
          preload="metadata"
          class="block size-16 bg-tile object-cover"
          :class="variant === 'dock' ? 'rounded-sm' : 'rounded-lg'"
        />
        <img
          v-else
          :src="item.previewUrl"
          alt=""
          class="block size-16 bg-tile object-cover"
          :class="variant === 'dock' ? 'rounded-sm' : 'rounded-lg'"
        />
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

      <span class="ml-1 text-caption text-mute">{{ items.length }} of {{ limit }}</span>
    </div>
  </div>
</template>
