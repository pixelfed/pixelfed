<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { FeedType } from '@/api/timelines'
import AnnouncementBanner from '@/components/AnnouncementBanner.vue'
import FeedSwitcher from '@/components/FeedSwitcher.vue'
import PostCardDock from '@/components/PostCardDock.vue'
import PostCardRail from '@/components/PostCardRail.vue'
import PostSkeleton from '@/components/PostSkeleton.vue'
import StoryCards from '@/components/StoryCards.vue'
import StoryRail from '@/components/StoryRail.vue'
import Suggestions from '@/components/Suggestions.vue'
import { useFeed } from '@/composables/useFeed'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { uniqueStatuses } from '@/composables/useStatus'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import { useTimeline } from '@/composables/useTimeline'

const FEED_QUERY: Record<string, FeedType> = {
  home: 'home',
  local: 'local',
  network: 'public',
}

const route = useRoute()
const router = useRouter()
const { active } = useLayout()
const { feed, setFeed } = useFeed()

const requested = typeof route.query.feed === 'string' ? FEED_QUERY[route.query.feed] : undefined
if (requested) {
  setFeed(requested)
}
if (route.query.feed !== undefined) {
  router.replace({ query: { ...route.query, feed: undefined } })
}

const { config } = useSiteConfig()
const timeline = useTimeline(feed)
const stories = useStoryViewerState()
const storyComposer = useStoryComposerState()

const sentinel = ref<HTMLElement | null>(null)

const posts = computed(() => uniqueStatuses(timeline.data.value?.pages.flatMap((page) => page.data) ?? []))
const isDock = computed(() => active.value === 'dock')
const showStories = computed(() => feed.value === 'home' && config.value?.features?.stories === true)

useInfiniteScroll(sentinel, () => {
  if (timeline.hasNextPage.value && !timeline.isFetchingNextPage.value) {
    timeline.fetchNextPage()
  }
})
</script>

<template>
  <div v-if="isDock" class="flex flex-col gap-12">
    <AnnouncementBanner variant="dock" />
    <StoryCards v-if="showStories" @open="stories.open" @create="storyComposer.open" />

    <div v-if="timeline.isPending.value" class="flex flex-col gap-16">
      <PostSkeleton v-for="n in 2" :key="n" variant="dock" />
    </div>

    <div v-else class="flex flex-col gap-16">
      <template v-for="(status, index) in posts" :key="status.id">
        <PostCardDock :status="status" :siblings="posts" />
        <Suggestions v-if="index === 1" variant="card" :limit="3" />
      </template>
    </div>
  </div>

  <div v-else class="flex flex-col">
    <header class="flex h-16 items-center justify-between">
      <FeedSwitcher size="md" />
    </header>

    <AnnouncementBanner />

    <StoryRail v-if="showStories" @open="stories.open" @create="storyComposer.open" />

    <template v-if="timeline.isPending.value">
      <PostSkeleton v-for="n in 2" :key="n" variant="rail" />
    </template>

    <PostCardRail v-for="status in posts" v-else :key="status.id" :status="status" :siblings="posts" />
  </div>

  <div v-if="timeline.isError.value" class="flex flex-col items-start gap-3 py-10">
    <p class="text-mute">The feed did not load.</p>
    <button
      type="button"
      class="h-touch rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
      @click="timeline.refetch()"
    >
      Try again
    </button>
  </div>

  <p v-else-if="!timeline.isPending.value && posts.length === 0" class="py-10 text-mute">No posts yet.</p>

  <div ref="sentinel" class="h-px" />

  <div v-if="timeline.isFetchingNextPage.value" class="py-6">
    <PostSkeleton :variant="isDock ? 'dock' : 'rail'" />
  </div>
</template>
