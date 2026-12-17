<script setup lang="ts">
import { computed } from 'vue'
import CollectionCover from '@/components/CollectionCover.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { StarterKitPreview } from '@/types/pixelfed'
import { previewHidden } from '@/utils/starterKits'

const props = withDefaults(
  defineProps<{
    previews: (StarterKitPreview | null)[]
    count: number
    hidden?: boolean
    fill?: boolean
    iconSize?: number
  }>(),
  {
    hidden: false,
    fill: false,
    iconSize: 18,
  },
)

const { settings } = useFeedSettings()
const cells = computed(() => {
  const list = props.previews.slice(0, props.count)
  if (props.fill) {
    while (list.length < props.count) {
      list.push(null)
    }
  }
  return list
})
</script>

<template>
  <span class="flex overflow-hidden" aria-hidden="true" data-kit-strip>
    <span
      v-for="(preview, index) in cells"
      :key="preview?.status_id ?? `empty-${index}`"
      class="relative min-w-0 flex-1 overflow-hidden"
    >
      <CollectionCover
        v-if="preview"
        :thumb="preview"
        :hidden="previewHidden(preview, hidden, settings.blurSensitive)"
        :icon-size="iconSize"
      />
      <span v-else class="absolute inset-0 bg-tile" />
    </span>
  </span>
</template>
