<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import { loginUrl } from '@/lib/auth'
import type { Group } from '@/types/groups'
import { primaryButton } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    group: Group
    reason?: 'private' | 'signed-in'
  }>(),
  {
    reason: 'private',
  },
)

const route = useRoute()

const title = computed(() => (props.reason === 'signed-in' ? 'Log in to see this group' : 'This group is private'))

const host = computed(() => props.group.remote?.host ?? null)

const text = computed(() => {
  if (props.reason === 'signed-in') {
    return 'The admins only share posts, photos and members with people who are logged in.'
  }
  if (host.value) {
    if (props.group.self?.requested) {
      return `Waiting for the admins on ${host.value} to approve you.`
    }
    if (props.group.self?.rejected) {
      return `The admins on ${host.value} did not approve your request to join this group.`
    }
    if (!props.group.self) {
      return `Log in to ask to join. The admins on ${host.value} review requests, and only members see posts.`
    }
    return `Ask to join. The admins on ${host.value} review requests, and only members see posts.`
  }
  if (props.group.self?.requested) {
    return 'Your request is waiting for an admin. Once you are in, you can see posts, photos and members here.'
  }
  if (props.group.self?.rejected) {
    return 'The admins did not approve your request to join this group.'
  }
  if (!props.group.self) {
    return 'Only members can see what people share here. Log in to ask to join and an admin will review your request.'
  }
  return 'Only members can see what people share here. Ask to join and an admin will review your request.'
})
</script>

<template>
  <div class="flex flex-col items-center gap-3 rounded-tile bg-tile px-6 py-12 text-center">
    <span class="flex size-14 items-center justify-center rounded-full bg-surface dark:bg-screen">
      <AppIcon :name="reason === 'signed-in' ? 'log-in-outline' : 'lock-closed-outline'" :size="26" />
    </span>
    <h2 class="font-display text-title-sm">{{ title }}</h2>
    <p class="max-w-[380px] text-[15px] text-pretty text-ink-soft">{{ text }}</p>
    <div v-if="reason === 'signed-in'" class="pt-2">
      <a :href="loginUrl(route.fullPath)" :class="primaryButton">Log in</a>
    </div>
    <div v-else-if="!group.self?.requested && !group.self?.rejected" class="pt-2">
      <GroupJoinButton :group="group" />
    </div>
  </div>
</template>
