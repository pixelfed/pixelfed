<script setup lang="ts">
import { computed } from 'vue'
import CircleAvatars from '@/components/CircleAvatars.vue'
import { useCircleList, useCircleRefresh } from '@/composables/useCircles'
import type { Account } from '@/types/pixelfed'
import { ownerName, peopleLabel } from '@/utils/circles'

const props = defineProps<{
  id: string
  name: string
  owner: Account | null
}>()

const { circles } = useCircleList()
useCircleRefresh(() => props.id)

const circle = computed(() => circles.value.find((item) => item.id === props.id) ?? null)
const avatars = computed(() => circle.value?.avatars ?? (props.owner?.avatar ? [props.owner.avatar] : []))
const byline = computed(() => {
  const who = props.owner ? `${ownerName({ owner: props.owner })}'s circle` : 'Your circle'
  return circle.value ? `${who} · ${peopleLabel(circle.value.members_count)}` : who
})
</script>

<template>
  <div
    class="flex w-[320px] flex-col gap-2.5 rounded-[20px] border border-line bg-surface p-4 text-left text-body text-ink shadow-dock"
    data-notification-card="circle"
  >
    <CircleAvatars :avatars="avatars" :size="36" ring="border-surface" />
    <div class="flex min-w-0 flex-col">
      <span class="truncate text-[17px] font-semibold tracking-[-0.01em]">
        <bdi>{{ circle?.name ?? name }}</bdi>
      </span>
      <span class="truncate text-small text-mute">{{ byline }}</span>
    </div>
    <p class="text-ink-soft">Only people in this circle can like and comment on its posts.</p>
  </div>
</template>
