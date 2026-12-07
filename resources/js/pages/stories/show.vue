<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { fetchSharedStory } from '@/api/stories'
import { useStories } from '@/composables/useStories'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import type { StoryCarouselResponse } from '@/types/stories'

const props = defineProps<{
  username?: string
  id?: string
}>()

const router = useRouter()
const route = useRoute()
const queryClient = useQueryClient()
const stories = useStories()
const viewer = useStoryViewerState()
const opened = ref(false)
const sharing = ref(false)
const shareTried = ref(false)

const node = computed(() =>
  (stories.data.value ?? []).find((entry) => {
    if (entry.stories.length === 0) {
      return false
    }
    if (props.id) {
      return entry.profile_id === props.id
    }
    return entry.username === props.username || entry.username_acct === props.username
  }),
)

watch(
  node,
  (value) => {
    if (value && !opened.value) {
      opened.value = true
      viewer.open(value)
    }
  },
  { immediate: true },
)

watch(
  () => [stories.isSuccess.value, node.value] as const,
  async ([loaded, found]) => {
    const share = route.query.share
    if (!loaded || found || shareTried.value || typeof share !== 'string' || !/^\d+$/.test(share)) {
      return
    }
    shareTried.value = true
    sharing.value = true
    const shared = await fetchSharedStory(share).catch(() => null)
    if (shared) {
      queryClient.setQueryData<StoryCarouselResponse>(keys.stories(), (old) =>
        old && !old.nodes.some((entry) => entry.id === shared.id) ? { ...old, nodes: [...old.nodes, shared] } : old,
      )
    }
    sharing.value = false
  },
  { immediate: true },
)

watch(
  () => viewer.isOpen.value,
  (open) => {
    if (!open && opened.value) {
      router.replace({ name: 'home' })
    }
  },
)
</script>

<template>
  <section class="flex flex-col items-start gap-3 py-16">
    <p v-if="stories.isPending.value || node || sharing" class="text-mute">Loading stories.</p>
    <template v-else>
      <h1 class="font-display text-display">No stories to show.</h1>
      <p class="text-mute">These stories may have expired or been deleted.</p>
      <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
    </template>
  </section>
</template>
