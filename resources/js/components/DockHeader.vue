<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watchEffect } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import CountBadge from '@/components/CountBadge.vue'
import FeedSwitcher from '@/components/FeedSwitcher.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import { useHeaderBack } from '@/composables/useHeaderBack'
import { useLinkedAccounts } from '@/composables/useLinkedAccounts'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useUnreadCounts } from '@/composables/useUnreadCounts'
import { useWideLogo } from '@/composables/useWideLogo'
import { brand } from '@/lib/brand'
import { NAV_LABELS } from '@/lib/navigation'
import { badgeLabel } from '@/utils/format'

withDefaults(defineProps<{ more?: boolean }>(), { more: false })

const route = useRoute()
const wide = useWideLogo('bar')
const { config } = useSiteConfig()
const menuOpen = ref(false)
const { othersUnread } = useLinkedAccounts()
const counts = useUnreadCounts()
const groupBadge = computed(() => {
  const groups = counts.data.value?.groups
  return groups ? groups.notifications + groups.invites : 0
})
const messageBadge = computed(() => counts.data.value?.messages.primary ?? 0)

const isHome = computed(() => route.name === 'home')
const onMessages = computed(() => route.name === 'messages')
const onGroups = computed(() => route.path.startsWith('/groups'))
const groupsEnabled = computed(() => !!config.value?.features?.groups)
const title = computed(() => (typeof route.meta.title === 'string' ? route.meta.title : ''))
const { show: showBack, heading, go: goBack } = useHeaderBack()

watchEffect(() => {
  if (showBack.value) {
    document.documentElement.dataset.hasHeaderBack = ''
  } else {
    delete document.documentElement.dataset.hasHeaderBack
  }
})

onBeforeUnmount(() => {
  delete document.documentElement.dataset.hasHeaderBack
})
</script>

<template>
  <template v-if="showBack">
    <button
      type="button"
      aria-label="Back"
      class="-ml-2.5 flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
      data-header-back
      @click="goBack"
    >
      <AppIcon name="chevron-back" :size="26" />
    </button>
    <span class="min-w-0 flex-1 truncate pl-1 font-display text-title-sm" data-header-title>{{ heading }}</span>
  </template>

  <template v-else>
    <RouterLink
      to="/"
      :aria-label="NAV_LABELS.pixelfedHome"
      class="flex h-touch min-w-touch items-center gap-2 font-display text-[19px] font-bold tracking-[-0.03em]"
    >
      <img
        v-if="wide"
        :src="wide.src"
        :width="wide.width"
        :height="wide.height"
        alt=""
        class="h-7 w-auto max-w-28 object-contain object-left sm:max-w-44"
      />
      <template v-else>
        <BrandLogo surface="bar" class="size-[30px]" />
        <span class="max-w-28 truncate sm:max-w-44" :class="brand.logo === 'none' ? '' : 'hidden sm:block'">
          {{ brand.name }}
        </span>
      </template>
    </RouterLink>

    <FeedSwitcher v-if="isHome" size="sm" align="center" />
    <span v-else class="font-display text-title-sm">{{ title }}</span>
  </template>

  <div v-if="more" class="relative -mr-2.5">
    <button
      type="button"
      :aria-label="othersUnread ? 'More, new notifications in your other accounts' : 'More'"
      aria-haspopup="menu"
      :aria-expanded="menuOpen"
      class="relative flex size-touch items-center justify-center rounded-full hover:bg-tile aria-expanded:bg-tile"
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
    <MoreMenu v-if="menuOpen" placement="bottom-end" @close="menuOpen = false" />
  </div>

  <div v-else class="-mr-2.5 flex items-center gap-1">
    <RouterLink
      v-if="groupsEnabled"
      to="/groups"
      :aria-label="badgeLabel('Groups', groupBadge)"
      :aria-current="onGroups ? 'page' : undefined"
      class="flex size-touch items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen"
    >
      <span class="relative flex">
        <AppIcon :name="onGroups ? 'people' : 'people-outline'" :size="26" />
        <CountBadge :count="groupBadge" />
      </span>
    </RouterLink>
    <RouterLink
      to="/messages"
      :aria-label="badgeLabel('Messages', messageBadge)"
      :aria-current="onMessages ? 'page' : undefined"
      class="flex size-touch items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen"
    >
      <span class="relative flex">
        <AppIcon :name="onMessages ? 'paper-plane' : 'paper-plane-outline'" :size="26" />
        <CountBadge :count="messageBadge" />
      </span>
    </RouterLink>
  </div>
</template>
