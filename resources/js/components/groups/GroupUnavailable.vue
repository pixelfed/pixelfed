<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'

const props = withDefaults(
  defineProps<{
    error?: unknown
    title?: string
  }>(),
  {
    title: '',
  },
)

const status = computed(() => (isAxiosError(props.error) ? props.error.response?.status : undefined))
const heading = computed(
  () => props.title || (status.value === 404 ? 'This group is not available' : 'Something went wrong'),
)
const text = computed(() =>
  status.value === 404
    ? 'It may have been removed, or the link is wrong.'
    : 'We could not load this group. Try again in a moment.',
)
</script>

<template>
  <div class="flex flex-col items-center gap-3 py-20 text-center">
    <AppIcon name="people-outline" :size="36" class="text-mute" />
    <h1 class="font-display text-title">{{ heading }}</h1>
    <p class="max-w-[360px] text-[15px] text-pretty text-mute">{{ text }}</p>
    <RouterLink :to="{ name: 'groups' }" class="mt-2 text-small font-semibold text-accent">Go to Groups</RouterLink>
  </div>
</template>
