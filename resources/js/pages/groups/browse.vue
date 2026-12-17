<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { GroupSort } from '@/api/groups'
import AppIcon from '@/components/AppIcon.vue'
import GroupDiscoverRow from '@/components/groups/GroupDiscoverRow.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import {
  useDiscoverGroups,
  useDiscoverTopics,
  useGroupsConfig,
  useGrowingGroups,
  useRecentGroups,
} from '@/composables/useGroups'
import { useLayout } from '@/composables/useLayout'
import { appConfig } from '@/lib/config'
import type { GroupRanking, GroupScope } from '@/types/groups'
import { pluralize } from '@/utils/format'
import { rankingOf, scopeOf, topicIcon } from '@/utils/groupTopics'

const props = withDefaults(
  defineProps<{
    mode: 'topic' | 'growing' | 'recent'
    slug?: string
  }>(),
  {
    slug: '',
  },
)

const PAGE = 20

const route = useRoute()
const router = useRouter()
const { active } = useLayout()
const config = useGroupsConfig()
const topics = useDiscoverTopics(() => props.mode === 'topic')

const category = computed(() => config.data.value?.categories.find((item) => item.slug === props.slug) ?? null)
const topicCount = computed(() => topics.data.value?.find((item) => item.slug === props.slug)?.count ?? 0)
const missing = computed(() => props.mode === 'topic' && config.isSuccess.value && !category.value)

const sort = computed<GroupSort>(() => {
  const value = route.query.sort
  return value === 'active' || value === 'new' ? value : 'popular'
})
const scope = computed<GroupScope>(() => scopeOf(route.query.scope))
const by = computed<GroupRanking>(() => rankingOf(route.query.by))

const topicList = useDiscoverGroups(
  () => category.value?.id ?? null,
  sort,
  () => props.mode === 'topic' && !!category.value,
)
const growing = useGrowingGroups(scope, by, PAGE, () => props.mode === 'growing')
const recent = useRecentGroups(PAGE, () => props.mode === 'recent')

const query = computed(() => (props.mode === 'topic' ? topicList : props.mode === 'growing' ? growing : recent))
const groups = computed(() => query.value.data.value?.pages.flatMap((page) => page.data) ?? [])
const pending = computed(
  () => (props.mode === 'topic' && !category.value && !missing.value) || query.value.isPending.value,
)

const title = computed(() => {
  if (props.mode === 'growing') {
    return 'Growing this week'
  }
  if (props.mode === 'recent') {
    return 'Just started'
  }
  return category.value?.name ?? 'Topic'
})
const subtitle = computed(() => {
  if (props.mode === 'growing') {
    return `By ${by.value === 'posts' ? 'posts' : 'new members'} in the last 7 days`
  }
  if (props.mode === 'recent') {
    return `Groups started on ${appConfig.domain} in the last 30 days`
  }
  return topics.isSuccess.value ? `${pluralize(topicCount.value, 'group', 'groups')} on ${appConfig.domain}` : ''
})
const empty = computed(() => {
  if (props.mode === 'growing') {
    return scope.value === 'here' ? 'No groups to suggest here yet.' : 'No groups from other servers to suggest yet.'
  }
  if (props.mode === 'recent') {
    return 'No new groups in the last 30 days.'
  }
  return `No ${category.value?.name ?? ''} groups to suggest yet.`
})

useDocumentTitle(() => (missing.value ? 'Topic not found' : title.value))

function setQuery(key: string, value: string) {
  router.replace({ query: { ...route.query, [key]: value } })
}

const sorts: { key: GroupSort; label: string }[] = [
  { key: 'popular', label: 'Popular' },
  { key: 'active', label: 'Active' },
  { key: 'new', label: 'New' },
]
const scopes = computed<{ key: GroupScope; label: string }[]>(() => [
  { key: 'here', label: `On ${appConfig.domain}` },
  { key: 'elsewhere', label: 'Across the fediverse' },
])
const rankings: { key: GroupRanking; label: string }[] = [
  { key: 'posts', label: 'Posts' },
  { key: 'members', label: 'New members' },
]

const segment = 'inline-flex max-w-full gap-0.5 overflow-x-auto rounded-full bg-tile p-1 [scrollbar-width:none]'
const segmentButton = (on: boolean) =>
  [
    'h-8 shrink-0 rounded-full px-3.5 text-small font-semibold whitespace-nowrap',
    on ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:bg-screen' : 'text-mute hover:text-ink',
  ].join(' ')
