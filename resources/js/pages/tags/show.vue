<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, defineAsyncComponent, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import ChoiceChips from '@/components/ChoiceChips.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import PostViews from '@/components/PostViews.vue'
import ViewSwitcher from '@/components/ViewSwitcher.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useTag, useTagFollow, useTagTimeline } from '@/composables/useTag'
import { useTagNsfw } from '@/composables/useTagNsfw'
import { EVERY_COLOR_TAG, useYearReviewConfig, useYearReviews } from '@/composables/useYearReview'
import { loginHereUrl } from '@/lib/auth'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'
import { plainText } from '@/utils/statuses'

const EveryColorStrip = defineAsyncComponent(() => import('@/components/every-color/EveryColorStrip.vue'))

const props = defineProps<{
  name: string
}>()

const { active } = useLayout()
const sentinel = ref<HTMLElement | null>(null)

type TagFilter = 'all' | 'photos' | 'text'

const FILTERS: { value: TagFilter; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'photos', label: 'Photos' },
  { value: 'text', label: 'Text' },
]
const TEXT_TARGET = 12
const TEXT_AUTO_PAGES = 5

const filter = ref<TagFilter>('photos')
const autoPages = ref(0)

const nsfw = useTagNsfw()
const tag = useTag(() => props.name)
const timeline = useTagTimeline(
  () => props.name,
  () => filter.value === 'photos',
  () => nsfw.show.value,
)
const follow = useTagFollow()

function isText(status: Status): boolean {
  const post = status.reblog ?? status
  return !post.media_attachments?.length && !post.video && plainText(post) !== ''
}

const loaded = computed(() => timeline.data.value?.pages.flatMap((page) => page.data) ?? [])
const posts = computed(() => (filter.value === 'text' ? loaded.value.filter(isText) : loaded.value))
const coverMedia = computed(
  () =>
    loaded.value.find((status) => status.media_attachments?.length && !status.sensitive && !status.spoiler_text?.trim())
      ?.media_attachments?.[0] ?? null,
)
const cover = computed(() => (coverMedia.value ? cropSrc(coverMedia.value) || null : null))
const emptyText = computed(() => {
  if (filter.value === 'photos') {
    return 'No photos with this hashtag yet.'
  }
  return filter.value === 'text' ? 'No text posts with this hashtag yet.' : 'No posts with this hashtag yet.'
})
const following = computed(() => !!tag.data.value?.following)
const count = computed(() => tag.data.value?.count)
const locked = computed(
  () => isAxiosError(timeline.error.value) && [401, 403].includes(timeline.error.value.response?.status ?? 0),
)

const { user } = useSession()
const { openYear } = useYearReviewConfig()
const colorYear = computed(() => (user.value && props.name.toLowerCase() === EVERY_COLOR_TAG ? openYear.value : null))
const { years } = useYearReviews(() => colorYear.value !== null)
const colorMade = computed(() => years.value.some((item) => item.year === colorYear.value && item.state === 'ready'))

useDocumentTitle(() => `#${props.name}`)

function toggleFollow() {
  if (tag.data.value && !follow.isPending.value) {
    follow.mutate(tag.data.value)
  }
}

watch([filter, () => props.name, () => nsfw.show.value], () => {
  autoPages.value = 0
})

watch(
  () => props.name,
  () => nsfw.syncParam(),
  { immediate: true },
)

watch(
  () =>
    filter.value === 'text' &&
    posts.value.length < TEXT_TARGET &&
    timeline.hasNextPage.value &&
    !timeline.isFetching.value &&
    autoPages.value < TEXT_AUTO_PAGES,
  (more) => {
    if (more) {
      autoPages.value += 1
      timeline.fetchNextPage()
    }
  },
  { immediate: true },
)

useInfiniteScroll(sentinel, () => {
  if (timeline.hasNextPage.value && !timeline.isFetchingNextPage.value) {
    timeline.fetchNextPage()
  }
})

