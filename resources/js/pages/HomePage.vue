<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { FeedType } from '@/api/timelines'
import AnnouncementBanner from '@/components/AnnouncementBanner.vue'
import FeedSwitcher from '@/components/FeedSwitcher.vue'
import FilteredPost from '@/components/FilteredPost.vue'
import FollowedTagsModal from '@/components/FollowedTagsModal.vue'
import HashtagStrip from '@/components/HashtagStrip.vue'
import PostCardDock from '@/components/PostCardDock.vue'
import PostCardRail from '@/components/PostCardRail.vue'
import PostGrid from '@/components/PostGrid.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import PostSkeleton from '@/components/PostSkeleton.vue'
import StoryCards from '@/components/StoryCards.vue'
import StoryRail from '@/components/StoryRail.vue'
import Suggestions from '@/components/Suggestions.vue'
import { useFeed } from '@/composables/useFeed'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useFollowedTags } from '@/composables/useFollowedTags'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useMediaFit } from '@/composables/useMediaFit'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { uniqueStatuses } from '@/composables/useStatus'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useStatusFilters } from '@/composables/useStatusFilters'
import { useSuggestionsVisible } from '@/composables/useSuggestionsVisible'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import { lastPosted } from '@/composables/useOwnPosts'
import { useTimeline } from '@/composables/useTimeline'
import type { FilterContext } from '@/types/settings'

const FILTER_CONTEXT: Record<FeedType, FilterContext> = {
  home: 'home',
  local: 'public',
  public: 'public',
  tags: 'tags',
}

const FEED_QUERY: Record<string, FeedType> = {
  home: 'home',
  local: 'local',
  network: 'public',
  hashtags: 'tags',
}

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { active, postStyle } = useLayout()
const railPosts = computed(() => postStyle.value === 'rail')
const { feed, tag, setFeed, setTag } = useFeed()
const { settings } = useFeedSettings()
const { fit } = useMediaFit()
const { visible: suggestionsVisible } = useSuggestionsVisible()

const requested = typeof route.query.feed === 'string' ? FEED_QUERY[route.query.feed] : undefined
if (requested) {
  setFeed(requested, requested === 'tags' && typeof route.query.tag === 'string' ? route.query.tag : undefined)
}
if (route.query.feed !== undefined || route.query.tag !== undefined) {
  router.replace({ query: { ...route.query, feed: undefined, tag: undefined } })
}

const onTags = computed(() => feed.value === 'tags')
const { query: tagQuery, tags: followed } = useFollowedTags(onTags)
const showAllTags = ref(false)

const tagNames = computed(() => followed.value.map((item) => item.name))
const activeTag = computed<string | null>(() => {
  if (!onTags.value) {
    return null
  }
  const names = tagNames.value
  const stored = tag.value
  if (stored && (names.includes(stored) || tagQuery.hasNextPage.value)) {
    return stored
  }
  return names[0] ?? null
})
const stripTags = computed(() => {
  const name = activeTag.value
  return name && !tagNames.value.includes(name) ? [name, ...tagNames.value] : tagNames.value
})
const tagsLoading = computed(() => onTags.value && tagQuery.isPending.value)
const noTags = computed(
  () => onTags.value && !tagQuery.isPending.value && !tagQuery.isError.value && !tagNames.value.length,
)
const tagsFailed = computed(() => onTags.value && tagQuery.isError.value && !tagNames.value.length)

const { config } = useSiteConfig()
const timeline = useTimeline(feed, activeTag)
const stories = useStoryViewerState()
const storyComposer = useStoryComposerState()

const sentinel = ref<HTMLElement | null>(null)

const filterContext = computed(() => FILTER_CONTEXT[feed.value])
const { verdict, visible } = useStatusFilters(filterContext)
const posts = computed(() => visible(uniqueStatuses(timeline.data.value?.pages.flatMap((page) => page.data) ?? [])))
const isDock = computed(() => active.value === 'dock')
const showStories = computed(
  () => feed.value === 'home' && settings.value.stories && config.value?.features?.stories === true,
)
const density = computed(() => settings.value.density)
const compact = computed(() => density.value === 'compact')
const gridVariant = computed(() => (fit.value === 'shape' ? 'masonry' : 'square'))
const loading = computed(() => tagsLoading.value || (!noTags.value && !tagsFailed.value && timeline.isPending.value))
const emptyLabel = computed(() =>
  activeTag.value ? t('webui.home.empty_tag', { tag: activeTag.value }) : t('webui.common.no_posts_yet'),
)

function pickTag(name: string) {
  setTag(name)
  window.scrollTo({ top: 0 })
}

useInfiniteScroll(sentinel, () => {
  if (timeline.hasNextPage.value && !timeline.isFetchingNextPage.value) {
    timeline.fetchNextPage()
  }
})

