<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import CountBadge from '@/components/CountBadge.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupDiscover from '@/components/groups/GroupDiscover.vue'
import GroupFeedLayoutPicker from '@/components/groups/GroupFeedLayoutPicker.vue'
import GroupFeedSidebar from '@/components/groups/GroupFeedSidebar.vue'
import GroupInvitesList from '@/components/groups/GroupInvitesList.vue'
import GroupNotificationsList from '@/components/groups/GroupNotificationsList.vue'
import GroupPostList from '@/components/groups/GroupPostList.vue'
import GroupRemoteJoinModal from '@/components/groups/GroupRemoteJoinModal.vue'
import GroupSearch from '@/components/groups/GroupSearch.vue'
import GroupTabs from '@/components/groups/GroupTabs.vue'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
import GroupYoursList from '@/components/groups/GroupYoursList.vue'
import { useGroupCounts } from '@/composables/useGroupAdmin'
import {
  FEED_LAYOUTS,
  useDiscoverGroups,
  useGroupsConfig,
  useGroupsFeed,
  useGroupsFeedLayout,
  useMyGroups,
  useUpdateGroupsFeedLayout,
  useYourGroups,
} from '@/composables/useGroups'
import { useGroupsPrefs, type GroupsStartTab } from '@/composables/useGroupsPrefs'
import { useLayout } from '@/composables/useLayout'
import { appConfig } from '@/lib/config'
import type { GroupFeedLayout } from '@/types/groups'
import { badgeLabel } from '@/utils/format'
import { groupRoute } from '@/utils/groups'
import type { IconName } from '@/utils/ionicons'
const { t } = useI18n()

type GroupsTab = GroupsStartTab | 'notifications'

const props = withDefaults(
  defineProps<{
    tab?: GroupsTab | 'start'
  }>(),
  {
    tab: 'start',
  },
)

const { active, isCompact } = useLayout()
const route = useRoute()
const router = useRouter()
const guest = appConfig.guest
const config = useGroupsConfig()
const prefs = useGroupsPrefs()
const yours = useYourGroups('', !guest)

const hasGroups = computed(() => (yours.data.value?.pages[0]?.data?.length ?? 0) > 0)
const startShows = computed<GroupsStartTab>(() =>
  guest || (prefs.start.value !== 'discover' && yours.isSuccess.value && !hasGroups.value)
    ? 'discover'
    : prefs.start.value,
)
const resolving = computed(
  () => props.tab === 'start' && !guest && prefs.start.value !== 'discover' && yours.isPending.value,
)
const shown = computed<GroupsTab>(() => (props.tab === 'start' ? startShows.value : props.tab))

const mine = useMyGroups(() => !guest && shown.value === 'feed')
const discover = useDiscoverGroups(null, 'popular', () => shown.value === 'feed')
const feedGroup = computed(() => {
  const value = route.query.group
  return shown.value === 'feed' && typeof value === 'string' && /^\d+$/.test(value) ? value : null
})
const feed = useGroupsFeed(() => shown.value === 'feed', feedGroup)
const feedLayout = useGroupsFeedLayout(() => !guest && shown.value === 'feed')
const saveLayout = useUpdateGroupsFeedLayout()
const search = ref(typeof route.query.q === 'string' ? route.query.q.slice(0, 100) : '')
watch(
  () => route.query.q,
  (value) => {
    if (typeof value === 'string') {
      search.value = value.slice(0, 100)
    }
  },
)
const joining = ref(false)

const counts = useGroupCounts(!guest)
const bellCount = computed(() => (counts.data.value?.notifications ?? 0) + (counts.data.value?.invites ?? 0))
const invitesWaiting = computed(() => (counts.data.value?.invites ?? 0) > 0)

const myGroups = computed(() => mine.data.value?.pages.flatMap((page) => page.data) ?? [])
const hasNew = computed(
  () => yours.data.value?.pages[0]?.data?.some((group) => (group.activity?.new_posts ?? 0) > 0) ?? false,
)
const discovered = computed(() => discover.data.value?.pages.flatMap((page) => page.data) ?? [])
const canCreate = computed(() => !!config.data.value?.can_create)
const canFederate = computed(() => !!config.data.value?.federation)
const searching = computed(() => search.value.trim().length >= 2)

const PHONE_LAYOUTS: GroupFeedLayout[] = ['column', 'compact']
const chosenLayout = computed<GroupFeedLayout>(() => feedLayout.data.value?.layout ?? 'column')
const layout = computed<GroupFeedLayout>(() =>
  isCompact.value && !PHONE_LAYOUTS.includes(chosenLayout.value) ? 'column' : chosenLayout.value,
)
const layoutOptions = computed(() => (isCompact.value ? PHONE_LAYOUTS : FEED_LAYOUTS))
const variant = computed(() => (layout.value === 'compact' ? 'compact' : layout.value === 'cards' ? 'cards' : 'full'))
const sidebar = computed(() => layout.value === 'sidebar')
const filteredGroup = computed(() => myGroups.value.find((group) => group.id === feedGroup.value) ?? null)
const popularGroups = computed(() =>
  discovered.value
    .filter((group) => !group.self?.is_member && !group.self?.requested && !group.self?.rejected)
    .slice(0, 3),
)