const followClass = 'inline-flex h-touch items-center justify-center rounded-full px-[18px] text-[15px] font-semibold'
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-10' : 'pt-10'">
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-4 text-center">
      <span class="flex size-[72px] items-center justify-center rounded-full bg-tile">
        <AppIcon name="pricetag-outline" :size="30" />
      </span>
      <div class="flex w-full min-w-0 flex-col items-center gap-1.5">
        <h1 class="max-w-full font-display text-display wrap-anywhere">#{{ name }}</h1>
        <p v-if="count != null" class="text-[15px]">
          <strong class="font-semibold">{{ formatCount(count) }}</strong>
          {{ count === 1 ? 'post' : 'posts' }}
        </p>
      </div>
      <button
        v-if="tag.data.value"
        type="button"
        :class="[followClass, following ? 'border-[1.5px] border-ink' : 'bg-primary text-on-primary']"
        :aria-pressed="following"
        @click="toggleFollow"
      >
        {{ following ? 'Following' : 'Follow' }}
      </button>
    </header>

    <header
      v-else
      class="flex flex-col items-start gap-5 px-0 pb-11 sm:flex-row sm:items-center sm:gap-[72px] sm:px-12"
    >
      <span
        class="relative flex size-[150px] shrink-0 items-center justify-center overflow-hidden rounded-full bg-tile"
      >
        <img
          v-if="cover"
          :src="cover"
          alt=""
          class="absolute inset-0 size-full object-cover"
          :style="cropStyle(coverMedia)"
        />
        <AppIcon v-else name="pricetag-outline" :size="44" />
      </span>
      <div class="flex w-full min-w-0 flex-1 flex-col gap-3.5">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
          <h1 class="mr-2 min-w-0 font-display text-[28px] leading-[1.15] font-bold tracking-[-0.03em] wrap-anywhere">
            #{{ name }}
          </h1>
          <button
            v-if="tag.data.value"
            type="button"
            :class="[followClass, following ? 'border-[1.5px] border-ink' : 'bg-primary text-on-primary']"
            :aria-pressed="following"
            @click="toggleFollow"
          >
            {{ following ? 'Following' : 'Follow' }}
          </button>
        </div>
        <p v-if="count != null" class="text-[15px]">
          <strong class="font-semibold">{{ formatCount(count) }}</strong>
          {{ count === 1 ? 'post' : 'posts' }}
        </p>
      </div>
    </header>

    <EveryColorStrip
      v-if="colorYear"
      :year="colorYear"
      :made="colorMade"
      :class="active === 'dock' ? '' : '-mt-4 mb-6'"
    />

    <div class="flex flex-col" :class="active === 'dock' ? 'gap-4' : ''">
      <div
        class="flex flex-wrap items-center justify-between gap-3"
        :class="active === 'dock' ? '' : 'border-t border-line py-1'"
      >
        <ChoiceChips v-if="!locked" v-model="filter" label="Show" :options="FILTERS" />
        <span v-else />
        <span class="flex items-center gap-1">
          <DropdownMenu v-if="!locked" label="Tag options" :title="`#${name}`" :width="260">
            <template #trigger="{ toggle: open, expanded }">
              <button
                type="button"
                aria-label="Tag options"
                aria-haspopup="menu"
                :aria-expanded="expanded"
                class="flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
                :class="expanded ? 'bg-tile' : ''"
                data-tag-menu
                @click="open"
              >
                <AppIcon name="ellipsis-horizontal" :size="20" />
              </button>
            </template>

            <DropdownItem icon="eye-outline" :checked="nsfw.show.value" @select="nsfw.setShow(!nsfw.show.value)">
              Show NSFW posts
            </DropdownItem>
          </DropdownMenu>
          <ViewSwitcher :variant="active" />
        </span>
      </div>

      <PostGridSkeleton v-if="timeline.isPending.value || (posts.length === 0 && timeline.isFetchingNextPage.value)" />

      <p v-else-if="locked" class="py-10 text-center text-mute">
        <a :href="loginHereUrl()" class="font-semibold text-accent">Log in</a>
        to see posts tagged #{{ name }}.
      </p>

      <p v-else-if="timeline.isError.value" class="py-10 text-center text-mute">Posts did not load.</p>

      <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">
        {{ emptyText }}
      </p>

      <PostViews v-else :statuses="posts" :show-text="filter !== 'photos'" filter-context="tags" />
    </div>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
