<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CountBadge from '@/components/CountBadge.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import NavTip from '@/components/NavTip.vue'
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

interface PillItem {
  label: string
  to: string
  icon: IconName
  activeIcon: IconName
  badge?: number
}

const props = defineProps<{ upright: boolean }>()

const route = useRoute()
const { user } = useSession()
const { config } = useSiteConfig()
const counts = useUnreadCounts()
const ownStory = useOwnStory()
const composer = useComposeModal()
const menuOpen = ref(false)
const { othersUnread } = useLinkedAccounts()

const lead = computed<PillItem[]>(() => {
  const unread = counts.data.value
  return [
    { label: 'Home', to: '/', icon: 'home-outline', activeIcon: 'home' },
    ...(props.upright
      ? [{ label: 'Search', to: '/search', icon: 'search-outline', activeIcon: 'search' } as PillItem]
      : []),
    { label: 'Discover', to: '/discover', icon: 'compass-outline', activeIcon: 'compass' },
    ...(config.value?.features?.groups
      ? [
          {
            label: 'Groups',
            to: '/groups',
            icon: 'people-outline',
            activeIcon: 'people',
            badge: unread ? unread.groups.notifications + unread.groups.invites : 0,
          } as PillItem,
        ]
      : []),
  ]
})

const trail = computed<PillItem[]>(() => {
  const unread = counts.data.value
  return [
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

const profilePath = computed(() => (user.value ? `/@${user.value.username}` : ''))
const composeOpen = computed(() => composer.isOpen.value)
const size = computed(() => (props.upright ? 'size-nav-item' : 'size-11 max-[359px]:size-10'))
const item = computed(
  () =>
    `group/tip relative flex ${size.value} items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen`,
)
const tipSide = computed(() => (props.upright ? 'right' : 'top'))

function isActive(path: string): boolean {
  return composeOpen.value ? false : path === '/' ? route.path === '/' : route.path.startsWith(path)
}
</script>

<template>
  <RouterLink v-if="upright" to="/" aria-label="Pixelfed home" class="flex size-nav-item items-center justify-center">
    <img :src="markUrl" alt="" class="size-8 dark:invert" />
  </RouterLink>

  <div
    data-pill
    class="inline-flex items-center rounded-full border border-line bg-surface p-1.5 shadow-dock"
    :class="upright ? 'flex-col gap-1' : 'gap-0.5 max-[359px]:p-1'"
  >
    <RouterLink
      v-for="entry in lead"
      :key="entry.to"
      :to="entry.to"
      :aria-label="badgeLabel(entry.label, entry.badge ?? 0)"
      :aria-current="isActive(entry.to) ? 'page' : undefined"
      :class="item"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(entry.to) ? entry.activeIcon : entry.icon" :size="26" />
        <CountBadge :count="entry.badge ?? 0" ring="surface" />
      </span>
      <NavTip :label="entry.label" :side="tipSide" />
    </RouterLink>

    <button
      v-if="upright"
      type="button"
      aria-label="Compose"
      aria-haspopup="dialog"
      :aria-expanded="composeOpen"
      class="group/tip relative flex size-nav-item items-center justify-center rounded-full bg-ink text-bg transition-transform hover:scale-105 active:scale-95 motion-reduce:transition-none"
      @click="composer.open()"
    >
      <AppIcon name="add" :size="28" />
      <NavTip label="Compose" :side="tipSide" />
    </button>
    <RouterLink
      v-else
      to="/compose"
      aria-label="Compose"
      class="group/tip relative flex items-center justify-center rounded-full bg-ink text-bg"
      :class="size"
    >
      <AppIcon name="add" :size="26" />
      <NavTip label="Compose" :side="tipSide" />
    </RouterLink>

    <RouterLink
      v-for="entry in trail"
      :key="entry.to"
      :to="entry.to"
      :aria-label="badgeLabel(entry.label, entry.badge ?? 0)"
      :aria-current="isActive(entry.to) ? 'page' : undefined"
      :class="item"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(entry.to) ? entry.activeIcon : entry.icon" :size="26" />
        <CountBadge :count="entry.badge ?? 0" ring="surface" />
      </span>
      <NavTip :label="entry.label" :side="tipSide" />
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
      <NavTip label="Profile" :side="tipSide" />
    </RouterLink>
    <a v-else :href="loginUrl(route.fullPath)" aria-label="Log in" :class="item">
      <Avatar :size="28" />
      <NavTip label="Log in" :side="tipSide" />
    </a>
  </div>

  <div v-if="upright" class="relative">
    <button
      type="button"
      :aria-label="othersUnread ? 'More, new notifications in your other accounts' : 'More'"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      class="group/tip relative flex size-nav-item items-center justify-center rounded-full hover:bg-tile aria-expanded:bg-tile"
      @click="menuOpen = !menuOpen"
    >
      <AppIcon name="menu-outline" :size="26" />
      <NavTip label="More" side="right" />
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
