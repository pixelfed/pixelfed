<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import type { Group } from '@/types/groups'

const props = defineProps<{
  group: Group
}>()

const text = computed(() => {
  if (props.group.self?.requested) {
    return 'Your request is waiting for an admin. Once you are in, you can see posts, photos and members here.'
  }
  if (props.group.self?.rejected) {
    return 'The admins did not approve your request to join this group.'
  }
  return 'Only members can see what people share here. Ask to join and an admin will review your request.'
})
</script>

<template>
  <div class="flex flex-col items-center gap-3 rounded-tile bg-tile px-6 py-12 text-center">
    <span class="flex size-14 items-center justify-center rounded-full bg-surface dark:bg-screen">
      <AppIcon name="lock-closed-outline" :size="26" />
    </span>
    <h2 class="font-display text-title-sm">This group is private</h2>
    <p class="max-w-[380px] text-[15px] text-pretty text-ink-soft">{{ text }}</p>
    <div v-if="!group.self?.requested && !group.self?.rejected" class="pt-2">
      <GroupJoinButton :group="group" />
    </div>
  </div>
</template>
