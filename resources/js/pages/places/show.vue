<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import PostViews from '@/components/PostViews.vue'
import SuggestPlaceModal from '@/components/SuggestPlaceModal.vue'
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

const { t } = useI18n()
const { active } = useLayout()
const router = useRouter()
const sentinel = ref<HTMLElement | null>(null)
const suggesting = ref(false)
const notice = ref('')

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
const approximate = computed(() => place.data.value?.approximate === true)
const mapUrl = computed(() => {
  const value = place.data.value
  if (value?.lat == null || value?.long == null) {
    return null
  }
  if (value.approximate) {
    return `https://www.openstreetmap.org/#map=7/${value.lat}/${value.long}`
  }
  return `https://www.openstreetmap.org/?mlat=${value.lat}&mlon=${value.long}#map=12/${value.lat}/${value.long}`
})
const mapLabel = computed(() =>
  approximate.value ? t('webui.places.view_area_on_map') : t('webui.places.view_on_map'),
)
const status = computed(() => {
  const value = place.data.value
  if (value?.pending) {
    return t('webui.places.pending')
  }
  return value?.community ? t('webui.places.community') : ''
})

watch(
  () => place.data.value?.merged_into,
  (target) => {
    if (target?.id && target.slug) {
      void router.replace({ name: 'place', params: { id: String(target.id), slug: target.slug } })
    }
  },
  { immediate: true },
)

function sent() {
  suggesting.value = false
  notice.value = t('webui.places.suggestion_sent')
}

useDocumentTitle(() =>
  place.data.value
    ? [name.value, area.value].filter(Boolean).join(', ')
    : notFound.value
      ? t('webui.common.not_found')
      : null,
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
      {{ notFound ? t('webui.places.unavailable') : t('webui.places.load_failed') }}
    </h1>
    <RouterLink :to="{ name: 'search' }" class="text-small font-semibold text-accent">
      {{ t('webui.places.search_instead') }}
    </RouterLink>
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
        <p v-if="status" class="text-small text-mute" data-place-status>{{ status }}</p>
        <div class="flex flex-wrap items-center justify-center gap-x-5">
          <a
            v-if="mapUrl"
            :href="mapUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex min-h-touch items-center gap-1.5 text-small font-semibold text-accent"
          >
            {{ mapLabel }}
            <AppIcon name="open-outline" :size="16" />
          </a>
          <button
            v-if="place.data.value"
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-accent"
            data-place-suggest
            @click="suggesting = true"
          >
            {{ t('webui.places.suggest_edit') }}
          </button>
        </div>
        <p v-if="notice" role="status" class="text-small font-semibold">{{ notice }}</p>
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
        <p v-if="status" class="text-small text-mute" data-place-status>{{ status }}</p>
        <div class="flex flex-wrap items-center gap-x-5">
          <a
            v-if="mapUrl"
            :href="mapUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex min-h-touch items-center gap-1.5 text-small font-semibold text-accent"
          >
            {{ mapLabel }}
            <AppIcon name="open-outline" :size="16" />
          </a>
          <button
            v-if="place.data.value"
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-accent"
            data-place-suggest
            @click="suggesting = true"
          >
            {{ t('webui.places.suggest_edit') }}
          </button>
        </div>
        <p v-if="notice" role="status" class="text-small font-semibold">{{ notice }}</p>
      </div>
    </header>

    <div class="flex flex-col" :class="active === 'dock' ? 'gap-4' : ''">
      <div class="flex items-center justify-end" :class="active === 'dock' ? '' : 'border-t border-line py-1'">
        <ViewSwitcher :variant="active" />
      </div>

      <PostGridSkeleton v-if="timeline.isPending.value" />

      <p v-else-if="timeline.isError.value" class="py-10 text-center text-mute">
        {{ t('webui.places.posts_load_failed') }}
      </p>

      <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">
        {{ t('webui.places.no_posts') }}
      </p>

      <PostViews v-else :statuses="posts" />
    </div>

    <div ref="sentinel" class="h-px" />

    <SuggestPlaceModal
      v-if="suggesting && place.data.value"
      :place="place.data.value"
      @close="suggesting = false"
      @sent="sent"
    />
  </div>
</template>
