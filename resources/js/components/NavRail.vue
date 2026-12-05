<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CountBadge from '@/components/CountBadge.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import { useComposeModal } from '@/composables/useCompose'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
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
      class="group relative isolate flex size-nav-item items-center justify-center overflow-hidden rounded-2xl"
      @click="composer.open()"
    >
      <span
        aria-hidden="true"
        class="absolute -inset-1/2 -z-20 bg-[conic-gradient(#0066cc,#7a5cff,#ff4f8b,#ff9f1c,#1fbf9f,#0066cc)]"
        :class="composeOpen ? 'motion-safe:animate-spin' : 'motion-safe:group-hover:animate-spin'"
        :style="{ animationDuration: composeOpen ? '2.4s' : '6s' }"
      />
      <span
        aria-hidden="true"
        class="absolute -z-10 transition-[inset,border-radius,background-color] duration-200 motion-reduce:transition-none"
        :class="
          composeOpen
            ? 'inset-[3px] rounded-[13px] bg-tile'
            : 'inset-0.5 rounded-[14px] bg-bg group-hover:inset-[3px] group-hover:rounded-[13px]'
        "
      />
      <AppIcon name="camera-outline" :size="26" />
    </button>

    <RouterLink
      v-if="user"
      :to="profilePath"
      aria-label="Profile"
      :aria-current="isActive(profilePath) ? 'page' : undefined"
      class="flex size-nav-item items-center justify-center rounded-2xl hover:bg-tile aria-[current=page]:bg-tile"
    >
      <Avatar :src="user.avatar" :name="user.username" :size="28" />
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
      aria-label="More"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      class="flex size-nav-item items-center justify-center rounded-2xl hover:bg-tile aria-expanded:bg-tile"
      @click="menuOpen = !menuOpen"
    >
      <AppIcon name="menu-outline" :size="26" />
    </button>
    <MoreMenu v-if="menuOpen" placement="right-end" @close="menuOpen = false" />
  </div>
</template>
