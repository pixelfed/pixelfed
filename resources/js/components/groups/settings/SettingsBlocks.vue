<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import { useBlockAccount, useGroupBlocks, useUnblockAccount } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupBlock } from '@/types/groups'
import { formatDate } from '@/utils/format'

const props = defineProps<{
  group: Group
}>()

const blocks = useGroupBlocks(() => props.group.id)
const block = useBlockAccount(() => props.group.id)
const unblock = useUnblockAccount(() => props.group.id)

const username = ref('')
const failure = ref('')
const acting = ref<string | null>(null)
const sentinel = ref<HTMLElement | null>(null)

const list = computed(() => blocks.data.value?.pages.flatMap((page) => page.data) ?? [])

function add() {
  const value = username.value.trim().replace(/^@/, '')
  if (!value || block.isPending.value) {
    return
  }
  failure.value = ''
  block.mutate(
    { username: value },
    {
      onSuccess: () => {
        username.value = ''
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, 'That account could not be blocked.')
      },
    },
  )
}

function remove(item: GroupBlock) {
  acting.value = item.id
  failure.value = ''
  unblock.mutate(item, {
    onError: (error) => {
      failure.value = getErrorMessage(error, 'That block could not be removed.')
    },
    onSettled: () => {
      acting.value = null
    },
  })
}

useInfiniteScroll(sentinel, () => {
  if (blocks.hasNextPage.value && !blocks.isFetchingNextPage.value) {
    blocks.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col gap-5">
    <p class="text-[15px] text-pretty text-ink-soft">
      Blocked people are removed from the group and cannot see it, ask to join or be invited.
    </p>

    <form class="flex gap-2" @submit.prevent="add">
      <label
        class="flex h-11 min-w-0 flex-1 items-center gap-2 rounded-full bg-tile px-4 text-mute focus-within:text-ink"
      >
        <AppIcon name="ban-outline" :size="18" />
        <span class="sr-only">Username to block</span>
        <input
          v-model="username"
          type="text"
          autocomplete="off"
          autocapitalize="none"
          placeholder="Username on this server"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <button
        type="submit"
        class="inline-flex h-11 shrink-0 items-center rounded-full bg-primary px-5 text-[15px] font-semibold text-on-primary disabled:opacity-40"
        :disabled="!username.trim() || block.isPending.value"
      >
        {{ block.isPending.value ? 'Blocking' : 'Block' }}
      </button>
    </form>

    <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

    <div v-if="blocks.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 3" :key="index" class="flex items-center gap-3">
        <span class="size-10 rounded-full bg-tile" />
        <span class="h-3.5 w-40 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="blocks.isError.value" class="py-6 text-mute">Blocked accounts did not load.</p>

    <p v-else-if="list.length === 0" class="rounded-tile bg-tile px-5 py-8 text-center text-mute">
      Nobody is blocked from this group.
    </p>

    <ul v-else class="flex flex-col">
      <li v-for="item in list" :key="item.id" class="flex min-h-16 items-center gap-3 border-b border-line py-2">
        <Avatar :src="item.account.avatar" :name="item.account.username" :size="40" />
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <span class="truncate font-semibold">{{ item.account.acct }}</span>
          <span class="truncate text-small text-mute">
            {{ item.reason || (item.created_at ? `Blocked ${formatDate(item.created_at)}` : 'Blocked') }}
          </span>
        </span>
        <button
          type="button"
          class="inline-flex h-9 shrink-0 items-center rounded-full border border-edge px-4 text-small font-semibold disabled:opacity-40"
          :disabled="acting === item.id"
          @click="remove(item)"
        >
          Unblock
        </button>
      </li>
    </ul>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
