<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    remaining: number
    busy?: boolean
    busyCount?: number
    done?: boolean
    grow?: boolean
    onTile?: boolean
  }>(),
  {
    busy: false,
    busyCount: 0,
    done: false,
    grow: false,
    onTile: false,
  },
)

const emit = defineEmits<{
  follow: []
}>()

const tone = computed(() => {
  if (props.busy) {
    return props.onTile ? 'bg-surface text-ink-soft' : 'bg-tile text-ink-soft'
  }
  if (props.done) {
    return props.onTile ? 'border-[1.5px] border-line bg-surface' : 'border-[1.5px] border-line'
  }
  return 'bg-primary text-on-primary'
})
</script>

<template>
  <button
    type="button"
    data-follow-all
    class="inline-flex h-11 min-w-0 items-center justify-center gap-2 rounded-full px-[22px] text-[15px] font-semibold"
    :class="[tone, grow ? 'flex-1' : 'shrink-0']"
    :aria-disabled="busy || done"
    @click="!busy && !done && emit('follow')"
  >
    <span v-if="busy" class="truncate" role="status">Following {{ pluralize(busyCount, 'account', 'accounts') }}…</span>
    <template v-else-if="done">
      <AppIcon name="checkmark" :size="18" />
      Following all
    </template>
    <template v-else>
      <AppIcon name="person-add-outline" :size="18" />
      Follow all ({{ remaining }})
    </template>
  </button>
</template>
