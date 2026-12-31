<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { Account } from '@/types/pixelfed'
import { displayName } from '@/utils/starterKits'

export type PickRowState = 'add' | 'added' | 'in' | 'waiting' | 'no'

const props = withDefaults(
  defineProps<{
    account: Account
    state: PickRowState
    sub?: string
    disabled?: boolean
  }>(),
  {
    sub: '',
    disabled: false,
  },
)

const emit = defineEmits<{
  add: []
  remove: []
}>()

const name = computed(() => displayName(props.account))
</script>

<template>
  <div
    class="flex min-h-14 items-center gap-3"
    :class="state === 'no' ? 'opacity-55' : ''"
    :data-pick-state="state"
    data-kit-pick
  >
    <Avatar :src="account.avatar" :name="account.acct" :size="40" />
    <span class="flex min-w-0 flex-1 flex-col">
      <span class="truncate font-semibold">
        <bdi><EmojiText :text="name" :emojis="account.emojis" /></bdi>
      </span>
      <span class="truncate text-caption text-mute">{{ sub || `@${account.acct}` }}</span>
    </span>

    <button
      v-if="state === 'add'"
      type="button"
      class="relative inline-flex h-8 shrink-0 items-center rounded-full bg-primary px-3.5 text-small font-semibold text-on-primary before:absolute before:inset-x-0 before:-inset-y-1.5 before:content-[''] disabled:opacity-40"
      :disabled="disabled"
      :aria-label="`Add ${account.acct}`"
      @click="emit('add')"
    >
      Add
    </button>

    <button
      v-else-if="state === 'added'"
      type="button"
      aria-pressed="true"
      :aria-label="`Remove ${account.acct}`"
      class="relative inline-flex h-8 shrink-0 items-center gap-1 rounded-full border-[1.5px] border-line px-3 text-small font-semibold before:absolute before:inset-x-0 before:-inset-y-1.5 before:content-['']"
      @click="emit('remove')"
    >
      <AppIcon name="checkmark" :size="15" />
      Added
    </button>

    <span v-else-if="state === 'no'" class="shrink-0 px-1 text-small font-semibold text-mute">Can't add</span>

    <span v-else class="flex shrink-0 items-center gap-1">
      <span
        v-if="state === 'waiting'"
        class="inline-flex h-7 items-center gap-1.5 rounded-full bg-tile px-2.5 text-caption font-semibold text-ink-soft"
      >
        <AppIcon name="hourglass-outline" :size="13" />
        Waiting
      </span>
      <button
        type="button"
        :aria-label="`Remove ${account.acct}`"
        class="flex size-touch items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
        @click="emit('remove')"
      >
        <AppIcon name="close" :size="18" />
      </button>
    </span>
  </div>
</template>
