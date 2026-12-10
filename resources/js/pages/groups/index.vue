<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupDiscover from '@/components/groups/GroupDiscover.vue'
import GroupFeedLayoutPicker from '@/components/groups/GroupFeedLayoutPicker.vue'
import GroupFeedSidebar from '@/components/groups/GroupFeedSidebar.vue'
import GroupInvitesList from '@/components/groups/GroupInvitesList.vue'
import GroupNotificationsList from '@/components/groups/GroupNotificationsList.vue'
import GroupPills from '@/components/groups/GroupPills.vue'
import GroupPostList from '@/components/groups/GroupPostList.vue'
import GroupRemoteJoinModal from '@/components/groups/GroupRemoteJoinModal.vue'
import GroupSearch from '@/components/groups/GroupSearch.vue'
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
import { useLayout } from '@/composables/useLayout'
import { appConfig } from '@/lib/config'
import type { GroupFeedLayout } from '@/types/groups'
import { groupRoute } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    tab?: 'discover' | 'yours' | 'feed' | 'invites' | 'notifications'
  }>(),
  {
    tab: 'discover',
  },
)

const { active, isCompact } = useLayout()
const route = useRoute()
const router = useRouter()
const guest = appConfig.guest
const config = useGroupsConfig()
const mine = useMyGroups(() => !guest && props.tab === 'feed')
const yours = useYourGroups('', !guest)

const discover = useDiscoverGroups(null, 'popular', () => props.tab === 'feed')
const feedGroup = computed(() => {
  const value = route.query.group
  return props.tab === 'feed' && typeof value === 'string' && /^\d+$/.test(value) ? value : null
})
const feed = useGroupsFeed(() => props.tab === 'feed', feedGroup)
const feedLayout = useGroupsFeedLayout(() => !guest && props.tab === 'feed')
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

const pills = computed(() => [
  { key: 'discover', label: 'Discover', to: { name: 'groups' }, active: props.tab === 'discover' },
  { key: 'yours', label: 'Your groups', to: { name: 'groupsYours' }, active: props.tab === 'yours', dot: hasNew.value },
  { key: 'feed', label: 'Your feed', to: { name: 'groupsFeed' }, active: props.tab === 'feed' },
  {
    key: 'invites',
    label: 'Invites',
    to: { name: 'groupsInvites' },
    active: props.tab === 'invites',
    badge: counts.data.value?.invites ?? 0,
  },
  {
    key: 'notifications',
    label: 'Notifications',
    to: { name: 'groupsNotifications' },
    active: props.tab === 'notifications',
    badge: props.tab === 'notifications' ? 0 : (counts.data.value?.notifications ?? 0),
  },
])
</script>

<template>
  <GroupUnavailable
    v-if="config.isError.value"
    :error="config.error.value"
    title="Groups are not available on this server"
  />

  <div v-else class="@container/groups flex flex-col" :class="active === 'dock' ? 'gap-5' : 'gap-6 pt-8'">
    <header class="flex items-center gap-2">
      <h1
        class="flex-1 font-display"
        :class="active === 'dock' ? 'text-[30px] leading-[1.08] font-bold tracking-[-0.035em]' : 'text-display'"
      >
        Groups
      </h1>
      <template v-if="canCreate">
        <RouterLink
          v-if="active === 'dock'"
          :to="{ name: 'groupsCreate' }"
          aria-label="Create group"
          class="flex size-touch items-center justify-center rounded-full bg-ink text-bg"
        >
          <AppIcon name="add" :size="22" />
        </RouterLink>
        <RouterLink
          v-else
          :to="{ name: 'groupsCreate' }"
          class="inline-flex h-touch items-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
        >
          Create group
        </RouterLink>
      </template>
    </header>

    <div v-if="!guest" class="flex gap-3" :class="active === 'dock' ? 'flex-col' : 'items-start'">
      <GroupPills label="Groups sections" :items="pills" />
      <GroupFeedLayoutPicker
        v-if="tab === 'feed' && myGroups.length"
        :model-value="layout"
        :options="layoutOptions"
        :class="active === 'dock' ? 'self-end' : 'ml-auto'"
        @update:model-value="pickLayout"
      />
    </div>

    <section
      v-if="myGroups.length && tab === 'feed'"
      aria-label="Your groups"
      class="-mx-1 flex [scrollbar-width:none] gap-3.5 overflow-x-auto px-1 pb-1 dock:-mr-4"
      :class="tab === 'feed' && sidebar ? '@4xl/groups:hidden' : ''"
    >
      <RouterLink
        v-for="group in myGroups"
        :key="group.id"
        :to="groupRoute(group.id)"
        class="flex shrink-0 flex-col items-center gap-1.5"
        :class="active === 'dock' ? 'w-[72px]' : 'w-[84px]'"
      >
        <GroupAvatar :src="group.avatar" :name="group.name" :size="active === 'dock' ? 60 : 72" />
        <span class="line-clamp-2 w-full text-center text-caption leading-[1.25] font-semibold">{{ group.name }}</span>
      </RouterLink>
    </section>

    <template v-if="tab === 'discover'">
      <GroupSearch v-model="search" :federation="canFederate && !guest" @join="joining = true" />
      <GroupDiscover v-if="!searching" :can-create="canCreate" />
    </template>

    <GroupRemoteJoinModal v-if="joining" @close="joining = false" />

    <GroupYoursList v-if="tab === 'yours'" :can-create="canCreate" />

    <GroupInvitesList v-else-if="tab === 'invites'" />

    <GroupNotificationsList v-else-if="tab === 'notifications'" />

    <template v-else-if="tab === 'feed'">
      <div
        v-if="mine.isSuccess.value && myGroups.length === 0"
        class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
      >
        <AppIcon name="people-outline" :size="32" class="text-mute" />
        <p class="font-semibold">Posts from your groups show up here</p>
        <p class="max-w-[340px] text-small text-pretty text-mute">
          Join a group or two and catch up on everything in one place.
        </p>
        <RouterLink :to="{ name: 'groups' }" class="mt-2 text-small font-semibold text-accent">
          Discover groups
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
            <span class="min-w-0 flex-1 truncate text-[15px]">
              Only posts from
              <strong class="font-semibold">{{ filteredGroup?.name ?? 'one group' }}</strong>
            </span>
            <RouterLink
              :to="groupRoute(feedGroup)"
              class="shrink-0 px-2 text-small font-semibold hover:underline dock:hidden"
            >
              Open group
            </RouterLink>
            <button
              type="button"
              class="inline-flex h-9 shrink-0 items-center rounded-full bg-surface px-4 text-[14px] font-semibold dark:bg-screen"
              @click="filterFeed(null)"
            >
              Show all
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
            :empty="feedGroup ? 'Nothing new in this group yet.' : 'Nothing new in your groups yet.'"
            @more="feed.fetchNextPage()"
          />
        </div>

        <GroupFeedSidebar
          v-if="sidebar"
          :groups="myGroups"
          :popular="popularGroups"
          :selected="feedGroup"
          :loading="mine.isPending.value"
          class="sticky top-6 hidden max-h-[calc(100dvh-3rem)] shrink-0 [scrollbar-width:none] overflow-y-auto @4xl/groups:flex"
          @select="filterFeed"
        />
      </div>
    </template>
  </div>
</template>
