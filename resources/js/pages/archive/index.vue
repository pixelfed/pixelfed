<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import ArchiveList from '@/components/ArchiveList.vue'
import { useLayout } from '@/composables/useLayout'
import { useYearReviewConfig, useYearReviews } from '@/composables/useYearReview'

const EveryColorStrip = defineAsyncComponent(() => import('@/components/every-color/EveryColorStrip.vue'))

const { active } = useLayout()
const { enabled, openYear } = useYearReviewConfig()
const { years } = useYearReviews(enabled)
const past = computed(() => years.value.filter((item) => item.state === 'ready' && item.year !== openYear.value))
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-8' : ''">
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-2 text-center">
      <h1 class="font-display text-display">Archive</h1>
      <p class="flex items-center gap-1.5 text-[15px] text-mute">
        <AppIcon name="lock-closed-outline" :size="16" />
        Only you can see archived posts.
      </p>
    </header>

    <header v-else class="flex flex-col gap-1 pt-3.5 pb-4">
      <h1 class="font-display text-title">Archive</h1>
      <p class="flex items-center gap-1.5 text-caption text-mute">
        <AppIcon name="lock-closed-outline" :size="14" />
        Only you can see archived posts.
      </p>
    </header>

    <div v-if="past.length" class="flex flex-col gap-3" :class="active === 'dock' ? '' : 'pb-4'">
      <EveryColorStrip v-for="item in past" :key="item.year" :year="item.year" made />
    </div>

    <ArchiveList />
  </div>
</template>
