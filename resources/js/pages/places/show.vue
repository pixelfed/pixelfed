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
import { usePlace, usePlaceStatuses } from '@/composables/usePlaces'
import { cropSrc, cropStyle } from '@/lib/focus'
import { placeArea } from '@/utils/places'

const props = defineProps<{
  id: string
  slug?: string
}>()

const { active } = useLayout()
const sentinel = ref<HTMLElement | null>(null)

const place = usePlace(() => props.id)
const timeline = usePlaceStatuses(() => props.id)

const posts = computed(() => timeline.data.value?.pages.flatMap((page) => page.data) ?? [])
const name = computed(() => place.data.value?.name ?? '')
const area = computed(() => placeArea(place.data.value))
const coverMedia = computed(() => posts.value[0]?.media_attachments?.[0] ?? null)
const cover = computed(() => (coverMedia.value ? cropSrc(coverMedia.value) || null : null))
const notFound = computed(
  () => isAxiosError(place.error.value) && [404, 410].includes(place.error.value.response?.status ?? 0),
)
const mapUrl = computed(() => {
  const value = place.data.value
  if (value?.lat == null || value?.long == null) {
    return null
  }
  return `https://www.openstreetmap.org/?mlat=${value.lat}&mlon=${value.long}#map=12/${value.lat}/${value.long}`
})

useDocumentTitle(() =>
  place.data.value ? [name.value, area.value].filter(Boolean).join(', ') : notFound.value ? 'Not found' : null,
)

useInfiniteScroll(sentinel, () => {
  if (timeline.hasNextPage.value && !timeline.isFetchingNextPage.value) {
    timeline.fetchNextPage()
  }
})
</script>

<template>
  <section v-if="notFound || place.isError.value" class="flex flex-col items-start gap-3 py-16">
    <h1 class="font-display text-display">
      {{ notFound ? 'This place is not available.' : 'This place did not load.' }}
    </h1>
    <RouterLink :to="{ name: 'search' }" class="text-small font-semibold text-accent">Search instead</RouterLink>
  </section>

  <div v-else class="flex flex-col" :class="active === 'dock' ? 'gap-10' : 'pt-10'">
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-4 text-center">
      <span class="flex size-[72px] items-center justify-center rounded-full bg-tile">
        <AppIcon name="location-outline" :size="30" />
      </span>
      <div class="flex w-full min-w-0 flex-col items-center gap-1.5">
        <h1 class="max-w-full font-display text-display wrap-anywhere">
          <span v-if="name">{{ name }}</span>
          <span v-else class="inline-block h-9 w-48 animate-pulse rounded-md bg-tile motion-reduce:animate-none" />
        </h1>
        <p v-if="area" class="text-[15px] text-mute">{{ area }}</p>
        <a
          v-if="mapUrl"
          :href="mapUrl"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1.5 text-small font-semibold text-accent"
        >
          View on a map
          <AppIcon name="open-outline" :size="16" />
        </a>
      </div>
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
        <AppIcon v-else name="location-outline" :size="44" />
      </span>
      <div class="flex w-full min-w-0 flex-1 flex-col gap-2">
        <h1 class="min-w-0 font-display text-[28px] leading-[1.15] font-bold tracking-[-0.03em] wrap-anywhere">
          <span v-if="name">{{ name }}</span>
          <span v-else class="inline-block h-8 w-56 animate-pulse rounded-md bg-tile motion-reduce:animate-none" />
        </h1>
        <p v-if="area" class="text-[15px] text-mute">{{ area }}</p>
        <a
          v-if="mapUrl"
          :href="mapUrl"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1.5 self-start text-small font-semibold text-accent"
        >
          View on a map
          <AppIcon name="open-outline" :size="16" />
        </a>
      </div>
    </header>

    <div class="flex flex-col" :class="active === 'dock' ? 'gap-4' : ''">
      <div class="flex items-center justify-end" :class="active === 'dock' ? '' : 'border-t border-line py-1'">
        <ViewSwitcher :variant="active" />
      </div>

      <PostGridSkeleton v-if="timeline.isPending.value" />

      <p v-else-if="timeline.isError.value" class="py-10 text-center text-mute">Posts did not load.</p>

      <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">No public posts from here yet.</p>

      <PostViews v-else :statuses="posts" />
    </div>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
