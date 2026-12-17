<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    status: Status
    variant?: 'rail' | 'dock'
  }>(),
  {
    variant: 'rail',
  },
)

const { user } = useSession()

const sharer = computed(() => props.status.account)
const isSelf = computed(() => !!user.value && user.value.id === sharer.value.id)
const profile = computed(() => ({ name: 'profile', params: { username: sharer.value.acct } }))
const rail = computed(() => props.variant === 'rail')
</script>

<template>
  <p class="flex min-w-0 items-center gap-1.5 text-mute" :class="rail ? 'h-6 text-caption' : 'text-small'">
    <AppIcon name="sync" :size="rail ? 14 : 16" />
    <Avatar :src="sharer.avatar" :name="sharer.username" :size="rail ? 16 : 18" />
    <span class="min-w-0 truncate">
      <RouterLink :to="profile" class="font-semibold text-ink hover:underline">
        {{ isSelf ? 'You' : sharer.acct }}
      </RouterLink>
      shared
    </span>
  </p>
</template>
