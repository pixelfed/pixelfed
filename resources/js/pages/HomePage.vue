<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { FeedType } from '@/api/timelines'
import AnnouncementBanner from '@/components/AnnouncementBanner.vue'
import AppIcon from '@/components/AppIcon.vue'
import CircleStrip from '@/components/CircleStrip.vue'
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
import { useCircleDialogs, useCircleList, useCircleRefresh, useCircleSeen } from '@/composables/useCircles'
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
import { useYearReviewInvite } from '@/composables/useYearReview'
import type { Circle } from '@/types/pixelfed'
import type { FilterContext } from '@/types/settings'
import { pickCircle } from '@/utils/circles'

const EveryColorCard = defineAsyncComponent(() => import('@/components/every-color/EveryColorCard.vue'))

const FILTER_CONTEXT: Record<FeedType, FilterContext> = {
  home: 'home',
  local: 'public',
  public: 'public',
  tags: 'tags',
  circles: 'home',
}

const FEED_QUERY: Record<string, FeedType> = {
  home: 'home',
  local: 'local',
  network: 'public',
  hashtags: 'tags',
  circles: 'circles',
}

const route = useRoute()
const router = useRouter()
const { active, postStyle, isCompact } = useLayout()
const railPosts = computed(() => postStyle.value === 'rail')
const { feed, tag, circle, setFeed, setTag, setCircle } = useFeed()
const { settings } = useFeedSettings()
const { fit } = useMediaFit()
const { visible: suggestionsVisible } = useSuggestionsVisible()

function requestedSub(type: FeedType): string | undefined {
  if (type === 'tags' && typeof route.query.tag === 'string') {
    return route.query.tag
  }
  if (type === 'circles' && typeof route.query.circle === 'string') {
    return route.query.circle
  }
  return undefined
}

