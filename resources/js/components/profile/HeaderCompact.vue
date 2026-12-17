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
  <header v-if="wide" class="flex flex-col gap-3.5 pb-8">
    <div class="flex items-center gap-4">
      <StoryAvatar
        :account-id="profile.account.id"
        :avatar="profile.account.avatar"
        :name="profile.account.username"
        :label="profile.account.username"
        :size="72"
        :story="profile.story"
        :own="isSelf"
      />
      <ProfileName :account="profile.account" :relationship="relationship" size="sm" class="flex-1" />
      <ProfileStats
        :account="profile.account"
        :visibility="profile.stats"
        :videos="profile.video_channel?.kind === 'channel'"
        mode="stacked"
        class="shrink-0 px-2"
      />
      <ProfileActions
        :account="profile.account"
        :is-self="isSelf"
        :message="profile.video_channel?.kind !== 'channel'"
        class="shrink-0"
      />
    </div>
    <div class="flex max-w-[700px] flex-col gap-2 pl-[88px]">
      <ProfileBio
        :account="profile.account"
        :links="profile.links ?? null"
        :video-channel="profile.video_channel ?? null"
        :lines="2"
        small
      />
      <ProfileMutuals :account="profile.account" :mutuals="profile.mutuals" />
    </div>
  </header>

  <header v-else class="flex flex-col gap-3.5">
    <div class="flex items-center gap-3">
      <StoryAvatar
        :account-id="profile.account.id"
        :avatar="profile.account.avatar"
        :name="profile.account.username"
        :label="profile.account.username"
        :size="56"
        :story="profile.story"
        :own="isSelf"
      />
      <ProfileName :account="profile.account" :relationship="relationship" size="sm" class="flex-1" />
    </div>
    <ProfileStats
      :account="profile.account"
      :visibility="profile.stats"
      :videos="profile.video_channel?.kind === 'channel'"
      mode="stacked"
      class="justify-between"
    />
    <ProfileBio
      :account="profile.account"
      :links="profile.links ?? null"
      :video-channel="profile.video_channel ?? null"
      :lines="2"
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
