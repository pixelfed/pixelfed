<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CountBadge from '@/components/CountBadge.vue'
import StoryRing from '@/components/StoryRing.vue'
import { useDiscoverInNav } from '@/composables/useNavItems'
import { useSession } from '@/composables/useSession'
import { useOwnStory } from '@/composables/useStoryRing'
import { useUnreadCounts } from '@/composables/useUnreadCounts'
import { loginUrl } from '@/lib/auth'
import { NAV_LABELS, NAV_ROUTES } from '@/lib/navigation'
import { badgeLabel } from '@/utils/format'

const route = useRoute()
const { user } = useSession()
const counts = useUnreadCounts()
const ownStory = useOwnStory()
const unread = computed(() => counts.data.value?.notifications ?? 0)
const discover = useDiscoverInNav()
const second = computed(() => {
  const key = discover.value ? 'discover' : 'search'
  return { ...NAV_ROUTES[key], label: NAV_LABELS[key] }
})

const profilePath = computed(() => (user.value ? `/@${user.value.username}` : ''))

function isActive(path: string): boolean {
  return path === '/' ? route.path === '/' : route.path.startsWith(path)
}

const item = 'flex size-nav-item items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen'
</script>

<template>
  <div class="inline-flex items-center gap-1 rounded-full border border-line bg-surface p-1.5 shadow-dock">
    <RouterLink to="/" :aria-label="NAV_LABELS.home" :aria-current="isActive('/') ? 'page' : undefined" :class="item">
      <AppIcon :name="isActive('/') ? 'home' : 'home-outline'" :size="26" />
    </RouterLink>
    <RouterLink
      :to="second.to"
      :aria-label="second.label"
      :aria-current="isActive(second.to) ? 'page' : undefined"
      :class="item"
    >
      <AppIcon :name="isActive(second.to) ? second.activeIcon : second.icon" :size="26" />
    </RouterLink>
    <RouterLink
      to="/compose"
      :aria-label="NAV_LABELS.create"
      class="flex size-nav-item items-center justify-center rounded-full bg-primary text-on-primary"
    >
      <AppIcon name="add" :size="28" />
    </RouterLink>
    <RouterLink
      to="/notifications"
      :aria-label="badgeLabel(NAV_LABELS.notifications, unread)"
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
      :aria-label="NAV_LABELS.profile"
      :aria-current="isActive(profilePath) ? 'page' : undefined"
      :class="item"
    >
      <StoryRing :kind="ownStory?.kind" :count="ownStory?.count" :size="28">
        <Avatar :src="user.avatar" :name="user.username" :size="28" />
      </StoryRing>
    </RouterLink>
    <a v-else :href="loginUrl(route.fullPath)" :aria-label="NAV_LABELS.login" :class="item">
      <Avatar :size="28" />
    </a>
  </div>
</template>
