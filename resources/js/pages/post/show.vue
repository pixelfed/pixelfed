<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import PostDetail from '@/components/PostDetail.vue'
import { useLayout } from '@/composables/useLayout'
import { useStatus } from '@/composables/useStatus'

const props = defineProps<{
  username: string
  id: string
}>()

const { isCompact } = useLayout()
const status = useStatus(() => props.id)

const notFound = computed(() => isAxiosError(status.error.value) && status.error.value.response?.status === 404)
</script>

<template>
  <section v-if="!status.data.value" class="flex flex-col items-start gap-3 py-16">
    <p v-if="status.isPending.value" class="text-mute">Loading.</p>
    <template v-else>
      <h1 class="font-display text-display">
        {{ notFound ? 'This page is not available.' : 'This post did not load.' }}
      </h1>
      <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
    </template>
  </section>

  <PostDetail v-else-if="isCompact" :status="status.data.value" variant="stack" />

  <div v-else class="py-7">
    <div class="h-[min(820px,calc(100dvh-140px))] overflow-hidden rounded-2xl border border-line">
      <PostDetail :status="status.data.value" variant="split" />
    </div>
  </div>
</template>
