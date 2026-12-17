<script setup lang="ts">
import FilteredPost from '@/components/FilteredPost.vue'
import PostCardDock from '@/components/PostCardDock.vue'
import PostCardRail from '@/components/PostCardRail.vue'
import PostGrid from '@/components/PostGrid.vue'
import { useGridView } from '@/composables/useGridView'
import { useLayout } from '@/composables/useLayout'
import { useStatusFilters } from '@/composables/useStatusFilters'
import type { Status } from '@/types/pixelfed'
import type { FilterContext } from '@/types/settings'

const props = withDefaults(
  defineProps<{
    statuses: Status[]
    showText?: boolean
    filterContext?: FilterContext | null
  }>(),
  {
    showText: false,
    filterContext: null,
  },
)

const { active, postStyle } = useLayout()
const { view } = useGridView()
const { verdict } = useStatusFilters(() => props.filterContext)
</script>

<template>
  <div v-if="view === 'feed' && postStyle === 'dock'" class="mx-auto flex w-full max-w-feed-dock flex-col gap-16 pt-4">
    <FilteredPost v-for="status in statuses" :key="status.id" :verdict="verdict(status)">
      <template #default="{ blur }">
        <PostCardDock :status="status" :siblings="statuses" :filter-blur="blur" />
      </template>
    </FilteredPost>
  </div>

  <div
    v-else-if="view === 'feed'"
    class="mx-auto flex w-full flex-col"
    :class="active === 'rail' ? 'max-w-feed-rail' : 'max-w-feed-dock'"
  >
    <FilteredPost v-for="status in statuses" :key="status.id" :verdict="verdict(status)" variant="rail">
      <template #default="{ blur }">
        <PostCardRail :status="status" :siblings="statuses" :filter-blur="blur" />
      </template>
    </FilteredPost>
  </div>

  <PostGrid
    v-else
    :statuses="statuses"
    :variant="view === 'masonry' ? 'masonry' : 'square'"
    :show-text="showText"
    :filter-context="filterContext"
  />
</template>
