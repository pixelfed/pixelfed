<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { CustomEmoji } from '@/types/pixelfed'

withDefaults(
  defineProps<{
    name: string
    avatar?: string | null
    sub?: string
    to?: RouteLocationRaw | null
    size?: number
    emojis?: CustomEmoji[] | null
  }>(),
  {
    avatar: null,
    sub: '',
    to: null,
    size: 36,
    emojis: null,
  },
)
</script>

<template>
  <div class="flex min-h-[52px] items-center gap-3">
    <RouterLink v-if="to" :to="to" tabindex="-1" aria-hidden="true" class="shrink-0 rounded-full" data-account-avatar>
      <Avatar :src="avatar" :name="name" :size="size" />
    </RouterLink>
    <Avatar v-else :src="avatar" :name="name" :size="size" />
    <div class="flex min-w-0 flex-1 flex-col">
      <RouterLink v-if="to" :to="to" class="truncate font-semibold">{{ name }}</RouterLink>
      <span v-else class="truncate font-semibold">{{ name }}</span>
      <span v-if="sub" class="truncate text-mute" :class="size >= 44 ? 'text-small' : 'text-caption'">
        <EmojiText :text="sub" :emojis="emojis" />
      </span>
    </div>
    <slot />
  </div>
</template>
