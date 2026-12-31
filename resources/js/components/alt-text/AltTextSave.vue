<script setup lang="ts">
import type { AltTextQueue } from '@/composables/useAltText'
import type { AltTextPhoto } from '@/types/altText'

defineProps<{ photo: AltTextPhoto; queue: AltTextQueue }>()
</script>

<template>
  <button
    type="button"
    class="min-h-touch shrink-0 rounded-full px-[22px] font-semibold"
    :class="queue.canSave(photo) || queue.saving[photo.id] ? 'bg-primary text-on-primary' : 'bg-screen text-ink-soft'"
    :disabled="!queue.canSave(photo)"
    :aria-busy="queue.saving[photo.id] || undefined"
    :data-alt-save="photo.id"
  >
    <slot />
  </button>
</template>