const requested = typeof route.query.feed === 'string' ? FEED_QUERY[route.query.feed] : undefined
if (requested) {
  setFeed(requested, requestedSub(requested))
}
if (route.query.feed !== undefined || route.query.tag !== undefined || route.query.circle !== undefined) {
  router.replace({ query: { ...route.query, feed: undefined, tag: undefined, circle: undefined } })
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

const onCircles = computed(() => feed.value === 'circles')
const { query: circleQuery, circles } = useCircleList(onCircles)
const circleChecking = useCircleRefresh(() => (onCircles.value ? circle.value : null), onCircles)
const { markSeen } = useCircleSeen()
const { openEditor, openSheet } = useCircleDialogs()
const activeCircle = computed(() =>
  onCircles.value && !circleChecking.value ? pickCircle(circles.value, circle.value) : null,
)
const circlesLoading = computed(() => onCircles.value && (circleQuery.isPending.value || circleChecking.value))
const noCircles = computed(
  () => onCircles.value && !circleQuery.isPending.value && !circleQuery.isError.value && !circles.value.length,
)
const circlesFailed = computed(() => onCircles.value && circleQuery.isError.value && !circles.value.length)
const blocked = computed(() => noTags.value || tagsFailed.value || noCircles.value || circlesFailed.value)
const sub = computed(() => (onTags.value ? activeTag.value : (activeCircle.value?.id ?? null)))
const panelLabel = computed(() => (activeTag.value ? `#${activeTag.value}` : activeCircle.value?.name))

watch(
  activeCircle,
  (value) => {
    if (value) {
      markSeen(value)
    }
  },
  { immediate: true },
)

const { config } = useSiteConfig()
const timeline = useTimeline(feed, sub)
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
const invite = useYearReviewInvite()
const inviteYear = computed(() => (feed.value === 'home' && invite.visible.value ? invite.year.value : null))
const density = computed(() => settings.value.density)
const compact = computed(() => density.value === 'compact')
const gridVariant = computed(() => (fit.value === 'shape' ? 'masonry' : 'square'))
const loading = computed(
  () => tagsLoading.value || circlesLoading.value || (!blocked.value && timeline.isPending.value),
)
const emptyLabel = computed(() => {
  if (activeTag.value) {
    return `No posts with #${activeTag.value} yet.`
  }
  if (activeCircle.value) {
    return activeCircle.value.is_owner
      ? 'Nothing shared with this circle yet. Pick it under Audience when you post.'
      : 'Nothing shared with this circle yet.'
  }
  return 'No posts yet.'
})

function pickTag(name: string) {
  setTag(name)
  window.scrollTo({ top: 0 })
}

function chooseCircle(id: string) {
  setCircle(id)
  window.scrollTo({ top: 0 })
}

function aboutCircle(value: Circle) {
  openSheet({ id: value.id, name: value.name, owner: value.owner })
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
    <EveryColorCard v-if="inviteYear" :year="inviteYear" @close="invite.dismiss" />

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

    <CircleStrip
      v-if="onCircles && !noCircles && !circlesFailed"
      :circles="circles"
      :active="activeCircle?.id ?? null"
      :loading="circlesLoading"
      :compact="isCompact"
      panel="feed-panel"
      class="-mb-4"
      @select="chooseCircle"
      @about="aboutCircle"
      @create="openEditor()"
    />

    <template v-if="loading">
      <PostGridSkeleton v-if="density === 'grid'" :count="9" />
      <div v-else class="flex flex-col" :class="railPosts ? '' : 'gap-16'">
        <PostSkeleton v-for="n in 2" :key="n" :variant="railPosts ? 'rail' : 'dock'" />
      </div>
    </template>

    <div
      v-else-if="!blocked"
      id="feed-panel"
      :role="onTags || onCircles ? 'tabpanel' : undefined"
      :aria-label="panelLabel"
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
            v-if="index === 1 && !onTags && !onCircles && suggestionsVisible"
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
      <RouterLink
        v-if="onCircles"
        :to="{ name: 'circles' }"
        aria-label="Manage circles"
        title="Manage circles"
        class="-mr-2.5 flex size-touch items-center justify-center rounded-full hover:bg-tile"
      >
        <AppIcon name="settings-outline" :size="22" />
      </RouterLink>
    </header>

    <AnnouncementBanner />

    <StoryRail v-if="showStories" @open="stories.open" @create="storyComposer.open" />
    <EveryColorCard v-if="inviteYear" :year="inviteYear" class="mt-4 mb-2" @close="invite.dismiss" />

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

    <CircleStrip
      v-if="onCircles && !noCircles && !circlesFailed"
      :circles="circles"
      :active="activeCircle?.id ?? null"
      :loading="circlesLoading"
      :compact="isCompact"
      panel="feed-panel"
      class="mb-4"
      @select="chooseCircle"
      @about="aboutCircle"
      @create="openEditor()"
    />

    <template v-if="loading">
      <PostGridSkeleton v-if="density === 'grid'" :count="9" />
      <PostSkeleton v-for="n in 2" v-else :key="n" variant="rail" />
    </template>

    <div
      v-else-if="!blocked"
      id="feed-panel"
      :role="onTags || onCircles ? 'tabpanel' : undefined"
      :aria-label="panelLabel"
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
    <p class="font-semibold">Follow a hashtag to see it here</p>
    <p class="text-pretty text-mute">The newest posts from hashtags you follow show up in this feed.</p>
    <RouterLink
      :to="{ name: 'search' }"
      class="inline-flex h-touch items-center rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary"
    >
      Find hashtags
    </RouterLink>
  </div>

  <div v-else-if="noCircles" class="flex flex-col items-start gap-3 py-10" data-circles-empty>
    <p class="font-semibold">Share with just a few people</p>
    <p class="text-pretty text-mute">
      Make a circle of up to 25 people. What you share with it shows up here for them, and circles you're added to show
      up here for you.
    </p>
    <button
      type="button"
      class="inline-flex h-touch items-center rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary"
      @click="openEditor()"
    >
      New circle
    </button>
  </div>

  <div v-else-if="circlesFailed" class="flex flex-col items-start gap-3 py-10">
    <p class="text-mute">Your circles did not load.</p>
    <button
      type="button"
      class="h-touch rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary"
      @click="circleQuery.refetch()"
    >
      Try again
    </button>
  </div>

  <div v-else-if="tagsFailed" class="flex flex-col items-start gap-3 py-10">
    <p class="text-mute">Your hashtags did not load.</p>
    <button
      type="button"
      class="h-touch rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary"
      @click="tagQuery.refetch()"
    >
      Try again
    </button>
  </div>

  <div v-else-if="timeline.isError.value" class="flex flex-col items-start gap-3 py-10">
    <p class="text-mute">The feed did not load.</p>
    <button
      type="button"
      class="h-touch rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary"
      @click="timeline.refetch()"
    >
      Try again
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
