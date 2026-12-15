<script setup lang="ts">
import ProfileActions from '@/components/profile/ProfileActions.vue'
import ProfileBio from '@/components/profile/ProfileBio.vue'
import ProfileMutuals from '@/components/profile/ProfileMutuals.vue'
import ProfileName from '@/components/profile/ProfileName.vue'
import ProfileStats from '@/components/profile/ProfileStats.vue'
import StoryAvatar from '@/components/StoryAvatar.vue'
import type { HeaderProps } from './headerProps'

withDefaults(defineProps<HeaderProps>(), {
  relationship: null,
  isSelf: false,
  wide: true,
  statuses: () => [],
})
</script>

<template>
  <header class="flex flex-col items-center text-center" :class="wide ? 'gap-4 pb-11' : 'gap-3'">
    <StoryAvatar
      :account-id="profile.account.id"
      :avatar="profile.account.avatar"
      :name="profile.account.username"
      :label="profile.account.username"
      :size="wide ? 128 : 96"
      :story="profile.story"
      :own="isSelf"
    />
    <ProfileName :account="profile.account" :relationship="relationship" :size="wide ? 'lg' : 'sm'" center />
    <ProfileBio
      :account="profile.account"
      :links="profile.links ?? null"
      :video-channel="profile.video_channel ?? null"
      :lines="3"
      center
      :small="!wide"
      class="max-w-[560px]"
    />
    <ProfileStats
      :account="profile.account"
      :visibility="profile.stats"
      :videos="profile.video_channel?.kind === 'channel'"
      mode="divided"
      :small="!wide"
      class="max-w-full"
      :class="wide ? 'my-1.5 w-[420px]' : 'w-[320px]'"
    />
    <ProfileActions
      :account="profile.account"
      :is-self="isSelf"
      :message="profile.video_channel?.kind !== 'channel'"
      :grow="!wide"
      bordered
      :placement="wide ? 'bottom-center' : 'bottom-end'"
    />
    <ProfileMutuals :account="profile.account" :mutuals="profile.mutuals" center />
  </header>
</template>
