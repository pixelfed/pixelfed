<script setup lang="ts">
import { computed } from 'vue'
import { useReactionsModal } from '@/composables/useReactions'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'

const props = defineProps<{
  status: Status
}>()

const { user } = useSession()
const reactions = useReactionsModal()

const count = computed(() => Math.max(0, props.status.favourites_count ?? 0))
const first = computed<{ name: string; acct: string } | null>(() => {
  const by = props.status.liked_by
  if (!by?.id || !by.username || by.id === user.value?.id) {
    return null
  }
  const url = typeof by.url === 'string' ? by.url : ''
  return { name: by.username, acct: url.startsWith('/@') ? url.slice(2) : by.username }
})
const visible = computed(() => count.value > 0 && (props.status.favourited || first.value !== null))
</script>

<template>
  <p v-if="visible">
    Liked by
    <span v-if="status.favourited" class="font-semibold">you</span>
    <RouterLink v-else-if="first" :to="{ name: 'profile', params: { username: first.acct } }" class="font-semibold">
      {{ first.name }}
    </RouterLink>
    <template v-if="count > 1">
      and
      <button type="button" class="font-semibold hover:underline" @click="reactions.open(status, 'likes')">
        others
      </button>
    </template>
  </p>
</template>
