<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import { useCircleDialogs } from '@/composables/useCircles'
import type { Circle } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

withDefaults(
  defineProps<{
    circles: Circle[]
    loading?: boolean
    legend?: string
  }>(),
  {
    loading: false,
    legend: 'Circle',
  },
)

const model = defineModel<Circle | null>({ required: true })
const { openEditor } = useCircleDialogs()

function create() {
  openEditor(null, (circle) => {
    model.value = circle
  })
}
</script>

<template>
  <fieldset class="flex flex-col gap-2 pb-3" data-circle-picker>
    <legend class="mb-2 text-small font-semibold text-mute">{{ legend }}</legend>
    <div v-if="loading" role="status" aria-label="Loading circles" class="flex gap-1.5">
      <span
        v-for="width in [120, 104, 92]"
        :key="width"
        aria-hidden="true"
        class="h-9 animate-pulse rounded-full bg-tile motion-reduce:animate-none"
        :style="{ width: `${width}px` }"
      />
    </div>
    <div v-else class="flex flex-wrap gap-1.5">
      <button
        v-for="circle in circles"
        :key="circle.id"
        type="button"
        :aria-pressed="model?.id === circle.id"
        class="inline-flex h-9 max-w-full items-center rounded-full px-3.5 text-small font-semibold"
        :class="model?.id === circle.id ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-hover'"
        @click="model = circle"
      >
        <span class="truncate">{{ circle.name }}</span>
        <span class="shrink-0" :class="model?.id === circle.id ? 'opacity-75' : 'text-mute'">
          &nbsp;· {{ formatCount(circle.members_count) }}
        </span>
      </button>
      <button
        type="button"
        class="inline-flex h-9 items-center gap-1.5 rounded-full border border-dashed border-edge px-3.5 text-small font-semibold hover:bg-tile"
        @click="create"
      >
        <AppIcon name="add" :size="16" />
        New circle
      </button>
    </div>
    <p v-if="!loading && !circles.length" class="text-caption text-mute">
      You haven't made a circle yet. Make one to share with just those people.
    </p>
  </fieldset>
</template>
