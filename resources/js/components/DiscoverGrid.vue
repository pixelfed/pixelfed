<script setup lang="ts">
import { computed } from 'vue'
import DiscoverTile from '@/components/DiscoverTile.vue'
import type { DiscoverHideKind, DiscoverLayout, Status } from '@/types/pixelfed'
import { masonryAspect } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    statuses: Status[]
    layout: DiscoverLayout
    compact?: boolean
    canHide?: boolean
    dismissed?: Record<string, DiscoverHideKind>
  }>(),
  {
    compact: false,
    canHide: true,
    dismissed: () => ({}),
  },
)

const emit = defineEmits<{
  hide: [status: Status, kind: DiscoverHideKind]
  undo: [status: Status, kind: DiscoverHideKind]
  copy: [status: Status]
}>()

const BLOCK = 12
const BIG = [0, 7]

const columns = computed(() => (props.compact ? 2 : 4))

const stacks = computed(() => {
  const out: { status: Status; aspect: number }[][] = Array.from({ length: columns.value }, () => [])
  const heights = out.map(() => 0)
  for (const status of props.statuses) {
    const aspect = masonryAspect(status.media_attachments?.[0])
    const target = heights.indexOf(Math.min(...heights))
    out[target].push({ status, aspect })
    heights[target] += 1 / aspect
  }
  return out
})

function big(index: number): boolean {
  return BIG.includes(index % BLOCK)
}
</script>

<template>
  <div
    v-if="layout === 'grid'"
    class="grid grid-flow-row-dense grid-cols-3"
    :class="compact ? 'gap-0.5' : 'gap-1'"
    data-discover-grid="grid"
  >
    <div
      v-for="(status, index) in statuses"
      :key="status.id"
      class="relative aspect-square overflow-hidden"
      :class="[big(index) ? 'col-span-2 row-span-2' : '', compact ? '' : 'rounded-[4px]']"
      :data-big="big(index) ? '' : undefined"
    >
      <DiscoverTile
        :status="status"
        :siblings="statuses"
        :compact="compact"
        :can-hide="canHide"
        :dismissed="dismissed[status.id] ?? null"
        @hide="(kind) => emit('hide', status, kind)"
        @undo="(kind) => emit('undo', status, kind)"
        @copy="emit('copy', status)"
      />
    </div>
  </div>

  <div
    v-else
    class="grid items-start"
    :class="compact ? 'gap-1.5' : 'gap-2.5'"
    :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
    data-discover-grid="masonry"
  >
    <div v-for="(stack, column) in stacks" :key="column" class="flex flex-col" :class="compact ? 'gap-1.5' : 'gap-2.5'">
      <div
        v-for="entry in stack"
        :key="entry.status.id"
        class="relative overflow-hidden rounded-[10px]"
        :style="{ aspectRatio: String(entry.aspect) }"
      >
        <DiscoverTile
          :status="entry.status"
          :siblings="statuses"
          :compact="compact"
          :can-hide="canHide"
          :dismissed="dismissed[entry.status.id] ?? null"
          @hide="(kind) => emit('hide', entry.status, kind)"
          @undo="(kind) => emit('undo', entry.status, kind)"
          @copy="emit('copy', entry.status)"
        />
      </div>
    </div>
  </div>
</template>
