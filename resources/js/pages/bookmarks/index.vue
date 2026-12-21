<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import PostViews from '@/components/PostViews.vue'
import ViewSwitcher from '@/components/ViewSwitcher.vue'
import { useBookmarks } from '@/composables/useBookmarks'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'

const { t } = useI18n()
const { active } = useLayout()
const sentinel = ref<HTMLElement | null>(null)
const bookmarks = useBookmarks()

const posts = computed(() => bookmarks.data.value?.pages.flatMap((page) => page.data) ?? [])

useInfiniteScroll(sentinel, () => {
  if (bookmarks.hasNextPage.value && !bookmarks.isFetchingNextPage.value) {
    bookmarks.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-8' : ''">
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-2 text-center">
      <h1 class="font-display text-display">{{ t('webui.bookmarks.title') }}</h1>
      <p class="flex items-center gap-1.5 text-[15px] text-mute">
        <AppIcon name="lock-closed-outline" :size="16" />
        {{ t('webui.bookmarks.only_you') }}
      </p>
      <ViewSwitcher variant="dock" class="mt-3" />
    </header>

    <header v-else class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 pt-3.5 pb-4">
      <div class="flex min-w-0 flex-col gap-1">
        <h1 class="font-display text-title">{{ t('webui.bookmarks.title') }}</h1>
        <p class="flex items-center gap-1.5 text-caption text-mute">
          <AppIcon name="lock-closed-outline" :size="14" />
          {{ t('webui.bookmarks.only_you') }}
        </p>
      </div>
      <ViewSwitcher variant="rail" />
    </header>

    <PostGridSkeleton v-if="bookmarks.isPending.value" />

    <p v-else-if="bookmarks.isError.value" class="py-10 text-center text-mute">
      {{ t('webui.bookmarks.load_failed') }}
    </p>

    <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">
      {{ t('webui.bookmarks.empty') }}
    </p>

    <PostViews v-else :statuses="posts" />

    <div ref="sentinel" class="h-px" />
  </div>
</template>
