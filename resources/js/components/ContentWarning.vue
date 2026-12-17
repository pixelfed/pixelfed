<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { Status } from '@/types/pixelfed'
import { contentWarning } from '@/utils/statuses'

const props = defineProps<{
  status: Status
}>()

const shown = defineModel<boolean>('shown', { default: false })

const warning = computed(() => contentWarning(props.status))
</script>

<template>
  <slot v-if="!warning" />

  <div v-else-if="!shown" class="flex items-center gap-2.5 rounded-xl bg-tile py-2.5 pr-1.5 pl-3">
    <span class="shrink-0 text-mute">
      <AppIcon name="warning-outline" :size="18" />
    </span>
    <span class="flex min-w-0 flex-1 flex-col">
      <span class="text-caption text-mute">Content warning</span>
      <span class="leading-[1.35] font-semibold break-words">
        <EmojiText :text="warning" :emojis="status.emojis" />
      </span>
    </span>
    <button
      type="button"
      :aria-expanded="false"
      class="min-h-9 shrink-0 rounded-full bg-bg px-3.5 text-small font-semibold hover:bg-hover"
      @click="shown = true"
    >
      Show
    </button>
  </div>

  <template v-else>
    <span class="flex items-center gap-1.5 text-caption text-mute">
      <AppIcon name="warning-outline" :size="13" />
      <span class="min-w-0 break-words"><EmojiText :text="warning" :emojis="status.emojis" /></span>
      <button type="button" :aria-expanded="true" class="shrink-0 font-semibold text-ink-soft" @click="shown = false">
        Hide
      </button>
    </span>
    <slot />
  </template>
</template>
