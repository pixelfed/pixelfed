<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { Account } from '@/types/pixelfed'
import type { CommentStateInfo } from '@/utils/protectedComments'

const props = withDefaults(
  defineProps<{
    info: CommentStateInfo
    account?: Account | null
    sheet?: boolean
  }>(),
  {
    account: null,
    sheet: false,
  },
)

const name = computed(() => props.account?.display_name?.trim() || props.account?.username || '')
const profile = computed(() => (props.account ? { name: 'profile', params: { username: props.account.acct } } : null))
</script>

<template>
  <div
    class="flex flex-col overflow-hidden rounded-[18px] border border-line text-left text-ink normal-case"
    :class="sheet ? 'w-full' : 'w-[300px] bg-surface shadow-dock'"
    data-comment-state-card
  >
    <RouterLink v-if="account && profile" :to="profile" class="group flex min-w-0 items-center gap-3 p-4">
      <Avatar :src="account.avatar" :name="account.username" :size="44" />
      <span class="flex min-w-0 flex-col">
        <b class="truncate text-[15px] font-semibold group-hover:underline">
          <EmojiText :text="name" :emojis="account.emojis" />
        </b>
        <span class="truncate text-caption text-mute">@{{ account.acct }}</span>
      </span>
    </RouterLink>
    <div class="flex gap-2.5 bg-tile px-4 py-3.5" :class="account ? 'border-t border-line' : ''">
      <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-surface">
        <AppIcon :name="info.icon" :size="14" />
      </span>
      <span class="flex min-w-0 flex-col gap-0.5">
        <b class="text-[14px] font-semibold">{{ account ? info.title : info.sentence }}</b>
        <span class="text-caption text-mute">{{ info.note }}</span>
      </span>
    </div>
  </div>
</template>
