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
  <header v-if="wide" class="flex items-start gap-16 px-12 pb-11">
    <StoryAvatar
      :account-id="profile.account.id"
      :avatar="profile.account.avatar"
      :name="profile.account.username"
      :label="profile.account.username"
      :size="150"
      :story="profile.story"
      :own="isSelf"
    />
    <div class="flex min-w-0 flex-1 flex-col gap-3.5">
      <ProfileName :account="profile.account" :relationship="relationship" />
      <ProfileActions
        :account="profile.account"
        :is-self="isSelf"
        :message="profile.video_channel?.kind !== 'channel'"
      />
      <ProfileStats
        :account="profile.account"
        :visibility="profile.stats"
        :videos="profile.video_channel?.kind === 'channel'"
      />
      <ProfileBio
        :account="profile.account"
        :links="profile.links ?? null"
        :video-channel="profile.video_channel ?? null"
        :lines="3"
        class="max-w-[520px]"
      />
      <ProfileMutuals :account="profile.account" :mutuals="profile.mutuals" />
    </div>
  </header>

  <header v-else class="flex flex-col gap-4">
    <div class="flex items-center gap-5">
      <StoryAvatar
        :account-id="profile.account.id"
        :avatar="profile.account.avatar"
        :name="profile.account.username"
        :label="profile.account.username"
        :size="86"
        :story="profile.story"
        :own="isSelf"
      />
      <ProfileStats
        :account="profile.account"
        :visibility="profile.stats"
        :videos="profile.video_channel?.kind === 'channel'"
        mode="columns"
        small
        class="min-w-0 flex-1"
      />
    </div>
    <ProfileName :account="profile.account" :relationship="relationship" size="sm" />
    <ProfileBio
      :account="profile.account"
      :links="profile.links ?? null"
      :video-channel="profile.video_channel ?? null"
      :lines="3"
      small
    />
    <ProfileMutuals :account="profile.account" :mutuals="profile.mutuals" />
    <ProfileActions
      :account="profile.account"
      :is-self="isSelf"
      :message="profile.video_channel?.kind !== 'channel'"
      grow
      bordered
    />
  </header>
</template>
