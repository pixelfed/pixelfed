<script setup lang="ts">
import { computed } from 'vue'
import { useLikesModal } from '@/composables/useLikes'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'
import { formatCount, pluralize } from '@/utils/format'

const props = defineProps<{
  status: Status
}>()

const { user } = useSession()
const likes = useLikesModal()

const count = computed(() => Math.max(0, props.status.favourites_count ?? 0))
const first = computed<{ name: string; acct: string } | null>(() => {
  const by = props.status.liked_by
  if (!by?.id || !by.username || by.id === user.value?.id) {
    return null
  }
  const url = typeof by.url === 'string' ? by.url : ''
  return { name: by.username, acct: url.startsWith('/@') ? url.slice(2) : by.username }
})
const others = computed(() => count.value - 1)

function open() {
  likes.open(props.status)
}
</script>

<template>
  <p v-if="count > 0 && status.favourited">
    Liked by
    <span class="font-semibold">you</span>
    <template v-if="others > 0">
      and
      <button type="button" class="font-semibold hover:underline" @click="open">
        {{ formatCount(others) }} {{ others === 1 ? 'other' : 'others' }}
      </button>
    </template>
  </p>
  <p v-else-if="count > 0 && first">
    Liked by
    <RouterLink :to="{ name: 'profile', params: { username: first.acct } }" class="font-semibold">
      {{ first.name }}
    </RouterLink>
    <template v-if="others > 0">
      and
      <button type="button" class="font-semibold hover:underline" @click="open">
        {{ formatCount(others) }} {{ others === 1 ? 'other' : 'others' }}
      </button>
    </template>
  </p>
  <p v-else-if="count > 0">
    <button type="button" class="font-semibold hover:underline" @click="open">
      {{ pluralize(count, 'like', 'likes') }}
    </button>
  </p>
</template>
