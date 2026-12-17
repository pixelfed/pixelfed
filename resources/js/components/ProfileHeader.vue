<script setup lang="ts">
import type { Component } from 'vue'
import HeaderBanner from '@/components/profile/HeaderBanner.vue'
import HeaderCentered from '@/components/profile/HeaderCentered.vue'
import HeaderClassic from '@/components/profile/HeaderClassic.vue'
import HeaderCompact from '@/components/profile/HeaderCompact.vue'
import type { ProfileLayout, ProfilePage, Relationship, Status } from '@/types/pixelfed'

withDefaults(
  defineProps<{
    profile: ProfilePage
    relationship?: Relationship | null
    variant?: 'rail' | 'dock'
    isSelf?: boolean
    statuses?: Status[]
  }>(),
  {
    relationship: null,
    variant: 'rail',
    isSelf: false,
    statuses: () => [],
  },
)

const LAYOUTS: Record<ProfileLayout, Component> = {
  classic: HeaderClassic,
  centered: HeaderCentered,
  banner: HeaderBanner,
  compact: HeaderCompact,
}
</script>

<template>
  <component
    :is="LAYOUTS[profile.layout] ?? HeaderClassic"
    :profile="profile"
    :relationship="relationship"
    :is-self="isSelf"
    :wide="variant === 'rail'"
    :statuses="statuses"
    data-hero-detail
  />
</template>
