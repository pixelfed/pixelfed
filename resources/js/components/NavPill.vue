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
import { useDiscoverInNav, useNavItems } from '@/composables/useNavItems'
import { useSession } from '@/composables/useSession'
import { useOwnStory } from '@/composables/useStoryRing'
import { loginUrl } from '@/lib/auth'
import { brand } from '@/lib/brand'
import { NAV_LABELS } from '@/lib/navigation'
import { badgeLabel } from '@/utils/format'

const props = defineProps<{ upright: boolean }>()

const route = useRoute()
const { user } = useSession()
const ownStory = useOwnStory()
const composer = useComposeModal()
const menuOpen = ref(false)
const { othersUnread } = useLinkedAccounts()
const { items } = useNavItems()
const discover = useDiscoverInNav()

const lead = computed(() =>
  items.value.filter(
    (entry) =>
      ['home', 'discover', 'groups'].includes(entry.key) ||
      ((props.upright || !discover.value) && entry.key === 'search'),
  ),
)
const trail = computed(() => items.value.filter((entry) => entry.key === 'messages' || entry.key === 'notifications'))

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
  <RouterLink
    v-if="upright"
    to="/"
    :aria-label="NAV_LABELS.pixelfedHome"
    class="flex size-nav-item items-center justify-center"
  >
    <span v-if="brand.logo === 'none'" class="font-display text-[24px] font-bold">{{ brand.letter }}</span>
    <BrandLogo v-else class="size-8" />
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
      :aria-label="badgeLabel(entry.label, entry.badge)"
      :aria-current="isActive(entry.to) ? 'page' : undefined"
      :class="item"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(entry.to) ? entry.activeIcon : entry.icon" :size="26" />
        <CountBadge :count="entry.badge" ring="surface" />
      </span>
      <NavTip :label="entry.label" :side="tipSide" />
    </RouterLink>

    <button
      v-if="upright"
      type="button"
      :aria-label="NAV_LABELS.create"
      aria-haspopup="dialog"
      :aria-expanded="composeOpen"
      class="group/tip relative flex size-nav-item items-center justify-center rounded-full bg-primary text-on-primary transition-transform hover:scale-105 active:scale-95 motion-reduce:transition-none"
      @click="composer.open()"
    >
      <AppIcon name="add" :size="28" />
      <NavTip :label="NAV_LABELS.create" :side="tipSide" />
    </button>
    <RouterLink
      v-else
      to="/compose"
      :aria-label="NAV_LABELS.create"
      class="group/tip relative flex items-center justify-center rounded-full bg-primary text-on-primary"
      :class="size"
    >
      <AppIcon name="add" :size="26" />
      <NavTip :label="NAV_LABELS.create" :side="tipSide" />
    </RouterLink>

    <RouterLink
      v-for="entry in trail"
      :key="entry.to"
      :to="entry.to"
      :aria-label="badgeLabel(entry.label, entry.badge)"
      :aria-current="isActive(entry.to) ? 'page' : undefined"
      :class="item"
    >
      <span class="relative flex">
        <AppIcon :name="isActive(entry.to) ? entry.activeIcon : entry.icon" :size="26" />
        <CountBadge :count="entry.badge" ring="surface" />
      </span>
      <NavTip :label="entry.label" :side="tipSide" />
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
      <NavTip :label="NAV_LABELS.profile" :side="tipSide" />
    </RouterLink>
    <a v-else :href="loginUrl(route.fullPath)" :aria-label="NAV_LABELS.login" :class="item">
      <Avatar :size="28" />
      <NavTip :label="NAV_LABELS.login" :side="tipSide" />
    </a>
  </div>

  <div v-if="upright" class="relative">
    <button
      type="button"
      :aria-label="othersUnread ? NAV_LABELS.moreUnread : NAV_LABELS.more"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      class="group/tip relative flex size-nav-item items-center justify-center rounded-full hover:bg-tile aria-expanded:bg-tile"
      @click="menuOpen = !menuOpen"
    >
      <AppIcon name="menu-outline" :size="26" />
      <NavTip :label="NAV_LABELS.more" side="right" />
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
