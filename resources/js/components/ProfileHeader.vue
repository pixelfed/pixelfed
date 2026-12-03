<script setup lang="ts">
import { defineAsyncComponent, h, type Component } from 'vue'
import HeaderClassic from '@/components/profile/HeaderClassic.vue'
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

const Placeholder: Component = { render: () => h('div', { class: 'h-48', 'aria-hidden': 'true' }) }

function lazy(loader: () => Promise<Component>): Component {
  return defineAsyncComponent({ loader, loadingComponent: Placeholder, delay: 120 })
}

const LAYOUTS: Record<ProfileLayout, Component> = {
  classic: HeaderClassic,
  centered: lazy(() => import('@/components/profile/HeaderCentered.vue')),
  banner: lazy(() => import('@/components/profile/HeaderBanner.vue')),
  compact: lazy(() => import('@/components/profile/HeaderCompact.vue')),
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
