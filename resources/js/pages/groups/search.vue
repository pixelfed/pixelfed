<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import ChoiceChips from '@/components/ChoiceChips.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupGate from '@/components/groups/GroupGate.vue'
import GroupSearchResult from '@/components/groups/GroupSearchResult.vue'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useGroup, useGroupPostSearch, useGroupTopics } from '@/composables/useGroups'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useRecentGroupSearches } from '@/composables/useRecentGroupSearches'
import { useSession } from '@/composables/useSession'
import { primaryButton } from '@/utils/form'
import { formatCount } from '@/utils/format'
import {
  GROUP_SEARCH_RANGES,
  GROUP_SEARCH_SORTS,
  groupAskRoute,
  groupSearchRoute,
  readSearchParams,
  searchLock,
  searchTerms,
  type GroupSearchParams,
  type GroupSearchRange,
  type GroupSearchSort,
} from '@/utils/groupSearch'
import { groupRoute, groupTakesTitles, groupTopicRoute } from '@/utils/groups'
const { t } = useI18n()

const props = defineProps<{
  id: string
}>()

const route = useRoute()
const router = useRouter()
const { active } = useLayout()
const { user } = useSession()
const query = useGroup(() => props.id)
const recent = useRecentGroupSearches(() => props.id)

const initial = readSearchParams(route.query)
const draft = ref(initial.q)
const sort = ref<GroupSearchSort>(initial.sort)
const range = ref<GroupSearchRange>(initial.range)
const photos = ref(initial.photos)
const typed = useDebounced(draft, 350)
const input = ref<HTMLInputElement | null>(null)
const sentinel = ref<HTMLElement | null>(null)

const group = computed(() => query.data.value)
const lock = computed(() => searchLock(group.value, user.value))
const allowed = computed(() => !!group.value && !lock.value)
const params = computed<GroupSearchParams>(() => ({
  q: typed.value.trim(),
  sort: sort.value,
  range: range.value,
  photos: photos.value,
}))
const search = useGroupPostSearch(() => props.id, params, allowed)
const topics = useGroupTopics(() => props.id, allowed)

const terms = computed(() => searchTerms(params.value.q))
const searching = computed(() => draft.value.trim().length > 0)
const settled = computed(() => typed.value.trim() === draft.value.trim())
const posts = computed(() => search.data.value?.pages.flatMap((page) => page.data) ?? [])
const total = computed(() => search.data.value?.pages[0]?.meta.total ?? 0)
const loading = computed(() => searching.value && (!settled.value || search.isPending.value))
const ready = computed(
  () => searching.value && settled.value && search.isSuccess.value && !search.isPlaceholderData.value,
)
const empty = computed(() => ready.value && posts.value.length === 0)
const canPost = computed(() => !!group.value?.self?.is_member && !!group.value.self.can_post)
const topicList = computed(() => (topics.data.value ?? []).slice(0, 8))
const rangeLabel = computed(() =>
  t((GROUP_SEARCH_RANGES.find((item) => item.key === range.value) ?? GROUP_SEARCH_RANGES[0]).label),
)
const askHint = computed(() =>
  group.value && groupTakesTitles(group.value)
    ? t('webui.groups.search_page.ask_hint_title')
    : t('webui.groups.search_page.ask_hint_text'),
)
const live = computed(() => {
  if (!ready.value) {
    return ''
  }
  return total.value
    ? t('webui.groups.search_page.found_count', { count: formatCount(total.value) }, total.value)
    : t('webui.groups.search_page.none_found')
})
const sortOptions = computed(() => GROUP_SEARCH_SORTS.map((item) => ({ value: item.key, label: t(item.label) })))

useDocumentTitle(() => (group.value ? t('webui.groups.search_page.search_group', { name: group.value.name }) : null))

useInfiniteScroll(sentinel, () => {
  if (search.hasNextPage.value && !search.isFetchingNextPage.value) {
    void search.fetchNextPage()
  }
})

watch(params, (value) => {
  if (route.name === 'groupSearch') {
    void router.replace(groupSearchRoute(props.id, value))
  }
})

