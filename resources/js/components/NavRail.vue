<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CountBadge from '@/components/CountBadge.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import StoryRing from '@/components/StoryRing.vue'
import { useComposeModal } from '@/composables/useCompose'
import { useLinkedAccounts } from '@/composables/useLinkedAccounts'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useOwnStory } from '@/composables/useStoryRing'
import { useUnreadCounts } from '@/composables/useUnreadCounts'
import { loginUrl } from '@/lib/auth'
import { badgeLabel } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

interface RailItem {
  label: string
  to: string
  icon: IconName
  activeIcon: IconName
  badge?: number
}

const route = useRoute()
const { user } = useSession()
const { config } = useSiteConfig()
const counts = useUnreadCounts()
const ownStory = useOwnStory()

const items = computed<RailItem[]>(() => {
  const unread = counts.data.value
  return [
    { label: 'Home', to: '/', icon: 'home-outline', activeIcon: 'home' },
    { label: 'Search', to: '/search', icon: 'search-outline', activeIcon: 'search' },
    { label: 'Discover', to: '/discover', icon: 'compass-outline', activeIcon: 'compass' },
    ...(config.value?.features?.groups
      ? [
          {
            label: 'Groups',
            to: '/groups',
            icon: 'people-outline',
            activeIcon: 'people',
            badge: unread ? unread.groups.notifications + unread.groups.invites : 0,
          } as RailItem,
        ]
      : []),
    {
      label: 'Messages',
      to: '/messages',
      icon: 'paper-plane-outline',
      activeIcon: 'paper-plane',
      badge: unread?.messages.primary ?? 0,
    },
    {
      label: 'Notifications',
      to: '/notifications',
      icon: 'notifications-outline',
      activeIcon: 'notifications',
      badge: unread?.notifications ?? 0,
    },
  ]
})
const menuOpen = ref(false)
const { othersUnread } = useLinkedAccounts()
const composer = useComposeModal()

const profilePath = computed(() => (user.value ? `/@${user.value.username}` : ''))
const composeOpen = computed(() => composer.isOpen.value)

function isActive(path: string): boolean {
  return composeOpen.value ? false : path === '/' ? route.path === '/' : route.path.startsWith(path)
}
</script>

<template>
  <RouterLink to="/" aria-label="Pixelfed home" class="flex size-nav-item items-center justify-center">
    <img :src="markUrl" alt="" class="size-8 dark:invert" />
  </RouterLink>

  <div class="mt-5 flex flex-col items-center gap-2">
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      :aria-label="badgeLabel(item.label, item.badge ?? 0)"
      :aria-current="isActive(item.to) ? 'page' : undefined"
      class="flex size-nav-item items-center justify-center rounded-2xl hover:bg-tile aria-[current=page]:bg-tile"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(item.to) ? item.activeIcon : item.icon" :size="26" />
        <CountBadge :count="item.badge ?? 0" />
      </span>
    </RouterLink>

    <button
      type="button"
      aria-label="Compose"
      aria-haspopup="dialog"
      :aria-expanded="composeOpen"
      class="flex size-nav-item items-center justify-center rounded-2xl bg-ink text-bg transition-[background-color,box-shadow] duration-150 hover:bg-ink/85 aria-expanded:ring-2 aria-expanded:ring-ink aria-expanded:ring-offset-2 aria-expanded:ring-offset-bg motion-reduce:transition-none"
      @click="composer.open()"
    >
      <AppIcon name="camera-outline" :size="26" />
    </button>

    <RouterLink
      v-if="user"
      :to="profilePath"
      aria-label="Profile"
      :aria-current="isActive(profilePath) ? 'page' : undefined"
      class="flex size-nav-item items-center justify-center rounded-2xl hover:bg-tile aria-[current=page]:bg-tile"
    >
      <StoryRing :kind="ownStory?.kind" :count="ownStory?.count" :size="28">
        <Avatar :src="user.avatar" :name="user.username" :size="28" />
      </StoryRing>
    </RouterLink>
    <a
      v-else
      :href="loginUrl(route.fullPath)"
      aria-label="Log in"
      class="flex size-nav-item items-center justify-center rounded-2xl hover:bg-tile"
    >
      <Avatar :size="28" />
    </a>
  </div>

  <div class="relative">
    <button
      type="button"
      :aria-label="othersUnread ? 'More, new notifications in your other accounts' : 'More'"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      class="relative flex size-nav-item items-center justify-center rounded-2xl hover:bg-tile aria-expanded:bg-tile"
      @click="menuOpen = !menuOpen"
    >
      <AppIcon name="menu-outline" :size="26" />
      <span
        v-if="othersUnread"
        aria-hidden="true"
        data-other-accounts-unread
        class="absolute top-2 right-2 size-2.5 rounded-full bg-like ring-2 ring-bg"
      />
    </button>
    <MoreMenu v-if="menuOpen" placement="right-end" @close="menuOpen = false" />
  </div>
</template>