</script>

<template>
  <div
    class="mx-auto flex w-full max-w-[720px] flex-col gap-5"
    :class="active === 'dock' ? '' : 'pt-6'"
    :data-groups-browse="mode"
  >
    <RouterLink
      :to="{ name: 'groupsDiscover' }"
      class="flex min-h-touch items-center gap-2 self-start rounded-full py-1 pr-4 pl-1 text-[15px] font-semibold hover:bg-tile"
      data-page-back
    >
      <AppIcon name="chevron-back" :size="18" class="text-mute" />
      Groups
    </RouterLink>

    <div v-if="missing" class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center">
      <AppIcon name="pricetag-outline" :size="28" class="text-mute" />
      <h1 class="font-display text-title-sm">This topic does not exist</h1>
      <RouterLink :to="{ name: 'groupsDiscover' }" class="text-small font-semibold text-accent">
        Browse groups
      </RouterLink>
    </div>

    <template v-else>
      <header class="flex items-center gap-3.5">
        <span
          v-if="mode === 'topic'"
          class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-tile"
          aria-hidden="true"
        >
          <AppIcon :name="topicIcon(slug)" :size="24" />
        </span>
        <div class="flex min-w-0 flex-col gap-0.5">
          <h1
            class="font-display"
            :class="active === 'dock' ? 'text-[28px] leading-[1.1] font-bold tracking-[-0.035em]' : 'text-display'"
          >
            {{ title }}
          </h1>
          <p v-if="subtitle" class="text-small text-mute">{{ subtitle }}</p>
        </div>
      </header>

      <div v-if="mode === 'topic'" role="radiogroup" aria-label="Sort groups" :class="[segment, 'self-start']">
        <button
          v-for="option in sorts"
          :key="option.key"
          type="button"
          role="radio"
          :aria-checked="sort === option.key"
          :class="segmentButton(sort === option.key)"
          @click="setQuery('sort', option.key)"
        >
          {{ option.label }}
        </button>
      </div>

      <div v-else-if="mode === 'growing'" class="flex flex-wrap items-center justify-between gap-3">
        <div role="radiogroup" aria-label="Where" :class="segment">
          <button
            v-for="option in scopes"
            :key="option.key"
            type="button"
            role="radio"
            :aria-checked="scope === option.key"
            :class="segmentButton(scope === option.key)"
            @click="setQuery('scope', option.key)"
          >
            {{ option.label }}
          </button>
        </div>
        <div role="radiogroup" aria-label="Rank groups by" :class="segment">
          <button
            v-for="option in rankings"
            :key="option.key"
            type="button"
            role="radio"
            :aria-checked="by === option.key"
            :class="segmentButton(by === option.key)"
            @click="setQuery('by', option.key)"
          >
            {{ option.label }}
          </button>
        </div>
      </div>

      <div v-if="pending" class="flex flex-col" aria-busy="true">
        <div v-for="index in 5" :key="index" class="flex items-center gap-3 py-3">
          <span class="size-[52px] rounded-[14px] bg-tile" />
          <span class="flex flex-1 flex-col gap-2">
            <span class="h-3 w-1/2 rounded-full bg-tile" />
            <span class="h-2.5 w-1/3 rounded-full bg-tile" />
          </span>
        </div>
      </div>

      <p v-else-if="query.isError.value" class="py-10 text-center text-mute">Groups did not load.</p>

      <p v-else-if="groups.length === 0" class="py-10 text-center text-[15px] text-mute" data-groups-browse-empty>
        {{ empty }}
      </p>

      <component :is="mode === 'growing' ? 'ol' : 'ul'" v-else class="flex flex-col">
        <li
          v-for="(group, index) in groups"
          :key="group.id"
          :class="index > 0 && mode !== 'growing' ? 'border-t border-line' : ''"
        >
          <GroupDiscoverRow
            :group="group"
            :rank="mode === 'growing' ? index + 1 : null"
            :by="mode === 'growing' ? by : null"
            :describe="mode !== 'growing'"
          />
        </li>
      </component>

      <button
        v-if="query.hasNextPage.value"
        type="button"
        class="self-center rounded-full border-[1.5px] border-ink px-5 py-2.5 text-[15px] font-semibold disabled:opacity-40"
        :disabled="query.isFetchingNextPage.value"
        @click="query.fetchNextPage()"
      >
        {{ query.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
      </button>
    </template>
  </div>
</template>
