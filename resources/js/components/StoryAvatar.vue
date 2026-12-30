<script setup lang="ts">
import { ref } from 'vue'
import { useRouter, type RouteLocationRaw } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import StoryRing from '@/components/StoryRing.vue'
import { useOpenStory, useStoryRing } from '@/composables/useStoryRing'
import type { ProfileStory } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    accountId: string
    avatar?: string | null
    name: string
    label: string
    size: number
    to?: RouteLocationRaw | null
    story?: ProfileStory | null
    own?: boolean
  }>(),
  {
    avatar: null,
    to: null,
    story: null,
    own: false,
  },
)

const router = useRouter()
const ring = useStoryRing(
  () => props.accountId,
  () => props.story,
  () => props.own,
)
const openStory = useOpenStory()
const opening = ref(false)

async function open() {
  if (opening.value) {
    return
  }
  opening.value = true
  const opened = await openStory(props.accountId)
  opening.value = false
  if (!opened && props.to) {
    void router.push(props.to)
  }
}
</script>

<template>
  <button
    v-if="ring"
    type="button"
    class="shrink-0 rounded-full"
    :aria-label="own ? 'View your story' : `View ${label}’s story`"
    :aria-busy="opening || undefined"
    data-story-avatar
    @click="open"
  >
    <StoryRing :kind="ring.kind" :count="ring.count" :size="size">
      <Avatar :src="avatar" :name="name" :size="size" />
    </StoryRing>
  </button>
  <RouterLink v-else-if="to" :to="to" :aria-label="label" class="shrink-0 rounded-full">
    <Avatar :src="avatar" :name="name" :size="size" />
  </RouterLink>
  <Avatar v-else :src="avatar" :name="name" :size="size" />
</template>
