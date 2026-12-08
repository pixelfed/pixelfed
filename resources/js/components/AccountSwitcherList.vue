<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import { addAccountUrl, useLinkedAccounts } from '@/composables/useLinkedAccounts'
import { formatCount } from '@/utils/format'

defineProps<{
  item: string
}>()

const { accounts, canAdd, error, switching, switchTo } = useLinkedAccounts()
</script>

<template>
  <div role="group" aria-labelledby="account-switcher-title" class="flex flex-col" data-account-switcher>
    <p id="account-switcher-title" class="px-3 pt-1.5 pb-1 text-[11px] font-bold tracking-[0.04em] text-mute uppercase">
      Accounts
    </p>
    <button
      v-for="account in accounts"
      :key="account.id"
      type="button"
      role="menuitemradio"
      :aria-checked="account.is_active"
      :disabled="!!switching"
      :data-linked-account="account.username"
      class="flex min-h-14 w-full items-center gap-3 rounded-xl px-3 py-2 text-left hover:bg-tile disabled:opacity-60"
      :class="account.is_active ? 'bg-tile' : ''"
      @click="switchTo(account)"
    >
      <Avatar :src="account.avatar" :name="account.username" :size="36" />
      <span class="flex min-w-0 flex-1 flex-col leading-tight">
        <span class="truncate text-[14px] font-semibold">
          <EmojiText v-if="account.display_name" :text="account.display_name" :emojis="account.emojis" />
          <template v-else>{{ account.username }}</template>
        </span>
        <span class="truncate text-caption text-mute">@{{ account.username }}</span>
      </span>
      <AppIcon v-if="account.is_active" name="checkmark-outline" :size="20" />
      <span
        v-else-if="switching === account.id"
        aria-hidden="true"
        class="size-4 rounded-full border-2 border-line border-t-ink motion-safe:animate-spin"
      />
      <span v-else-if="account.needs_login" class="text-caption font-semibold text-accent">Sign in again</span>
      <span
        v-else-if="account.unread"
        class="flex h-5 min-w-5 items-center justify-center rounded-full bg-like px-1.5 text-[11px] font-bold text-white"
        :aria-label="`${account.unread} unread`"
      >
        {{ account.unread > 99 ? '99+' : formatCount(account.unread) }}
      </span>
    </button>
    <a v-if="canAdd" :href="addAccountUrl()" role="menuitem" :class="item" data-add-account>
      <AppIcon name="person-add-outline" :size="22" />
      Add account
    </a>
    <p v-if="error" role="alert" class="px-3 pt-1 text-caption text-like">{{ error }}</p>
  </div>
</template>