watch(
  () => route.query,
  (next) => {
    if (route.name !== 'groupSearch') {
      return
    }
    const value = readSearchParams(next)
    if (value.q !== typed.value.trim()) {
      draft.value = value.q
    }
    sort.value = value.sort
    range.value = value.range
    photos.value = value.photos
  },
)

watch(
  allowed,
  async (value) => {
    if (value && !draft.value) {
      await nextTick()
      input.value?.focus()
    }
  },
  { immediate: true },
)

function submit() {
  typed.value = draft.value
  recent.remember(draft.value)
  input.value?.blur()
}

function clear() {
  draft.value = ''
  typed.value = ''
  input.value?.focus()
}

function pick(value: string) {
  draft.value = value
  typed.value = value
  recent.remember(value)
}

function opened() {
  recent.remember(params.value.q)
}

const chip = (on: boolean) =>
  `inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full px-3.5 text-[14px] font-semibold ${on ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'}`
const card = 'flex flex-col gap-2.5 rounded-tile bg-tile p-5'
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-4' : 'gap-5 pt-6'">
    <div
      v-if="query.isPending.value"
      class="flex flex-col gap-4"
      aria-busy="true"
      :aria-label="t('webui.groups.search_page.loading_label')"
    >
      <div class="flex items-center gap-3">
        <span class="size-11 rounded-[14px] bg-tile" />
        <span class="h-6 w-48 rounded-full bg-tile" />
      </div>
      <div class="h-12 rounded-full bg-tile" />
    </div>

    <GroupUnavailable v-else-if="query.isError.value || !group" :error="query.error.value" />

    <template v-else>
      <header class="flex items-center gap-3">
        <RouterLink
          :to="groupRoute(group.id)"
          class="flex size-touch shrink-0 items-center justify-center rounded-full text-ink-soft hover:bg-tile hover:text-ink"
          :aria-label="t('webui.groups.search_page.back_label', { name: group.name })"
          data-group-search-back
          data-page-back
        >
          <AppIcon name="chevron-back" :size="22" />
        </RouterLink>
        <GroupAvatar :src="group.avatar" :name="group.name" :size="44" />
        <span class="flex min-w-0 flex-1 flex-col">
          <h1 class="truncate font-display text-[22px] leading-[1.15] font-bold tracking-[-0.03em]">
            {{ group.name }}
          </h1>
          <span class="text-small text-mute">{{ t('webui.groups.search_page.subtitle') }}</span>
        </span>
      </header>

      <GroupGate v-if="lock" :group="group" :reason="lock" />

      <div v-else class="@container">
        <div class="flex items-start gap-10">
          <section class="flex min-w-0 flex-1 flex-col gap-4" :aria-label="t('webui.common.search')">
            <form
              role="search"
              class="flex h-12 items-center gap-2.5 rounded-full bg-tile pr-1.5 pl-4 has-[:focus-visible]:ring-[1.5px] has-[:focus-visible]:ring-ink"
              @submit.prevent="submit"
            >
              <AppIcon name="search-outline" :size="18" class="shrink-0 text-mute" />
              <label class="min-w-0 flex-1">
                <span class="sr-only">{{ t('webui.groups.search_page.search_group', { name: group.name }) }}</span>
                <input
                  ref="input"
                  v-model="draft"
                  type="search"
                  enterkeyhint="search"
                  maxlength="200"
                  autocomplete="off"
                  :placeholder="t('webui.groups.search_page.search_group', { name: group.name })"
                  class="h-11 w-full bg-transparent text-[15px] outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
                  data-group-search-input
                />
              </label>
              <span v-if="ready" class="shrink-0 text-caption text-mute tabular-nums" data-group-search-count>
                {{ t('webui.groups.search_page.post_count', { count: formatCount(total) }, total) }}
              </span>
              <button
                v-if="draft"
                type="button"
                class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
                :aria-label="t('webui.common.clear_search')"
                data-group-search-clear
                @click="clear"
              >
                <AppIcon name="close-circle" :size="18" />
              </button>
            </form>
            <p class="sr-only" aria-live="polite">{{ live }}</p>

            <div v-if="searching" class="flex flex-wrap items-center gap-2" data-group-search-filters>
              <ChoiceChips v-model="sort" :label="t('webui.groups.search_page.sort_label')" :options="sortOptions" />
              <span class="mx-1 h-[22px] w-px bg-line" aria-hidden="true" />
              <DropdownMenu
                :label="t('webui.groups.search_page.range_label')"
                :title="t('webui.groups.search_page.range_label')"
                align="start"
                :width="200"
              >
                <template #trigger="{ toggle, expanded }">
                  <button
                    type="button"
                    :class="chip(range !== 'any')"
                    aria-haspopup="menu"
                    :aria-expanded="expanded"
                    data-group-search-range
                    @click="toggle"
                  >
                    <AppIcon name="calendar-outline" :size="15" />
                    {{ rangeLabel }}
                    <AppIcon name="chevron-down" :size="14" />
                  </button>
                </template>
                <DropdownItem
                  v-for="item in GROUP_SEARCH_RANGES"
                  :key="item.key"
                  :checked="range === item.key"
                  @select="range = item.key"
                >
                  {{ t(item.label) }}
                </DropdownItem>
              </DropdownMenu>
              <button
                type="button"
                :class="chip(photos)"
                :aria-pressed="photos"
                data-group-search-photos
                @click="photos = !photos"
              >
                <AppIcon name="image-outline" :size="15" />
                {{ t('webui.groups.search_page.with_photos') }}
              </button>
            </div>

            <div v-if="!searching" class="flex flex-col gap-6" data-group-search-start>
              <section v-if="recent.items.value.length" class="flex flex-col" aria-labelledby="group-search-recent">
                <h2 id="group-search-recent" class="pb-1 text-caption font-semibold text-mute">
                  {{ t('webui.groups.search_page.recent_heading') }}
                </h2>
                <div
                  v-for="item in recent.items.value"
                  :key="item"
                  class="flex items-center gap-1"
                  data-group-search-recent
                >
                  <button
                    type="button"
                    class="flex h-11 min-w-0 flex-1 items-center gap-3 text-left text-[15px]"
                    @click="pick(item)"
                  >
                    <AppIcon name="time-outline" :size="18" class="shrink-0 text-mute" />
                    <span class="truncate">{{ item }}</span>
                  </button>
                  <button
                    type="button"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
                    :aria-label="t('webui.groups.search_page.remove_recent', { term: item })"
                    @click="recent.forget(item)"
                  >
                    <AppIcon name="close" :size="16" />
                  </button>
                </div>
              </section>

              <section
                v-if="topicList.length"
                class="flex flex-col gap-2.5 @3xl:hidden"
                aria-labelledby="group-search-topics"
              >
                <h2 id="group-search-topics" class="text-caption font-semibold text-mute">
                  {{ t('webui.groups.search_page.topics_heading') }}
                </h2>
                <div class="flex flex-wrap gap-2">
                  <RouterLink
                    v-for="topic in topicList"
                    :key="topic.name"
                    :to="groupTopicRoute(group.id, topic.name)"
                    :class="chip(false)"
                  >
                    #{{ topic.name }}
                  </RouterLink>
                </div>
              </section>

              <p class="flex gap-2 text-caption leading-[1.45] text-mute">
                <AppIcon name="information-circle-outline" :size="15" class="mt-px shrink-0" />
                <span>{{ t('webui.groups.search_page.privacy_hint') }}</span>
              </p>
            </div>

            <div
              v-else-if="loading"
              class="flex flex-col gap-5 pt-2"
              aria-busy="true"
              :aria-label="t('webui.common.searching')"
            >
              <div v-for="index in 3" :key="index" class="flex flex-col gap-2">
                <span class="h-4 w-3/4 rounded-full bg-tile" />
                <span class="h-3.5 w-full rounded-full bg-tile" />
                <span class="h-3 w-1/3 rounded-full bg-tile" />
              </div>
            </div>

            <div
              v-else-if="search.isError.value"
              class="flex flex-col items-center gap-3 py-10 text-center"
              data-group-search-error
            >
              <span class="text-[15px] text-ink-soft">{{ t('webui.groups.search_page.error') }}</span>
              <button type="button" :class="primaryButton" @click="search.refetch()">
                {{ t('webui.common.try_again') }}
              </button>
            </div>

            <div
              v-else-if="empty"
              class="flex flex-col items-center gap-2.5 px-4 py-10 text-center"
              data-group-search-empty
            >
              <span class="flex size-16 items-center justify-center rounded-full bg-tile">
                <AppIcon name="search-outline" :size="28" />
              </span>
              <strong class="font-display text-[20px] font-bold tracking-[-0.02em]">
                {{ t('webui.groups.search_page.empty_title') }}
              </strong>
              <span class="max-w-[34ch] text-[14.5px] leading-[1.5] text-pretty text-ink-soft">
                {{
                  canPost
                    ? t('webui.groups.search_page.empty_can_ask', { group: group.name, term: params.q })
                    : t('webui.groups.search_page.empty_text', { group: group.name, term: params.q })
                }}
              </span>
              <template v-if="canPost">
                <RouterLink
                  :to="groupAskRoute(group.id, params.q)"
                  class="mt-2 inline-flex h-touch max-w-full items-center gap-2 rounded-full bg-ink px-5 text-[15px] font-semibold text-bg"
                  data-group-search-ask
                >
                  <AppIcon name="create-outline" :size="17" class="shrink-0" />
                  <span class="truncate">{{ t('webui.groups.search_page.ask_term', { term: params.q }) }}</span>
                </RouterLink>
                <span class="text-caption text-mute">{{ askHint }}</span>
              </template>
            </div>

            <div v-else class="flex flex-col" data-group-search-results>
              <GroupSearchResult v-for="post in posts" :key="post.id" :post="post" :terms="terms" @open="opened" />
              <div v-if="search.hasNextPage.value" ref="sentinel" class="flex justify-center py-6">
                <span
                  v-if="search.isFetchingNextPage.value"
                  class="size-5 rounded-full border-2 border-line border-t-ink motion-safe:animate-spin"
                  role="status"
                  :aria-label="t('webui.common.loading_more')"
                />
              </div>
            </div>
          </section>

          <aside
            class="hidden w-[260px] shrink-0 flex-col gap-4 @3xl:flex"
            :aria-label="t('webui.groups.search_page.tips_label')"
          >
            <section v-if="canPost && params.q" :class="card" data-group-search-aside-ask>
              <h2 class="text-[15px] font-semibold">{{ t('webui.groups.search_page.aside_title') }}</h2>
              <p class="text-[14px] leading-[1.45] text-ink-soft">
                {{
                  groupTakesTitles(group)
                    ? t('webui.groups.search_page.aside_text_title')
                    : t('webui.groups.search_page.aside_text')
                }}
              </p>
              <RouterLink
                :to="groupAskRoute(group.id, params.q)"
                class="inline-flex h-10 items-center justify-center gap-1.5 rounded-full bg-ink text-[14px] font-semibold text-bg"
              >
                <AppIcon name="create-outline" :size="16" />
                {{ t('webui.groups.search_page.start_post') }}
              </RouterLink>
            </section>
            <section
              v-if="topicList.length"
              class="flex flex-col gap-2 rounded-tile p-5 ring-1 ring-line ring-inset"
              aria-labelledby="group-search-aside-topics"
            >
              <h2 id="group-search-aside-topics" class="text-[15px] font-semibold">
                {{ t('webui.groups.search_page.topics_aside_heading') }}
              </h2>
              <RouterLink
                v-for="topic in topicList"
                :key="topic.name"
                :to="groupTopicRoute(group.id, topic.name)"
                class="truncate text-[14px] text-ink-soft hover:text-ink hover:underline"
              >
                #{{ topic.name }}
              </RouterLink>
            </section>
          </aside>
        </div>
      </div>
    </template>
  </div>
</template>