function pickLayout(value: GroupFeedLayout) {
  if (value !== chosenLayout.value) {
    saveLayout.mutate(value)
  }
}

function filterFeed(group: string | null) {
  router.replace({ name: 'groupsFeed', query: group ? { group } : {} })
}

const TAB_ROUTES: Record<GroupsStartTab, string> = {
  feed: 'groupsFeed',
  yours: 'groupsYours',
  discover: 'groupsDiscover',
}

const TABS: { key: GroupsStartTab; label: string; icon: IconName; activeIcon: IconName }[] = [
  { key: 'discover', label: 'webui.groups.index_page.tab_discover', icon: 'compass-outline', activeIcon: 'compass' },
  { key: 'feed', label: 'webui.groups.index_page.tab_feed', icon: 'newspaper-outline', activeIcon: 'newspaper' },
  { key: 'yours', label: 'webui.groups.index_page.tab_yours', icon: 'people-outline', activeIcon: 'people' },
]

const tabs = computed(() =>
  TABS.map((item) => ({
    ...item,
    label: t(item.label),
    to: { name: item.key === startShows.value ? 'groups' : TAB_ROUTES[item.key] },
    active: shown.value === item.key,
    dot: item.key === 'yours' && hasNew.value,
  })),
)

const titleClass = computed(() =>
  active.value === 'dock' ? 'text-[30px] leading-[1.08] font-bold tracking-[-0.035em]' : 'text-display',
)
</script>

