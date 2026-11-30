<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import CollectionList from '@/components/CollectionList.vue'
import PostGrid from '@/components/PostGrid.vue'
import ProfileHeader from '@/components/ProfileHeader.vue'
import ProfileTabs, { type ProfileTab } from '@/components/ProfileTabs.vue'
import { useAccount, useAccountStatuses } from '@/composables/useAccount'
import { useRelationship } from '@/composables/useFollow'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'

const props = defineProps<{
  username: string
}>()

const { active } = useLayout()
const { user } = useSession()

const route = useRoute()

const tab = ref<ProfileTab>(route.query.tab === 'collections' ? 'collections' : 'posts')
const sentinel = ref<HTMLElement | null>(null)

const account = useAccount(() => props.username)
const accountId = computed(() => account.data.value?.id)
const isSelf = computed(() => !!user.value && user.value.id === accountId.value)
const feed = computed(() => (tab.value === 'shares' ? 'shares' : 'posts'))
const statuses = useAccountStatuses(accountId, feed)

useRelationship(
  accountId,
  computed(() => !!user.value && !isSelf.value),
)

const posts = computed(() => statuses.data.value?.pages.flatMap((page) => page.data) ?? [])
const notFound = computed(() => isAxiosError(account.error.value) && account.error.value.response?.status === 404)
const needsLogin = computed(
  () => isAxiosError(statuses.error.value) && [401, 403].includes(statuses.error.value.response?.status ?? 0),
)

watch(
  () => props.username,
  () => {
    tab.value = 'posts'
  },
)

useInfiniteScroll(sentinel, () => {
  if (tab.value !== 'collections' && statuses.hasNextPage.value && !statuses.isFetchingNextPage.value) {
    statuses.fetchNextPage()
  }
})
</script>

<template>
  <div
    v-if="account.isPending.value"
    class="flex animate-pulse flex-col items-center gap-4 py-16 motion-reduce:animate-none"
    aria-hidden="true"
  >
    <span class="size-28 rounded-full bg-tile" />
    <span class="h-4 w-40 rounded-full bg-tile" />
  </div>

  <section v-else-if="!account.data.value" class="flex flex-col items-start gap-3 py-16">
    <h1 class="font-display text-display">
      {{ notFound ? 'This page is not available.' : 'This profile did not load.' }}
    </h1>
    <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
  </section>

  <div v-else class="flex flex-col" :class="active === 'dock' ? 'gap-10' : 'pt-10'">
    <ProfileHeader :account="account.data.value" :variant="active" :is-self="isSelf" :can-follow="!!user" />

    <div class="flex flex-col" :class="active === 'dock' ? 'gap-4' : ''">
      <ProfileTabs v-model="tab" />

      <CollectionList
        v-if="tab === 'collections'"
        :account-id="account.data.value.id"
        :variant="active"
        :is-self="isSelf"
      />

      <template v-else>
        <div
          v-if="statuses.isPending.value"
          class="grid animate-pulse grid-cols-3 gap-1 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <span v-for="n in 6" :key="n" class="aspect-square rounded-md bg-tile" />
        </div>

        <p v-else-if="needsLogin" class="py-10 text-center text-mute">
          <RouterLink :to="{ name: 'login', query: { next: $route.fullPath } }" class="font-semibold text-accent">
            Log in
          </RouterLink>
          to see posts.
        </p>

        <p v-else-if="statuses.isError.value" class="py-10 text-center text-mute">Posts did not load.</p>

        <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">
          {{ tab === 'shares' ? 'No shares yet.' : 'No posts yet.' }}
        </p>

        <PostGrid v-else :statuses="posts" :variant="active === 'dock' ? 'masonry' : 'square'" />
      </template>
    </div>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
