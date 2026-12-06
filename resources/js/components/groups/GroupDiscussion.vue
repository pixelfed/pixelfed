<script setup lang="ts">
import { computed } from 'vue'
import GroupAside from '@/components/groups/GroupAside.vue'
import GroupComposer from '@/components/groups/GroupComposer.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import GroupPinnedPosts from '@/components/groups/GroupPinnedPosts.vue'
import GroupPostList from '@/components/groups/GroupPostList.vue'
import { useGroupPinned, useGroupPosts, useGroupTopics } from '@/composables/useGroups'
import type { Group } from '@/types/groups'

const props = defineProps<{
  group: Group
}>()

const posts = useGroupPosts(() => props.group.id)
const pinned = useGroupPinned(() => props.group.id)
const topics = useGroupTopics(() => props.group.id)

const self = computed(() => props.group.self)
const canPost = computed(() => !!self.value?.is_member && !!self.value.can_post)
const onlyPinned = computed(
  () =>
    (pinned.data.value?.length ?? 0) > 0 &&
    !posts.isPending.value &&
    !posts.isError.value &&
    (posts.data.value?.pages.every((page) => page.data.length === 0) ?? true),
)
</script>

<template>
  <div class="@container">
    <div class="flex items-start gap-10">
      <section class="flex min-w-0 flex-1 flex-col gap-6" aria-label="Discussion">
        <GroupComposer v-if="canPost" :group="group" />

        <div
          v-else-if="!self?.is_member"
          class="flex flex-wrap items-center justify-between gap-3 rounded-tile bg-tile py-3 pr-3 pl-5"
        >
          <p class="text-[15px] text-ink-soft">
            {{ self?.requested ? 'Waiting for an admin to approve your request.' : 'Join to post, comment and like.' }}
          </p>
          <GroupJoinButton :group="group" size="sm" />
        </div>

        <p v-else class="rounded-tile bg-tile px-5 py-4 text-[15px] text-ink-soft">
          Posting is paused for your account in this group.
        </p>

        <GroupPinnedPosts
          :group="group"
          :can-interact="!!self?.is_member"
          :can-comment="!!self?.is_member && !!self?.can_comment"
          :can-moderate="!!self?.can_moderate"
        />

        <GroupPostList
          v-if="!onlyPinned"
          :pages="posts.data.value?.pages"
          :pending="posts.isPending.value"
          :error="posts.isError.value"
          :has-next="posts.hasNextPage.value"
          :fetching-next="posts.isFetchingNextPage.value"
          :can-interact="!!self?.is_member"
          :can-comment="!!self?.is_member && !!self?.can_comment"
          :can-moderate="!!self?.can_moderate"
          :layout="group.media_layout"
          @more="posts.fetchNextPage()"
        >
          <template #empty>
            <span class="flex flex-col items-center gap-1">
              <strong class="font-semibold text-ink">No posts yet</strong>
              <span>{{ canPost ? 'Start the conversation with the first post.' : 'Check back soon.' }}</span>
            </span>
          </template>
        </GroupPostList>
      </section>

      <GroupAside :group="group" :topics="topics.data.value ?? []" class="hidden w-[300px] shrink-0 @3xl:flex" />
    </div>
  </div>
</template>