<template>
  <GroupUnavailable
    v-if="config.isError.value"
    :error="config.error.value"
    :title="t('webui.groups.index_page.unavailable_title')"
  />

  <div v-else class="@container/groups flex flex-col" :class="active === 'dock' ? 'gap-5' : 'gap-6 pt-8'">
    <header v-if="shown === 'notifications'" class="flex items-center gap-2" data-groups-notifications-head>
      <RouterLink
        :to="{ name: 'groups' }"
        :aria-label="t('webui.groups.index_page.back_label')"
        class="-ml-2.5 flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
        data-page-back
      >
        <AppIcon name="chevron-back" :size="24" />
      </RouterLink>
      <h1 class="min-w-0 flex-1 truncate font-display" :class="titleClass">
        {{ t('webui.groups.index_page.notifications_title') }}
      </h1>
      <RouterLink
        :to="{ name: 'groupsPreferences' }"
        :aria-label="t('webui.groups.index_page.settings_label')"
        class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile hover:bg-hover"
        data-groups-settings-link
      >
        <AppIcon name="settings-outline" :size="21" />
      </RouterLink>
    </header>

    <header v-else class="flex items-center gap-2">
      <h1 class="flex-1 font-display" :class="titleClass">{{ t('webui.groups.index_page.title') }}</h1>
      <RouterLink
        v-if="!guest"
        :to="{ name: 'groupsPreferences' }"
        :aria-label="t('webui.groups.index_page.settings_label')"
        class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile hover:bg-hover"
        data-groups-settings-link
      >
        <AppIcon name="settings-outline" :size="21" />
      </RouterLink>
      <RouterLink
        v-if="!guest"
        :to="{ name: 'groupsNotifications' }"
        :aria-label="badgeLabel(t('webui.groups.index_page.bell_label'), bellCount)"
        class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile hover:bg-hover"
        data-groups-bell
      >
        <span class="relative flex">
          <AppIcon name="notifications-outline" :size="22" />
          <CountBadge :count="bellCount" />
        </span>
      </RouterLink>
      <template v-if="canCreate">
        <RouterLink
          v-if="active === 'dock'"
          :to="{ name: 'groupsCreate' }"
          :aria-label="t('webui.groups.index_page.create_group')"
          class="flex size-touch items-center justify-center rounded-full bg-ink text-bg"
        >
          <AppIcon name="add" :size="22" />
        </RouterLink>
        <RouterLink
          v-else
          :to="{ name: 'groupsCreate' }"
          class="inline-flex h-touch items-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
        >
          {{ t('webui.groups.index_page.create_group') }}
        </RouterLink>
      </template>
    </header>

    <template v-if="shown === 'notifications'">
      <GroupInvitesList v-if="invitesWaiting" embedded />
      <GroupNotificationsList />
    </template>

    <template v-else>
      <div v-if="!guest" class="flex gap-3" :class="active === 'dock' ? 'flex-col' : 'items-start'">
        <GroupTabs :label="t('webui.groups.index_page.tabs_label')" :items="tabs" />
        <GroupFeedLayoutPicker
          v-if="shown === 'feed' && myGroups.length"
          :model-value="layout"
          :options="layoutOptions"
          :class="active === 'dock' ? 'self-end' : 'ml-auto'"
          @update:model-value="pickLayout"
        />
      </div>

      <div v-if="resolving" class="flex flex-col gap-4" aria-busy="true" data-groups-resolving>
        <div class="flex gap-3.5">
          <span v-for="index in 4" :key="index" class="size-[60px] shrink-0 rounded-2xl bg-tile" />
        </div>
        <span class="h-[280px] rounded-tile bg-tile" />
      </div>

      <template v-else>
        <section
          v-if="myGroups.length && shown === 'feed'"
          :aria-label="t('webui.groups.index_page.tab_yours')"
          class="-mx-1 flex [scrollbar-width:none] gap-3.5 overflow-x-auto px-1 pb-1 dock:-mr-4"
          :class="sidebar ? '@4xl/groups:hidden' : ''"
        >
          <RouterLink
            v-for="group in myGroups"
            :key="group.id"
            :to="groupRoute(group.id)"
            class="flex shrink-0 flex-col items-center gap-1.5"
            :class="active === 'dock' ? 'w-[72px]' : 'w-[84px]'"
          >
            <GroupAvatar :src="group.avatar" :name="group.name" :size="active === 'dock' ? 60 : 72" />
            <span class="line-clamp-2 w-full text-center text-caption leading-[1.25] font-semibold">
              {{ group.name }}
            </span>
          </RouterLink>
        </section>

        <template v-if="shown === 'discover'">
          <GroupSearch v-model="search" :federation="canFederate && !guest" @join="joining = true" />
          <GroupDiscover v-if="!searching" :can-create="canCreate" />
        </template>

        <GroupRemoteJoinModal v-if="joining" @close="joining = false" />

        <GroupYoursList v-if="shown === 'yours'" :can-create="canCreate" />

        <template v-else-if="shown === 'feed'">
          <div
            v-if="mine.isSuccess.value && myGroups.length === 0"
            class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
          >
            <AppIcon name="people-outline" :size="32" class="text-mute" />
            <p class="font-semibold">{{ t('webui.groups.index_page.feed_empty_title') }}</p>
            <p class="max-w-[340px] text-small text-pretty text-mute">
              {{ t('webui.groups.index_page.feed_empty_hint') }}
            </p>
            <RouterLink :to="{ name: 'groupsDiscover' }" class="mt-2 text-small font-semibold text-accent">
              {{ t('webui.groups.index_page.discover_groups') }}
            </RouterLink>
          </div>

          <div v-else class="flex items-start gap-9" data-group-feed :data-feed-layout-active="layout">
            <div
              class="flex w-full min-w-0 flex-col gap-4"
              :class="layout === 'column' ? 'mx-auto max-w-[600px]' : sidebar ? 'flex-1' : ''"
            >
              <div
                v-if="feedGroup"
                class="flex items-center gap-3 rounded-2xl bg-tile py-2 pr-2 pl-3"
                data-group-feed-filter
              >
                <GroupAvatar :src="filteredGroup?.avatar ?? null" :name="filteredGroup?.name ?? ''" :size="32" />
                <I18nT
                  keypath="webui.groups.index_page.filter_label"
                  tag="span"
                  scope="global"
                  class="min-w-0 flex-1 truncate text-[15px]"
                >
                  <template #name>
                    <strong class="font-semibold">
                      {{ filteredGroup?.name ?? t('webui.groups.index_page.filter_fallback') }}
                    </strong>
                  </template>
                </I18nT>
                <RouterLink
                  :to="groupRoute(feedGroup)"
                  class="shrink-0 px-2 text-small font-semibold hover:underline dock:hidden"
                >
                  {{ t('webui.common.open_group') }}
                </RouterLink>
                <button
                  type="button"
                  class="inline-flex h-9 shrink-0 items-center rounded-full bg-surface px-4 text-[14px] font-semibold dark:bg-screen"
                  @click="filterFeed(null)"
                >
                  {{ t('webui.groups.index_page.show_all') }}
                </button>
              </div>

              <GroupPostList
                :pages="feed.data.value?.pages"
                :pending="feed.isPending.value"
                :error="feed.isError.value"
                :has-next="feed.hasNextPage.value"
                :fetching-next="feed.isFetchingNextPage.value"
                :variant="variant"
                can-interact
                can-comment
                show-group
                :empty="feedGroup ? t('webui.groups.index_page.empty_group') : t('webui.groups.index_page.empty_feed')"
                @more="feed.fetchNextPage()"
              />
            </div>

            <GroupFeedSidebar
              v-if="sidebar"
              :groups="myGroups"
              :popular="popularGroups"
              :selected="feedGroup"
              :loading="mine.isPending.value"
              class="sticky top-[calc(var(--pin-top,0px)+1.5rem)] hidden max-h-[calc(100dvh-3rem-var(--pin-top,0px))] shrink-0 [scrollbar-width:none] overflow-y-auto @4xl/groups:flex"
              @select="filterFeed"
            />
          </div>
        </template>
      </template>
    </template>
  </div>
</template>
