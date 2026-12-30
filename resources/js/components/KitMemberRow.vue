<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FollowButton from '@/components/FollowButton.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import type { StarterKitMember } from '@/types/pixelfed'
import { accountDomain, displayName } from '@/utils/starterKits'

const props = withDefaults(
  defineProps<{
    member: StarterKitMember
    size?: number
    thumbs?: number
    bio?: boolean
    self?: boolean
    hidePhotos?: boolean
  }>(),
  {
    size: 48,
    thumbs: 0,
    bio: true,
    self: false,
    hidePhotos: false,
  },
)

const emit = defineEmits<{
  followed: []
}>()

const to = computed(() => ({ name: 'profile', params: { username: props.member.account.acct } }))
const name = computed(() => displayName(props.member.account))
const pending = computed(() => props.member.state === 'pending')
const note = computed(() => (props.bio ? (props.member.account.note_text ?? '').trim() : ''))
const waiting = computed(() => {
  const domain = accountDomain(props.member.account)
  return domain ? `Waiting for ${domain} to confirm` : 'Waiting to confirm'
})
</script>

<template>
  <div class="flex items-center gap-3" :style="{ minHeight: `${size + 16}px` }" data-kit-member>
    <RouterLink :to="to" :aria-label="member.account.acct" class="shrink-0">
      <Avatar :src="member.account.avatar" :name="member.account.acct" :size="size" />
    </RouterLink>
    <span class="flex min-w-0 flex-1 flex-col">
      <RouterLink :to="to" class="truncate font-semibold" :class="size >= 48 ? 'text-[15px]' : ''">
        <bdi><EmojiText :text="name" :emojis="member.account.emojis" /></bdi>
      </RouterLink>
      <span class="truncate text-small text-mute">@{{ member.account.acct }}</span>
      <span v-if="pending" class="truncate text-small text-mute">{{ waiting }}</span>
      <span v-else-if="note" class="truncate text-small text-mute">
        <EmojiText :text="note" :emojis="member.account.emojis" />
      </span>
    </span>
    <KitPhotoStrip
      v-if="thumbs > 0 && member.previews.length > 0 && !pending"
      :previews="member.previews"
      :count="thumbs"
      :hidden="hidePhotos"
      :icon-size="14"
      class="shrink-0 gap-[3px] *:size-11 *:flex-none *:rounded-md"
    />
    <span v-if="self" class="shrink-0 px-2 text-small font-semibold text-mute">You</span>
    <span
      v-else-if="pending"
      class="inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full bg-tile px-2.5 text-caption font-semibold text-ink-soft"
    >
      <AppIcon name="hourglass-outline" :size="13" />
      Waiting
    </span>
    <FollowButton v-else :account="member.account" variant="small" @followed="emit('followed')" />
  </div>
</template>
