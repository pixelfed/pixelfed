<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import { useCircleDialogs } from '@/composables/useCircles'
import type { Account, StatusCircle } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    circle: StatusCircle
    owner: Account
    variant?: 'caps' | 'inline'
    separator?: boolean
  }>(),
  {
    variant: 'caps',
    separator: true,
  },
)

const { openSheet } = useCircleDialogs()

function open(event: MouseEvent) {
  event.preventDefault()
  event.stopPropagation()
  openSheet({ id: props.circle.id, name: props.circle.name, owner: props.owner })
}
</script>

<template>
  <span class="inline-flex min-w-0 items-center gap-1.5">
    <span v-if="separator" aria-hidden="true">·</span>
    <button
      type="button"
      class="inline-flex min-w-0 items-center gap-1 [text-transform:inherit] underline decoration-dotted underline-offset-[3px] hover:text-ink"
      :aria-label="`Shared with the circle ${circle.name}${circle.audience === 'everyone' ? ', anyone here can see it' : ''}`"
      data-circle-label
      :data-audience="circle.audience"
      @click="open"
    >
      <AppIcon name="people-circle-outline" :size="variant === 'caps' ? 12 : 13" class="shrink-0" />
      <span class="max-w-40 truncate">{{ circle.name }}</span>
    </button>
  </span>
</template>
