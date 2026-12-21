<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { Account, Relationship } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    account: Account
    relationship?: Relationship | null
    size?: 'lg' | 'md' | 'sm'
    center?: boolean
  }>(),
  {
    relationship: null,
    size: 'md',
    center: false,
  },
)

const { t } = useI18n()
const name = computed(() => props.account.display_name?.trim() || props.account.username)
const pronouns = computed(() => (props.account.pronouns ?? []).join(', '))
const titleClass = computed(
  () =>
    ({
      lg: 'text-[30px] leading-[1.1] font-bold tracking-[-0.03em]',
      md: 'text-[26px] leading-[1.1] font-bold tracking-[-0.03em]',
      sm: 'text-title-sm',
    })[props.size],
)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-1" :class="center ? 'items-center text-center' : ''">
    <h1 class="flex max-w-full min-w-0 items-center gap-1.5 font-display wrap-anywhere" :class="titleClass">
      <span class="min-w-0"><EmojiText :text="name" :emojis="account.emojis" /></span>
      <AppIcon v-if="account.locked" name="lock-closed-outline" :size="18" class="shrink-0 text-mute" />
      <span v-if="account.locked" class="sr-only">{{ t('webui.profile.private_account') }}</span>
    </h1>
    <p
      class="flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 text-[15px] text-mute"
      :class="center ? 'justify-center' : ''"
    >
      <span class="wrap-anywhere">@{{ account.acct }}</span>
      <template v-if="pronouns">
        <span aria-hidden="true">·</span>
        <span>{{ pronouns }}</span>
      </template>
      <span
        v-if="relationship?.followed_by"
        class="inline-flex h-[22px] items-center rounded-md bg-tile px-2 text-caption font-semibold text-ink-soft"
      >
        {{ t('webui.profile.follows_you') }}
      </span>
    </p>
  </div>
</template>
