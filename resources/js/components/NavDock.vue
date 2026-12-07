<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CountBadge from '@/components/CountBadge.vue'
import StoryRing from '@/components/StoryRing.vue'
import { useSession } from '@/composables/useSession'
import { useOwnStory } from '@/composables/useStoryRing'
import { useUnreadCounts } from '@/composables/useUnreadCounts'
import { loginUrl } from '@/lib/auth'
import { badgeLabel } from '@/utils/format'

const route = useRoute()
const { user } = useSession()
const counts = useUnreadCounts()
const ownStory = useOwnStory()
const unread = computed(() => counts.data.value?.notifications ?? 0)

const profilePath = computed(() => (user.value ? `/@${user.value.username}` : ''))

function isActive(path: string): boolean {
  return path === '/' ? route.path === '/' : route.path.startsWith(path)
}

const item = 'flex size-nav-item items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen'
</script>

<template>
  <div class="inline-flex items-center gap-1 rounded-full border border-line bg-surface p-1.5 shadow-dock">
    <RouterLink to="/" aria-label="Home" :aria-current="isActive('/') ? 'page' : undefined" :class="item">
      <AppIcon :name="isActive('/') ? 'home' : 'home-outline'" :size="26" />
    </RouterLink>
    <RouterLink
      to="/discover"
      aria-label="Discover"
      :aria-current="isActive('/discover') ? 'page' : undefined"
      :class="item"
    >
      <AppIcon :name="isActive('/discover') ? 'compass' : 'compass-outline'" :size="26" />
    </RouterLink>
    <RouterLink
      to="/compose"
      aria-label="Compose"
      class="flex size-nav-item items-center justify-center rounded-full bg-ink text-bg"
    >
      <AppIcon name="add" :size="28" />
    </RouterLink>
    <RouterLink
      to="/notifications"
      :aria-label="badgeLabel('Notifications', unread)"
      :aria-current="isActive('/notifications') ? 'page' : undefined"
      :class="item"
    >
      <span class="relative flex">
        <AppIcon :name="isActive('/notifications') ? 'notifications' : 'notifications-outline'" :size="26" />
        <CountBadge :count="unread" ring="surface" />
      </span>
    </RouterLink>
    <RouterLink
      v-if="user"
      :to="profilePath"
      aria-label="Profile"
      :aria-current="isActive(profilePath) ? 'page' : undefined"
      :class="item"
    >
      <StoryRing :kind="ownStory?.kind" :count="ownStory?.count" :size="28">
        <Avatar :src="user.avatar" :name="user.username" :size="28" />
      </StoryRing>
    </RouterLink>
    <a v-else :href="loginUrl(route.fullPath)" aria-label="Log in" :class="item">
      <Avatar :size="28" />
    </a>
  </div>
</template>
