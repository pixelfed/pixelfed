<script setup lang="ts">
import { useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed } from 'vue'
import { keys } from '@/api/keys'
import { fetchTimelineSettings, updateTimelineSettings } from '@/api/settings'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import PostCardDock from '@/components/PostCardDock.vue'
import PostCardRail from '@/components/PostCardRail.vue'
import PostGrid from '@/components/PostGrid.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useFeed } from '@/composables/useFeed'
import { useFeedSettings, type FeedCorners, type FeedDensity, type FeedSettings } from '@/composables/useFeedSettings'
import { useLayout } from '@/composables/useLayout'
import { useMediaFit } from '@/composables/useMediaFit'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useSettingsResource } from '@/composables/useSettings'
import { uniqueStatuses } from '@/composables/useStatus'
import { timelineKey } from '@/composables/useTimeline'
import type { Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'
import type { MediaFit } from '@/utils/media'

const queryClient = useQueryClient()
const { settings, update, closeCustomize } = useFeedSettings()
const { feed, tag, circle } = useFeed()
const { postStyle } = useLayout()
const { fit, setFit } = useMediaFit()
const { config } = useSiteConfig()

const timelines = useSettingsResource({
  section: 'timelines',
  fetch: fetchTimelineSettings,
  update: updateTimelineSettings,
  onSaved: () => queryClient.resetQueries({ queryKey: keys.timeline('home') }),
})

const DENSITIES: { key: FeedDensity; label: string }[] = [
  { key: 'cards', label: 'Cards' },
  { key: 'compact', label: 'Compact' },
  { key: 'grid', label: 'Grid' },
]

const CORNERS: { key: FeedCorners; label: string }[] = [
  { key: 'none', label: 'Sharp' },
  { key: 'light', label: 'Light' },
  { key: 'rounded', label: 'Rounded' },
]

const FITS: { key: MediaFit; label: string }[] = [
  { key: 'crop', label: 'Crop' },
  { key: 'fit', label: 'Fit' },
  { key: 'shape', label: 'True shape' },
]

type Toggle = { key: keyof Omit<FeedSettings, 'density' | 'corners'>; label: string; hint: string }

const STORIES: Toggle = { key: 'stories', label: 'Stories', hint: 'The row of stories above Home' }

const SHOW: Toggle[] = [
  { key: 'counts', label: 'Like and share counts', hint: 'Numbers beside the icons' },
  { key: 'likedBy', label: 'Liked by line', hint: 'Who you follow liked it' },
]

const PHOTOS: Toggle[] = [
  { key: 'blurSensitive', label: 'Blur sensitive photos', hint: 'Tap to reveal each one' },
  { key: 'altBadges', label: 'ALT badges', hint: 'Mark photos that have alt text' },
]

const FEEDS_SHOWN: Toggle[] = [
  { key: 'local', label: 'Local', hint: 'Posts from this server' },
  { key: 'network', label: 'Network', hint: 'Posts from across the fediverse' },
  { key: 'hashtags', label: 'Hashtags', hint: 'Posts from hashtags you follow' },
]

const CIRCLES_SHOWN: Toggle = { key: 'circles', label: 'Circles', hint: "Posts shared with circles you're in" }

const feedToggles = computed(() =>
  config.value?.features?.circles === true ? [...FEEDS_SHOWN, CIRCLES_SHOWN] : FEEDS_SHOWN,
)

const CARD_ONLY: Toggle['key'][] = ['counts', 'likedBy', 'altBadges']

function unavailable(key: Toggle['key']): string | null {
  if (settings.value.density === 'grid' && CARD_ONLY.includes(key)) {
    return 'Not shown in Grid'
  }
  if (key === 'likedBy' && postStyle.value === 'dock') {
    return 'Not shown in the Dock layout'
  }
  return null
}

function toggle(key: Toggle['key'], value: boolean) {
  update({ [key]: value } as Partial<FeedSettings>)
}

function cachedPosts(): Status[] {
  const current = keys.timeline(timelineKey(feed.value, feed.value === 'circles' ? circle.value : tag.value))
  const exact = queryClient.getQueryData<InfiniteData<Paginated<Status>>>(current)
  const pages =
    exact?.pages ??
    queryClient
      .getQueryCache()
      .findAll({ queryKey: keys.timelines() })
      .filter((query) => (query.state.data as InfiniteData<Paginated<Status>> | undefined)?.pages?.length)
      .toSorted((a, b) => b.state.dataUpdatedAt - a.state.dataUpdatedAt)
      .map((query) => (query.state.data as InfiniteData<Paginated<Status>>).pages)[0] ??
    []
  return uniqueStatuses(pages.flatMap((page) => page.data)).slice(0, 9)
}

const samples = cachedPosts()
const withMedia = samples.filter((status) => (status.reblog ?? status).media_attachments?.length)
const preview = computed(() => {
  if (settings.value.density === 'grid') {
    return samples
  }
  const pool = withMedia.length ? withMedia : samples
  return pool.slice(0, settings.value.density === 'compact' ? 2 : 1)
})
const shares = computed(() => timelines.data.value?.reblogs_enabled)
const storiesEnabled = computed(() => config.value?.features?.stories === true)
</script>

<template>
  <ModalShell
    label="Customize feed"
    padding="p-0 sm:p-6"
    panel="h-full w-full sm:h-[min(840px,100%)] sm:max-w-[880px]"
    @close="closeCustomize"
  >
    <div class="flex w-full overflow-hidden bg-surface sm:rounded-tile">
      <div class="flex min-w-0 flex-1 flex-col md:w-[400px] md:flex-none md:border-r md:border-line">
        <header class="flex h-16 shrink-0 items-center justify-between pr-3 pl-7">
          <h2 class="font-display text-title">Customize feed</h2>
          <IconButton icon="close" label="Close" @click="closeCustomize" />
        </header>

        <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-7 pt-1 pb-6">
          <section class="flex flex-col gap-3" aria-labelledby="customize-look">
            <h3 id="customize-look" class="text-small font-semibold text-mute">Look</h3>
            <div class="flex flex-col gap-2">
              <span id="customize-density" class="text-[15px]">Density</span>
              <div role="radiogroup" aria-labelledby="customize-density" class="flex gap-1 rounded-full bg-tile p-1">
                <button
                  v-for="option in DENSITIES"
                  :key="option.key"
                  type="button"
                  role="radio"
                  :aria-checked="settings.density === option.key"
                  class="flex h-9 flex-1 basis-0 items-center justify-center rounded-full text-small font-semibold"
                  :class="settings.density === option.key ? 'bg-primary text-on-primary' : ''"
                  @click="update({ density: option.key })"
                >
                  {{ option.label }}
                </button>
              </div>
            </div>
            <div class="flex flex-col gap-2">
              <span id="customize-fit" class="text-[15px]">Photo shapes</span>
              <div role="radiogroup" aria-labelledby="customize-fit" class="flex gap-1 rounded-full bg-tile p-1">
                <button
                  v-for="option in FITS"
                  :key="option.key"
                  type="button"
                  role="radio"
                  :aria-checked="fit === option.key"
                  class="flex h-9 flex-1 basis-0 items-center justify-center rounded-full text-small font-semibold"
                  :class="fit === option.key ? 'bg-primary text-on-primary' : ''"
                  @click="setFit(option.key)"
                >
                  {{ option.label }}
                </button>
              </div>
            </div>
            <div class="flex flex-col gap-2">
              <span id="customize-corners" class="text-[15px]">Corners</span>
              <div role="radiogroup" aria-labelledby="customize-corners" class="flex gap-1 rounded-full bg-tile p-1">
                <button
                  v-for="option in CORNERS"
                  :key="option.key"
                  type="button"
                  role="radio"
                  :aria-checked="settings.corners === option.key"
                  class="flex h-9 flex-1 basis-0 items-center justify-center rounded-full text-small font-semibold"
                  :class="settings.corners === option.key ? 'bg-primary text-on-primary' : ''"
                  @click="update({ corners: option.key })"
                >
                  {{ option.label }}
                </button>
              </div>
            </div>
          </section>

          <section class="flex flex-col" aria-labelledby="customize-show">
            <h3 id="customize-show" class="text-small font-semibold text-mute">Show in the feed</h3>
            <SwitchRow
              v-if="storiesEnabled"
              :model-value="settings.stories"
              :label="STORIES.label"
              :hint="STORIES.hint"
              @update:model-value="(value) => toggle(STORIES.key, value)"
            />
            <SwitchRow
              :model-value="shares ?? true"
              label="Shares"
              hint="Posts people you follow shared"
              :disabled="shares === undefined"
              @update:model-value="(value) => timelines.save({ reblogs_enabled: value })"
            />
            <SwitchRow
              v-for="option in SHOW"
              :key="option.key"
              :model-value="settings[option.key]"
              :label="option.label"
              :hint="unavailable(option.key) ?? option.hint"
              :disabled="!!unavailable(option.key)"
              @update:model-value="(value) => toggle(option.key, value)"
            />
          </section>

          <section class="flex flex-col" aria-labelledby="customize-photos">
            <h3 id="customize-photos" class="text-small font-semibold text-mute">Photos</h3>
            <SwitchRow
              v-for="option in PHOTOS"
              :key="option.key"
              :model-value="settings[option.key]"
              :label="option.label"
              :hint="unavailable(option.key) ?? option.hint"
              :disabled="!!unavailable(option.key)"
              @update:model-value="(value) => toggle(option.key, value)"
            />
          </section>

          <section class="flex flex-col" aria-labelledby="customize-feeds">
            <h3 id="customize-feeds" class="text-small font-semibold text-mute">Feeds in the menu</h3>
            <SwitchRow
              v-for="option in feedToggles"
              :key="option.key"
              :model-value="settings[option.key]"
              :label="option.label"
              :hint="option.hint"
              @update:model-value="(value) => toggle(option.key, value)"
            />
          </section>
        </div>

        <p class="shrink-0 border-t border-line px-7 py-3 text-caption text-mute">
          Saved in this browser. Shares follow your account.
        </p>
      </div>

      <div class="hidden min-w-0 flex-1 flex-col items-center gap-3 overflow-hidden bg-tile px-6 pt-5 md:flex">
        <p class="text-caption font-semibold tracking-[0.04em] text-mute uppercase">Preview</p>
        <div v-if="preview.length" inert aria-hidden="true" class="w-[470px] shrink-0 [zoom:0.86]">
          <PostGrid
            v-if="settings.density === 'grid'"
            :statuses="preview"
            :variant="fit === 'shape' ? 'masonry' : 'square'"
            :contain="fit === 'fit'"
          />
          <div v-else class="flex flex-col rounded-2xl bg-bg px-4" :class="postStyle === 'dock' ? 'gap-10 py-4' : ''">
            <template v-for="status in preview" :key="status.id">
              <PostCardDock v-if="postStyle === 'dock'" :status="status" :compact="settings.density === 'compact'" />
              <PostCardRail v-else :status="status" :compact="settings.density === 'compact'" />
            </template>
          </div>
        </div>
        <p v-else class="mt-10 max-w-60 text-center text-small text-pretty text-mute">
          Posts from your feed show here once it loads.
        </p>
      </div>
    </div>
  </ModalShell>
</template>
