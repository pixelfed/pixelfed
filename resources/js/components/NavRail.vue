<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import CountBadge from '@/components/CountBadge.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import NavTip from '@/components/NavTip.vue'
import StoryRing from '@/components/StoryRing.vue'
import { useComposeModal } from '@/composables/useCompose'
import { useLinkedAccounts } from '@/composables/useLinkedAccounts'
import { useNavItems, useNavLabels } from '@/composables/useNavItems'
import { useSession } from '@/composables/useSession'
import { useOwnStory } from '@/composables/useStoryRing'
import { loginUrl } from '@/lib/auth'
import { brand } from '@/lib/brand'
import { NAV_LABELS } from '@/lib/navigation'
import { badgeLabel } from '@/utils/format'

const route = useRoute()
const { user } = useSession()
const ownStory = useOwnStory()
const { items } = useNavItems()
const { labels } = useNavLabels()
const menuOpen = ref(false)
const { othersUnread } = useLinkedAccounts()
const composer = useComposeModal()

const tile = computed(() =>
  labels.value
    ? 'group/nav flex min-h-[60px] w-full min-w-nav-tile max-w-nav-tile-max shrink-0 flex-col items-center justify-center gap-1 rounded-2xl px-1 py-2 text-ink outline-offset-2 hover:bg-tile aria-[current=page]:bg-tile aria-expanded:bg-tile'
    : 'group/tip relative flex size-nav-item shrink-0 items-center justify-center rounded-2xl text-ink hover:bg-tile aria-[current=page]:bg-tile aria-expanded:bg-tile',
)
const label =
  'max-w-full text-center text-[10px] leading-3 font-medium tracking-normal text-balance hyphens-auto text-mute [overflow-wrap:anywhere] group-hover/nav:text-ink group-aria-[current=page]/nav:font-semibold group-aria-[current=page]/nav:text-ink group-aria-expanded/nav:text-ink'
const iconSize = computed(() => (labels.value ? 24 : 26))

const profilePath = computed(() => (user.value ? `/@${user.value.username}` : ''))
const composeOpen = computed(() => composer.isOpen.value)

function isActive(path: string): boolean {
  return composeOpen.value ? false : path === '/' ? route.path === '/' : route.path.startsWith(path)
}
</script>

<template>
  <RouterLink
    to="/"
    :aria-label="NAV_LABELS.pixelfedHome"
    class="flex h-nav-item shrink-0 items-center justify-center"
    :class="labels ? 'w-full' : 'w-nav-item'"
  >
    <span v-if="brand.logo === 'none'" class="font-display text-[24px] font-bold">{{ brand.letter }}</span>
    <BrandLogo v-else surface="bar" class="size-8" />
  </RouterLink>

  <div
    class="mt-3 flex flex-col"
    :class="
      labels
        ? 'min-h-0 w-full [scrollbar-width:none] items-stretch gap-1 overflow-y-auto px-1.5 py-1'
        : 'items-center gap-2'
    "
  >
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      :aria-label="badgeLabel(item.label, item.badge)"
      :aria-current="isActive(item.to) ? 'page' : undefined"
      :class="tile"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(item.to) ? item.activeIcon : item.icon" :size="iconSize" />
        <CountBadge :count="item.badge" />
      </span>
      <span v-if="labels" :class="label">{{ item.label }}</span>
      <NavTip v-else :label="item.label" />
    </RouterLink>

    <button
      v-if="labels"
      type="button"
      aria-haspopup="dialog"
      :aria-expanded="composeOpen"
      :class="tile"
      class="min-h-[68px]"
      @click="composer.open()"
    >
      <span
        class="flex h-9 w-10 items-center justify-center rounded-[10px] bg-primary text-on-primary transition-colors duration-150 group-hover/nav:bg-primary/85 motion-reduce:transition-none"
      >
        <AppIcon name="camera-outline" :size="22" />
      </span>
      <span :class="label">{{ NAV_LABELS.create }}</span>
    </button>
    <button
      v-else
      type="button"
      :aria-label="NAV_LABELS.create"
      aria-haspopup="dialog"
      :aria-expanded="composeOpen"
      class="group/tip relative flex size-nav-item shrink-0 items-center justify-center rounded-2xl bg-primary text-on-primary transition-[background-color,box-shadow] duration-150 hover:bg-primary/85 aria-expanded:ring-2 aria-expanded:ring-primary aria-expanded:ring-offset-2 aria-expanded:ring-offset-bg motion-reduce:transition-none"
      @click="composer.open()"
    >
      <AppIcon name="camera-outline" :size="26" />
      <NavTip :label="NAV_LABELS.create" />
    </button>

    <RouterLink
      v-if="user"
      :to="profilePath"
      :aria-label="labels ? undefined : NAV_LABELS.profile"
      :aria-current="isActive(profilePath) ? 'page' : undefined"
      :class="tile"
    >
      <StoryRing :kind="ownStory?.kind" :count="ownStory?.count" :size="labels ? 26 : 28">
        <Avatar :src="user.avatar" :name="user.username" :size="labels ? 26 : 28" />
      </StoryRing>
      <span v-if="labels" :class="label">{{ NAV_LABELS.profile }}</span>
      <NavTip v-else :label="NAV_LABELS.profile" />
    </RouterLink>
    <a v-else :href="loginUrl(route.fullPath)" :aria-label="labels ? undefined : NAV_LABELS.login" :class="tile">
      <Avatar :size="labels ? 26 : 28" />
      <span v-if="labels" :class="label">{{ NAV_LABELS.login }}</span>
      <NavTip v-else :label="NAV_LABELS.login" />
    </a>
  </div>

  <div class="relative" :class="labels ? 'w-full px-1.5' : ''">
    <button
      type="button"
      :aria-label="othersUnread ? NAV_LABELS.moreUnread : labels ? undefined : NAV_LABELS.more"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      :class="tile"
      @click="menuOpen = !menuOpen"
    >
      <span class="relative flex">
        <AppIcon name="menu-outline" :size="iconSize" />
        <span
          v-if="othersUnread"
          aria-hidden="true"
          data-other-accounts-unread
          class="absolute -top-0.5 -right-1 size-2.5 rounded-full bg-like ring-2 ring-bg"
        />
      </span>
      <span v-if="labels" :class="label">{{ NAV_LABELS.more }}</span>
      <NavTip v-else :label="NAV_LABELS.more" />
    </button>
    <MoreMenu v-if="menuOpen" placement="right-end" @close="menuOpen = false" />
  </div>
</template>
