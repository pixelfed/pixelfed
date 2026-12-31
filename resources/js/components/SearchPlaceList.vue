<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { useSearchPlaces } from '@/composables/useDiscover'
import { searchPlaceLine } from '@/utils/places'

const props = defineProps<{
  query: string
}>()

const places = useSearchPlaces(
  () => props.query,
  () => true,
)

const items = computed(() => places.data.value?.pages.flat() ?? [])
const searchable = computed(() => props.query.trim().length >= 2 && !/^[@#]|^https?:\/\//i.test(props.query.trim()))
</script>

<template>
  <div class="flex flex-col gap-6" data-search-place-list>
    <p v-if="!searchable" class="text-mute">Type at least two letters of a place name.</p>
    <div v-else-if="places.isPending.value" class="flex flex-col" aria-busy="true">
      <span v-for="n in 4" :key="n" class="my-2 h-14 animate-pulse rounded-2xl bg-tile motion-reduce:animate-none" />
    </div>
    <p v-else-if="places.isError.value" class="flex flex-wrap items-center gap-x-3 text-mute">
      Places did not load.
      <button type="button" class="min-h-touch text-small font-semibold text-accent" @click="places.refetch()">
        Try again
      </button>
    </p>
    <p v-else-if="!items.length" class="text-mute">No places match “{{ query.trim() }}”.</p>
    <ul v-else class="flex flex-col">
      <li v-for="place in items" :key="place.id" class="border-b border-line">
        <RouterLink
          :to="{ name: 'place', params: { id: place.id, slug: place.slug } }"
          class="flex items-center gap-4 py-3"
        >
          <span class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile">
            <AppIcon name="location-outline" :size="20" />
          </span>
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
              <span class="min-w-0 font-semibold [overflow-wrap:anywhere]">{{ place.name }}</span>
              <span
                v-if="place.pending"
                class="shrink-0 rounded-full bg-primary px-2 py-0.5 text-[11px] leading-4 font-semibold text-on-primary"
              >
                Waiting for review
              </span>
              <span
                v-else-if="place.community"
                class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-[11px] leading-4 font-semibold text-mute"
              >
                Community
              </span>
            </span>
            <span class="truncate text-caption text-mute">
              {{
                place.pending
                  ? [place.state || place.country, 'Only you can see this until a moderator checks it']
                      .filter(Boolean)
                      .join(' · ')
                  : searchPlaceLine(place, false)
              }}
            </span>
          </span>
          <span v-if="place.previews.length" aria-hidden="true" class="flex shrink-0 gap-1">
            <img
              v-for="(preview, index) in place.previews"
              :key="preview.id"
              :src="preview.url"
              alt=""
              loading="lazy"
              class="size-12 rounded-md bg-tile object-cover sm:size-14"
              :class="index === 2 ? 'max-sm:hidden' : ''"
            />
          </span>
        </RouterLink>
      </li>
    </ul>
    <button
      v-if="places.hasNextPage.value"
      type="button"
      class="min-h-touch self-start text-small font-semibold text-accent"
      :disabled="places.isFetchingNextPage.value"
      @click="places.fetchNextPage()"
    >
      {{ places.isFetchingNextPage.value ? 'Loading' : 'Show more places' }}
    </button>
    <p v-if="searchable" class="flex items-center gap-2.5 text-body text-ink-soft">
      <AppIcon name="location-outline" :size="18" class="shrink-0" />
      Missing a place? Add it from the location picker when you post.
    </p>
  </div>
</template>
