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
    self?: boolean
    hidePhotos?: boolean
  }>(),
  {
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
const note = computed(() => (props.member.account.note_text ?? '').trim())
const waiting = computed(() => {
  const domain = accountDomain(props.member.account)
  return domain ? `Waiting for ${domain} to confirm` : 'Waiting to confirm'
})
</script>

<template>
  <div class="flex min-w-0 flex-col gap-3 rounded-[18px] border border-line p-3" data-kit-member>
    <div class="flex items-center gap-2.5">
      <RouterLink :to="to" :aria-label="member.account.acct" class="shrink-0">
        <Avatar :src="member.account.avatar" :name="member.account.acct" :size="40" />
      </RouterLink>
      <span class="flex min-w-0 flex-1 flex-col">
        <RouterLink :to="to" class="truncate font-semibold">
          <bdi><EmojiText :text="name" :emojis="member.account.emojis" /></bdi>
        </RouterLink>
        <span class="truncate text-caption text-mute">@{{ member.account.acct }}</span>
      </span>
      <span v-if="self" class="shrink-0 px-1 text-small font-semibold text-mute">You</span>
      <span
        v-else-if="pending"
        class="inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full bg-tile px-2.5 text-caption font-semibold text-ink-soft"
      >
        <AppIcon name="hourglass-outline" :size="13" />
        Waiting
      </span>
      <FollowButton v-else :account="member.account" variant="small" @followed="emit('followed')" />
    </div>
    <RouterLink :to="to" tabindex="-1" class="block overflow-hidden rounded-[10px]" aria-hidden="true">
      <KitPhotoStrip
        :previews="member.previews"
        :count="3"
        :hidden="hidePhotos"
        fill
        class="aspect-[3/1] w-full gap-0.5"
      />
    </RouterLink>
    <p v-if="pending" class="text-small text-pretty text-mute">{{ waiting }}</p>
    <p v-else-if="note" class="line-clamp-2 text-small text-pretty wrap-anywhere text-ink-soft">
      <EmojiText :text="note" :emojis="member.account.emojis" />
    </p>
  </div>
</template>
