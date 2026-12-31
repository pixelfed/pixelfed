<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CollectionCover from '@/components/CollectionCover.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { appConfig } from '@/lib/config'
import type { CollectionThumbnail, CollectionWithPreviews } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  collection: CollectionWithPreviews
}>()

const { settings } = useFeedSettings()

const previews = computed<CollectionThumbnail[]>(() =>
  props.collection.previews?.length
    ? props.collection.previews
    : props.collection.thumbnail
      ? [props.collection.thumbnail]
      : [],
)
const title = computed(() => props.collection.title?.trim() || 'Untitled')
const meta = computed(
  () => `${props.collection.account.acct} · ${pluralize(props.collection.post_count, 'post', 'posts')}`,
)
const server = computed(() => {
  if (props.collection.domain) {
    return props.collection.domain
  }
  try {
    return new URL(props.collection.url).host
  } catch {
    return appConfig.domain
  }
})
const to = computed(() => ({ name: 'collection', params: { id: props.collection.id } }))

function cellHidden(thumb: CollectionThumbnail): boolean {
  return props.collection.sensitive || (settings.value.blurSensitive && !!thumb.sensitive)
}
</script>

<template>
  <div data-collection-link class="flex flex-col gap-2">
    <p class="flex items-center gap-1.5 text-caption text-mute">
      <AppIcon name="albums-outline" :size="14" />
      Collection from {{ server }}
    </p>
    <article class="flex flex-col gap-4 rounded-[24px] border border-line p-4 sm:p-5">
      <RouterLink :to="to" tabindex="-1" aria-hidden="true" class="grid grid-cols-4 gap-1">
        <span v-for="index in 4" :key="index" class="relative block aspect-square overflow-hidden rounded-lg bg-tile">
          <CollectionCover
            v-if="previews[index - 1]"
            :thumb="previews[index - 1]"
            :hidden="cellHidden(previews[index - 1])"
            :icon-size="18"
          />
        </span>
      </RouterLink>
      <div class="flex items-center gap-3">
        <span class="flex min-w-0 flex-1 flex-col gap-1.5">
          <span class="truncate font-display text-title">{{ title }}</span>
          <span class="flex min-w-0 items-center gap-1.5 text-small text-mute">
            <Avatar :src="collection.account.avatar" :name="collection.account.acct" :size="20" />
            <span class="truncate">{{ meta }}</span>
          </span>
        </span>
        <RouterLink
          :to="to"
          class="inline-flex h-10 shrink-0 items-center rounded-full bg-primary px-[18px] text-small font-semibold text-on-primary"
        >
          Open
        </RouterLink>
      </div>
    </article>
  </div>
</template>
