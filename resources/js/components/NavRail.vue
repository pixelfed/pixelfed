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

const tile =
  'group/nav flex w-nav-tile shrink-0 flex-col items-center justify-center gap-1 rounded-2xl py-2 text-ink outline-offset-2 hover:bg-tile aria-[current=page]:bg-tile aria-expanded:bg-tile'
const label =
  'text-micro leading-[13px] font-medium whitespace-nowrap text-mute group-hover/nav:text-ink group-aria-[current=page]/nav:font-semibold group-aria-[current=page]/nav:text-ink group-aria-expanded/nav:text-ink'

const profilePath = computed(() => (user.value ? `/@${user.value.username}` : ''))
const composeOpen = computed(() => composer.isOpen.value)

function isActive(path: string): boolean {
  return composeOpen.value ? false : path === '/' ? route.path === '/' : route.path.startsWith(path)
}
</script>

<template>
  <RouterLink to="/" aria-label="Pixelfed home" class="flex h-nav-item w-nav-tile shrink-0 items-center justify-center">
    <img :src="markUrl" alt="" class="size-8 dark:invert" />
  </RouterLink>

  <div class="mt-3 flex min-h-0 [scrollbar-width:none] flex-col items-center gap-1 overflow-y-auto px-1.5 py-1">
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      :aria-label="badgeLabel(item.label, item.badge ?? 0)"
      :aria-current="isActive(item.to) ? 'page' : undefined"
      :class="tile"
      class="min-h-[60px]"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(item.to) ? item.activeIcon : item.icon" :size="24" />
        <CountBadge :count="item.badge ?? 0" />
      </span>
      <span :class="label">{{ item.label }}</span>
    </RouterLink>

    <button
      type="button"
      aria-haspopup="dialog"
      :aria-expanded="composeOpen"
      :class="tile"
      class="min-h-[68px]"
      @click="composer.open()"
    >
      <span
        class="flex h-9 w-10 items-center justify-center rounded-[10px] bg-ink text-bg transition-colors duration-150 group-hover/nav:bg-ink/85 motion-reduce:transition-none"
      >
        <AppIcon name="camera-outline" :size="22" />
      </span>
      <span :class="label">Create</span>
    </button>

    <RouterLink
      v-if="user"
      :to="profilePath"
      :aria-current="isActive(profilePath) ? 'page' : undefined"
      :class="tile"
      class="min-h-[60px]"
    >
      <StoryRing :kind="ownStory?.kind" :count="ownStory?.count" :size="26">
        <Avatar :src="user.avatar" :name="user.username" :size="26" />
      </StoryRing>
      <span :class="label">Profile</span>
    </RouterLink>
    <a v-else :href="loginUrl(route.fullPath)" :class="tile" class="min-h-[60px]">
      <Avatar :size="26" />
      <span :class="label">Log in</span>
    </a>
  </div>

  <div class="relative">
    <button
      type="button"
      :aria-label="othersUnread ? 'More, new notifications in your other accounts' : undefined"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      :class="tile"
      class="min-h-[60px]"
      @click="menuOpen = !menuOpen"
    >
      <span class="relative flex">
        <AppIcon name="menu-outline" :size="24" />
        <span
          v-if="othersUnread"
          aria-hidden="true"
          data-other-accounts-unread
          class="absolute -top-0.5 -right-1 size-2.5 rounded-full bg-like ring-2 ring-bg"
        />
      </span>
      <span :class="label">More</span>
    </button>
    <MoreMenu v-if="menuOpen" placement="right-end" @close="menuOpen = false" />
  </div>
</template>