watch(lastPosted, (posted) => {
  if (!posted || !(posted.feeds as FeedType[]).includes(feed.value)) {
    return
  }
  const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  requestAnimationFrame(() => window.scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' }))
})
</script>

<template>
  <div v-if="isDock" class="flex flex-col" :class="compact ? 'gap-10' : 'gap-12'">
    <AnnouncementBanner variant="dock" />
    <StoryCards v-if="showStories" @open="stories.open" @create="storyComposer.open" />

    <HashtagStrip
      v-if="onTags && !noTags && !tagsFailed"
      :tags="stripTags"
      :active="activeTag"
      :loading="tagsLoading"
      panel="feed-panel"
      class="-mb-6"
      @select="pickTag"
      @all="showAllTags = true"
    />

    <template v-if="loading">
      <PostGridSkeleton v-if="density === 'grid'" :count="9" />
      <div v-else class="flex flex-col" :class="railPosts ? '' : 'gap-16'">
        <PostSkeleton v-for="n in 2" :key="n" :variant="railPosts ? 'rail' : 'dock'" />
      </div>
    </template>

    <div
      v-else-if="!noTags && !tagsFailed"
      id="feed-panel"
      :role="onTags ? 'tabpanel' : undefined"
      :aria-label="activeTag ? `#${activeTag}` : undefined"
    >
      <PostGrid
        v-if="density === 'grid'"
        :statuses="posts"
        :variant="gridVariant"
        :contain="fit === 'fit'"
        :filter-context="filterContext"
      />
      <div v-else class="flex flex-col" :class="railPosts ? '' : compact ? 'gap-10' : 'gap-16'">
        <template v-for="(status, index) in posts" :key="status.id">
          <FilteredPost :verdict="verdict(status)" :variant="railPosts ? 'rail' : 'dock'">
            <template #default="{ blur }">
              <PostCardRail
                v-if="railPosts"
                :status="status"
                :siblings="posts"
                :compact="compact"
                :filter-blur="blur"
              />
              <PostCardDock v-else :status="status" :siblings="posts" :compact="compact" :filter-blur="blur" />
            </template>
          </FilteredPost>
          <Suggestions
            v-if="index === 1 && !onTags && suggestionsVisible"
            variant="card"
            :limit="3"
            :class="railPosts ? 'my-6' : ''"
          />
        </template>
      </div>
    </div>
  </div>

  <div v-else class="flex flex-col">
    <header class="flex h-16 items-center justify-between">
      <FeedSwitcher size="md" />
    </header>

    <AnnouncementBanner />

    <StoryRail v-if="showStories" @open="stories.open" @create="storyComposer.open" />

    <HashtagStrip
      v-if="onTags && !noTags && !tagsFailed"
      :tags="stripTags"
      :active="activeTag"
      :loading="tagsLoading"
      panel="feed-panel"
      class="mb-3"
      @select="pickTag"
      @all="showAllTags = true"
    />

    <template v-if="loading">
      <PostGridSkeleton v-if="density === 'grid'" :count="9" />
      <PostSkeleton v-for="n in 2" v-else :key="n" variant="rail" />
    </template>

    <div
      v-else-if="!noTags && !tagsFailed"
      id="feed-panel"
      :role="onTags ? 'tabpanel' : undefined"
      :aria-label="activeTag ? `#${activeTag}` : undefined"
      class="flex flex-col"
    >
      <PostGrid
        v-if="density === 'grid'"
        :statuses="posts"
        :variant="gridVariant"
        :contain="fit === 'fit'"
        :filter-context="filterContext"
        class="pt-1"
      />
      <template v-else>
        <FilteredPost v-for="status in posts" :key="status.id" :verdict="verdict(status)" variant="rail">
          <template #default="{ blur }">
            <PostCardRail :status="status" :siblings="posts" :compact="compact" :filter-blur="blur" />
          </template>
        </FilteredPost>
      </template>
    </div>
  </div>

  <div v-if="noTags" class="flex flex-col items-start gap-3 py-10">
    <p class="font-semibold">{{ t('webui.home.no_tags_title') }}</p>
    <p class="text-pretty text-mute">{{ t('webui.home.no_tags_text') }}</p>
    <RouterLink
      :to="{ name: 'search' }"
      class="inline-flex h-touch items-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
    >
      {{ t('webui.home.find_hashtags') }}
    </RouterLink>
  </div>

  <div v-else-if="tagsFailed" class="flex flex-col items-start gap-3 py-10">
    <p class="text-mute">{{ t('webui.home.tags_failed') }}</p>
    <button
      type="button"
      class="h-touch rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
      @click="tagQuery.refetch()"
    >
      {{ t('webui.common.try_again') }}
    </button>
  </div>

  <div v-else-if="timeline.isError.value" class="flex flex-col items-start gap-3 py-10">
    <p class="text-mute">{{ t('webui.home.feed_failed') }}</p>
    <button
      type="button"
      class="h-touch rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
      @click="timeline.refetch()"
    >
      {{ t('webui.common.try_again') }}
    </button>
  </div>

  <p v-else-if="!loading && posts.length === 0" class="py-10 text-mute">{{ emptyLabel }}</p>

  <div ref="sentinel" class="h-px" />

  <div v-if="timeline.isFetchingNextPage.value" class="py-6">
    <PostGridSkeleton v-if="density === 'grid'" :count="3" />
    <PostSkeleton v-else :variant="isDock ? 'dock' : 'rail'" />
  </div>

  <FollowedTagsModal v-if="showAllTags" pick :active="activeTag" @pick="pickTag" @close="showAllTags = false" />
</template>
