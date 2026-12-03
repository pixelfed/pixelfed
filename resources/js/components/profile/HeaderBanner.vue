<script setup lang="ts">
import Avatar from '@/components/Avatar.vue'
import ProfileActions from '@/components/profile/ProfileActions.vue'
import ProfileBanner from '@/components/profile/ProfileBanner.vue'
import ProfileBio from '@/components/profile/ProfileBio.vue'
import ProfileMutuals from '@/components/profile/ProfileMutuals.vue'
import ProfileName from '@/components/profile/ProfileName.vue'
import ProfileStats from '@/components/profile/ProfileStats.vue'
import type { HeaderProps } from './headerProps'

withDefaults(defineProps<HeaderProps>(), {
  relationship: null,
  isSelf: false,
  wide: true,
  statuses: () => [],
})
</script>

<template>
  <header v-if="wide" class="flex flex-col pb-11">
    <ProfileBanner :photos="profile.banner" :statuses="statuses" />
    <div class="-mt-16 flex items-end justify-between gap-4 px-6">
      <span class="relative shrink-0 rounded-full ring-[5px] ring-bg">
        <Avatar :src="profile.account.avatar" :name="profile.account.username" :size="128" />
      </span>
      <ProfileActions :account="profile.account" :is-self="isSelf" bordered class="pb-1.5" />
    </div>
    <div class="flex items-start gap-12 px-6 pt-4">
      <div class="flex min-w-0 flex-1 flex-col gap-3">
        <ProfileName :account="profile.account" :relationship="relationship" />
        <ProfileBio :account="profile.account" :lines="2" />
      </div>
      <div class="flex shrink-0 flex-col items-end gap-3.5 pt-1">
        <ProfileStats :account="profile.account" />
        <ProfileMutuals :account="profile.account" :mutuals="profile.mutuals" />
      </div>
    </div>
  </header>

  <header v-else class="flex flex-col">
    <ProfileBanner :photos="profile.banner" :statuses="statuses" :wide="false" />
    <div class="-mt-10 flex items-end justify-between gap-3 px-2">
      <span class="relative shrink-0 rounded-full ring-4 ring-bg">
        <Avatar :src="profile.account.avatar" :name="profile.account.username" :size="84" />
      </span>
      <ProfileActions :account="profile.account" :is-self="isSelf" :message="false" bordered />
    </div>
    <div class="flex flex-col gap-2.5 px-2 pt-3">
      <ProfileName :account="profile.account" :relationship="relationship" size="sm" />
      <ProfileBio :account="profile.account" :lines="2" small />
      <ProfileStats :account="profile.account" small />
      <ProfileMutuals :account="profile.account" :mutuals="profile.mutuals" />
    </div>
  </header>
</template>
