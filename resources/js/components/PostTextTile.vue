<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { Account, CustomEmoji } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

withDefaults(
  defineProps<{
    text: string
    warning?: string | null
    account: Account
    pinned?: boolean
    limited?: { icon: IconName; label: string } | null
    emojis?: CustomEmoji[] | null
  }>(),
  {
    warning: null,
    pinned: false,
    limited: null,
    emojis: null,
  },
)
</script>

<template>
  <span class="@container absolute inset-0 flex flex-col gap-2 p-2.5 @min-[180px]:gap-3 @min-[180px]:p-4">
    <span v-if="warning" class="flex min-h-0 flex-1 flex-col items-center justify-center gap-2 text-center text-mute">
      <AppIcon name="eye-off-outline" :size="22" />
      <span class="line-clamp-3 text-caption font-semibold wrap-anywhere">
        <EmojiText :text="warning" :emojis="emojis" />
      </span>
    </span>
    <span
      v-else
      class="min-h-0 flex-1 overflow-hidden [mask-image:linear-gradient(to_bottom,#000_70%,transparent)] text-[12px] leading-[1.35] wrap-anywhere whitespace-pre-line text-ink @min-[180px]:text-[14px] @min-[180px]:leading-[1.4]"
    >
      <EmojiText :text="text" :emojis="emojis" />
    </span>
    <span class="flex min-w-0 items-center gap-1.5 text-[11px] text-mute @min-[180px]:text-caption">
      <Avatar :src="account.avatar" :name="account.username" :size="18" class="hidden shrink-0 @min-[150px]:block" />
      <span class="truncate">{{ account.acct }}</span>
      <AppIcon v-if="pinned" name="pin" :size="14" class="ml-auto shrink-0" />
      <span v-if="pinned" class="sr-only">Pinned</span>
      <span
        v-if="limited && !pinned"
        class="ml-auto flex shrink-0 items-center"
        :title="limited.label"
        data-visibility-badge
      >
        <AppIcon :name="limited.icon" :size="14" />
        <span class="sr-only">{{ limited.label }}</span>
      </span>
    </span>
  </span>
</template>
