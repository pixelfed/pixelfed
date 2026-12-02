<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import PostViews from '@/components/PostViews.vue'
import ViewSwitcher from '@/components/ViewSwitcher.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useTag, useTagFollow, useTagTimeline } from '@/composables/useTag'
import { loginHereUrl } from '@/lib/auth'
import { formatCount } from '@/utils/format'

const props = defineProps<{
  name: string
}>()

const { active } = useLayout()
const sentinel = ref<HTMLElement | null>(null)

const tag = useTag(() => props.name)
const timeline = useTagTimeline(() => props.name)
const follow = useTagFollow()

const posts = computed(() => timeline.data.value?.pages.flatMap((page) => page.data) ?? [])
const cover = computed(() => {
  const media = posts.value[0]?.media_attachments?.[0]
  return media ? media.preview_url || media.url : null
})
const following = computed(() => !!tag.data.value?.following)
const count = computed(() => tag.data.value?.count)
const locked = computed(
  () => isAxiosError(timeline.error.value) && [401, 403].includes(timeline.error.value.response?.status ?? 0),
)

useDocumentTitle(() => `#${props.name}`)

function toggleFollow() {
  if (tag.data.value && !follow.isPending.value) {
    follow.mutate(tag.data.value)
  }
}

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
        :class="[followClass, following ? 'border-[1.5px] border-ink' : 'bg-ink text-bg']"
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
        <img v-if="cover" :src="cover" alt="" class="absolute inset-0 size-full object-cover" />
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
            :class="[followClass, following ? 'border-[1.5px] border-ink' : 'bg-ink text-bg']"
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

    <div class="flex flex-col" :class="active === 'dock' ? 'gap-4' : ''">
      <div class="flex items-center justify-end" :class="active === 'dock' ? '' : 'border-t border-line py-1'">
        <ViewSwitcher :variant="active" />
      </div>

      <PostGridSkeleton v-if="timeline.isPending.value" />

      <p v-else-if="locked" class="py-10 text-center text-mute">
        <a :href="loginHereUrl()" class="font-semibold text-accent">Log in</a>
        to see posts tagged #{{ name }}.
      </p>

      <p v-else-if="timeline.isError.value" class="py-10 text-center text-mute">Posts did not load.</p>

      <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">No posts with this hashtag yet.</p>

      <PostViews v-else :statuses="posts" />
    </div>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
