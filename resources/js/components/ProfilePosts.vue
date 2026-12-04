<script setup lang="ts">
import { computed } from 'vue'
import PostCardDock from '@/components/PostCardDock.vue'
import PostCardRail from '@/components/PostCardRail.vue'
import PostGrid from '@/components/PostGrid.vue'
import ProfileRows from '@/components/ProfileRows.vue'
import { useLayout } from '@/composables/useLayout'
import type { ProfileView } from '@/composables/useProfileView'
import type { ProfileDisplay, Status } from '@/types/pixelfed'
import { visibleColumns } from '@/utils/profileDisplay'

const props = withDefaults(
  defineProps<{
    statuses: Status[]
    display: ProfileDisplay
    pinned?: string[]
    showText?: boolean
    view?: ProfileView
    compact?: boolean | null
  }>(),
  {
    pinned: () => [],
    showText: false,
    view: 'layout',
    compact: null,
  },
)

const { active, postStyle, isCompact } = useLayout()
const narrow = computed(() => props.compact ?? isCompact.value)
const columns = computed(() => visibleColumns(props.display, narrow.value))
</script>

<template>
  <div
    v-if="view === 'feed' && postStyle === 'dock'"
    data-profile-feed
    class="mx-auto flex w-full max-w-feed-dock flex-col gap-16 pt-4"
  >
    <PostCardDock v-for="status in statuses" :key="status.id" :status="status" :siblings="statuses" />
  </div>

  <div
    v-else-if="view === 'feed'"
    data-profile-feed
    class="mx-auto flex w-full flex-col"
    :class="active === 'rail' ? 'max-w-feed-rail' : 'max-w-feed-dock'"
  >
    <PostCardRail v-for="status in statuses" :key="status.id" :status="status" :siblings="statuses" />
  </div>

  <ProfileRows
    v-else-if="display.posts === 'rows'"
    :statuses="statuses"
    :pinned="pinned"
    :corners="display.corners"
    :show-text="showText"
  />

  <PostGrid
    v-else
    :data-profile-grid="display.posts"
    :statuses="statuses"
    :pinned="pinned"
    :show-text="showText"
    :variant="display.posts === 'masonry' ? 'masonry' : 'square'"
    :portrait="display.posts === 'portrait'"
    :columns="columns"
    :spacing="display.spacing"
    :corners="display.corners"
  />
</template>
