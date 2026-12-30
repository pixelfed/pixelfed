<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GroupAside from '@/components/groups/GroupAside.vue'
import GroupComposer from '@/components/groups/GroupComposer.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import GroupPinnedPosts from '@/components/groups/GroupPinnedPosts.vue'
import GroupPostList from '@/components/groups/GroupPostList.vue'
import { useGroupPinned, useGroupPosts, useGroupTopics } from '@/composables/useGroups'
import type { Group } from '@/types/groups'
import { canInteractIn } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const posts = useGroupPosts(() => props.group.id)
const pinned = useGroupPinned(() => props.group.id)
const topics = useGroupTopics(() => props.group.id)

const self = computed(() => props.group.self)
const canPost = computed(() => !!self.value?.is_member && !!self.value.can_post)
const canInteract = computed(() => canInteractIn(props.group))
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
        <p
          v-if="group.remote"
          class="flex items-start gap-2.5 rounded-2xl bg-tile px-4 py-3.5 text-[14px] leading-[1.45] text-ink-soft"
          data-group-remote-notice
        >
          <AppIcon name="information-circle-outline" :size="18" class="mt-px shrink-0" />
          <span>
            This group lives on {{ group.remote.host }}. Its admins and rules are there.
            <template v-if="!self?.is_member">Showing recent posts; join to see new ones as they arrive.</template>
          </span>
        </p>

        <div v-if="canPost && group.remote" class="flex flex-col gap-2">
          <GroupComposer :group="group" />
          <p class="px-4 text-caption text-pretty text-mute" data-group-remote-hint>
            <template v-if="group.remote.style === 'wall'">
              Posts go on the group's wall on {{ group.remote.host }}. Comments load when you open a post.
            </template>
            <template v-else-if="group.remote.style === 'boost'">
              Posts mention
              <strong class="font-semibold text-ink">@{{ group.acct }}</strong>
              so the group shares them with its members.
            </template>
            <template v-else>Posts go to {{ group.remote.host }} and follow its rules.</template>
          </p>
        </div>
        <GroupComposer v-else-if="canPost" :group="group" />

        <div
          v-else-if="!self?.is_member"
          class="flex flex-wrap items-center justify-between gap-3 rounded-tile bg-tile py-3 pr-3 pl-5"
        >
          <p class="text-[15px] text-ink-soft">
            {{
              self?.requested
                ? group.remote
                  ? `Waiting for ${group.remote.host} to confirm.`
                  : 'Waiting for an admin to approve your request.'
                : group.open_interactions
                  ? 'Join to post. Anyone signed in can comment and like.'
                  : 'Join to post, comment and like.'
            }}
          </p>
          <GroupJoinButton :group="group" size="sm" />
        </div>

        <p v-else class="rounded-tile bg-tile px-5 py-4 text-[15px] text-ink-soft">
          {{
            group.remote?.posting_restricted
              ? 'Only moderators can post in this group.'
              : 'Posting is paused for your account in this group.'
          }}
        </p>

        <GroupPinnedPosts
          :group="group"
          :can-interact="canInteract"
          :can-comment="canInteract && !!self?.can_comment"
          :can-moderate="!!self?.can_moderate"
        />

        <GroupPostList
          v-if="!onlyPinned"
          :pages="posts.data.value?.pages"
          :pending="posts.isPending.value"
          :error="posts.isError.value"
          :has-next="posts.hasNextPage.value"
          :fetching-next="posts.isFetchingNextPage.value"
          :can-interact="canInteract"
          :can-comment="canInteract && !!self?.can_comment"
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
