<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupCommentComposer from '@/components/groups/GroupCommentComposer.vue'
import GroupCommentItem from '@/components/groups/GroupCommentItem.vue'
import GroupPostCard from '@/components/groups/GroupPostCard.vue'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
import { focusFromQuery, provideCommentFocus, withoutFocus } from '@/composables/useCommentFocus'
import {
  useFreshGroupComments,
  useGroup,
  useGroupComments,
  useGroupPost,
  useLinkedGroupThread,
} from '@/composables/useGroups'
import { useLayout } from '@/composables/useLayout'
import { motionReduced } from '@/composables/useMotion'
import { loginUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import type { GroupComment, GroupCommentSort } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { pluralize } from '@/utils/format'
import { canInteractIn, groupRoute } from '@/utils/groups'

const props = defineProps<{
  id: string
  postId: string
}>()

const route = useRoute()
const router = useRouter()
const { active } = useLayout()
const group = useGroup(() => props.id)
const post = useGroupPost(
  () => props.id,
  () => props.postId,
)
const SORTS: { value: GroupCommentSort; label: string; hint: string }[] = [
  { value: 'top', label: 'Top comments', hint: 'The most liked comments first' },
  { value: 'newest', label: 'Newest', hint: 'The latest comments first' },
  { value: 'oldest', label: 'Oldest', hint: 'In the order they were posted' },
]

const linked = computed(() => focusFromQuery(route.query))
const thread = useLinkedGroupThread(
  () => props.id,
  () => props.postId,
  linked,
  () => post.isSuccess.value,
)
const threadRoot = computed(() => thread.data.value?.pages[0]?.data[0] ?? null)
const threadMode = computed(
  () => !!linked.value && !thread.isError.value && (thread.isPending.value || !!threadRoot.value),
)
const threadGone = computed(() => !!linked.value && thread.isSuccess.value && !threadRoot.value)
const focus = provideCommentFocus()
const section = ref<HTMLElement | null>(null)
const opening = ref(false)

const sort = ref<GroupCommentSort>('top')
const comments = useGroupComments(
  () => props.id,
  () => props.postId,
  null,
  () => post.isSuccess.value && !threadMode.value,
  sort,
)
const sortLabel = computed(() => SORTS.find((option) => option.value === sort.value)?.label ?? 'Top comments')

const replyTo = ref<GroupComment | null>(null)

const self = computed(() => group.data.value?.self ?? null)
const canInteract = computed(() => canInteractIn(group.data.value))
const canComment = computed(() => canInteract.value && !!self.value?.can_comment && !post.data.value?.comments_disabled)
const canModerate = computed(() => !!self.value?.can_moderate)
const list = computed(() => comments.data.value?.pages.flatMap((page) => page.data) ?? [])
const fresh = useFreshGroupComments(
  () => props.id,
  () => props.postId,
)
const freshList = computed(() => {
  const loaded = new Set(list.value.map((comment) => comment.id))
  return fresh.data.value.pages.flatMap((page) => page.data).filter((comment) => !loaded.has(comment.id))
})
const forbidden = computed(() => isAxiosError(post.error.value) && post.error.value.response?.status === 403)
const groupName = computed(() => group.data.value?.name ?? post.data.value?.group?.name ?? 'Group')
const groupAvatar = computed(() => group.data.value?.avatar ?? post.data.value?.group?.avatar ?? null)
const signInWall = computed(() => appConfig.guest && !!group.data.value?.signed_in_only)

watch(
  () => [threadRoot.value?.id, linked.value?.comment] as const,
  async ([rootId, commentId]) => {
    if (!rootId || !commentId) {
      focus.stop()
      return
    }
    focus.setPath([rootId, commentId])
    await nextTick()
    const row = section.value?.querySelector(`[data-comment="${commentId}"]`)
    if (!row) {
      return
    }
    focus.start(commentId)
    row.scrollIntoView({ block: 'center', behavior: motionReduced() ? 'auto' : 'smooth' })
  },
  { flush: 'post' },
)

async function viewAll() {
  opening.value = true
  await comments.refetch().catch(() => null)
  opening.value = false
  focus.stop()
  await router.replace({ query: withoutFocus(route.query) })
  await nextTick()
  section.value?.scrollIntoView({ block: 'start', behavior: motionReduced() ? 'auto' : 'smooth' })
}

function onPosted(comment: GroupComment) {
  if (threadMode.value && !comment.in_reply_to_id) {
    viewAll()
  }
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[640px] flex-col gap-6" :class="active === 'dock' ? '' : 'pt-6'">
    <RouterLink
      :to="groupRoute(id)"
      class="flex min-h-touch items-center gap-2.5 self-start rounded-full py-1 pr-4 pl-1 hover:bg-tile"
    >
      <AppIcon name="chevron-back" :size="18" class="text-mute" data-page-back />
      <GroupAvatar :src="groupAvatar" :name="groupName" :size="32" />
      <span class="truncate font-semibold">{{ groupName }}</span>
    </RouterLink>

    <div v-if="post.isPending.value" class="flex flex-col gap-3" aria-busy="true" aria-label="Loading post">
      <div class="flex items-center gap-3">
        <span class="size-10 rounded-full bg-tile" />
        <span class="h-3.5 w-28 rounded-full bg-tile" />
      </div>
      <span class="h-3.5 w-4/5 rounded-full bg-tile" />
      <span class="aspect-[16/10] rounded-2xl bg-tile" />
    </div>

    <div v-else-if="forbidden" class="flex flex-col items-center gap-3 rounded-tile bg-tile px-6 py-12 text-center">
      <AppIcon :name="signInWall ? 'log-in-outline' : 'lock-closed-outline'" :size="28" />
      <h1 class="font-display text-title-sm">
        {{ signInWall ? 'Log in to see this post' : 'This post is in a private group' }}
      </h1>
      <p class="max-w-[340px] text-[15px] text-pretty text-ink-soft">
        {{
          signInWall
            ? 'The admins only share this group with people who are logged in.'
            : 'Join the group to see what members share.'
        }}
      </p>
      <a v-if="signInWall" :href="loginUrl(route.fullPath)" :class="[primaryButton, 'mt-1']">Log in</a>
      <RouterLink v-else :to="groupRoute(id)" class="mt-1 text-small font-semibold text-accent">
        Go to the group
      </RouterLink>
    </div>

    <GroupUnavailable
      v-else-if="post.isError.value || !post.data.value"
      :error="post.error.value"
      title="This post is not available"
    />

    <template v-else>
      <GroupPostCard
        :post="post.data.value"
        :can-interact="canInteract"
        :can-moderate="canModerate"
        :layout="group.data.value?.media_layout"
        detail
        class="border-b border-line pb-5"
      />

      <section ref="section" class="flex scroll-mt-24 flex-col gap-4" aria-labelledby="group-post-comments">
        <template v-if="threadMode">
          <h2 id="group-post-comments" class="sr-only">Comment thread</h2>
          <div v-if="thread.isPending.value" class="flex flex-col gap-4" aria-busy="true">
            <div v-for="index in 2" :key="index" class="flex items-center gap-2.5">
              <span class="size-8 rounded-full bg-tile" />
              <span class="h-10 w-3/5 rounded-[4px_18px_18px_18px] bg-tile" />
            </div>
          </div>
          <GroupCommentItem
            v-else-if="threadRoot"
            :key="`${threadRoot.id}:${linked?.comment}`"
            :comment="threadRoot"
            :group-id="id"
            :post-author-id="post.data.value.account.id"
            :can-interact="canComment"
            :can-moderate="canModerate"
            :reply-target="replyTo"
            :expand="threadRoot.id !== linked?.comment"
            @reply="replyTo = $event"
            @clear-reply="replyTo = null"
          />
          <button
            type="button"
            class="flex min-h-11 items-center justify-center rounded-full bg-tile px-4 text-[14.5px] font-semibold hover:bg-hover"
            data-group-comment-view-all
            :disabled="opening"
            @click="viewAll"
          >
            {{
              opening
                ? 'Loading'
                : post.data.value.reply_count > 0
                  ? `View all ${pluralize(post.data.value.reply_count, 'comment', 'comments')}`
                  : 'View all comments'
            }}
          </button>
        </template>

        <template v-else>
          <p
            v-if="threadGone"
            class="flex items-center gap-2.5 rounded-2xl bg-tile px-4 py-3.5 text-[14px] text-ink-soft"
            data-group-comment-gone
          >
            <AppIcon name="trash-outline" :size="18" class="shrink-0 text-mute" />
            That comment was deleted, or you can't see it anymore. Here are the rest.
          </p>

          <div class="flex items-center justify-between gap-3">
            <h2 id="group-post-comments" class="sr-only">Comments</h2>
            <DropdownMenu label="Sort comments" align="start" :width="280">
              <template #trigger="{ toggle, expanded }">
                <button
                  type="button"
                  aria-haspopup="menu"
                  :aria-expanded="expanded"
                  :aria-label="`Sort comments: ${sortLabel}`"
                  class="-ml-2 flex min-h-touch items-center gap-1 rounded-full px-2 text-[15px] font-bold hover:bg-tile"
                  @click="toggle"
                >
                  {{ sortLabel }}
                  <AppIcon name="chevron-down" :size="15" />
                </button>
              </template>
              <DropdownItem
                v-for="option in SORTS"
                :key="option.value"
                :sub="option.hint"
                :checked="sort === option.value"
                @select="sort = option.value"
              >
                {{ option.label }}
              </DropdownItem>
            </DropdownMenu>
          </div>

          <div v-if="comments.isPending.value" class="flex flex-col gap-4" aria-busy="true">
            <div v-for="index in 3" :key="index" class="flex items-center gap-2.5">
              <span class="size-8 rounded-full bg-tile" />
              <span class="h-10 w-3/5 rounded-[4px_18px_18px_18px] bg-tile" />
            </div>
          </div>

          <p v-else-if="comments.isError.value" class="text-mute">Comments did not load.</p>

          <p v-else-if="list.length === 0 && freshList.length === 0" class="text-[15px] text-mute">
            {{ canComment ? 'No comments yet. Be the first to say something.' : 'No comments yet.' }}
          </p>

          <div v-else class="flex flex-col gap-4">
            <GroupCommentItem
              v-for="comment in list"
              :key="comment.id"
              :comment="comment"
              :group-id="id"
              :post-author-id="post.data.value.account.id"
              :can-interact="canComment"
              :can-moderate="canModerate"
              :reply-target="replyTo"
              @reply="replyTo = $event"
              @clear-reply="replyTo = null"
            />
            <button
              v-if="comments.hasNextPage.value"
              type="button"
              class="self-start text-small font-semibold text-accent disabled:opacity-40"
              :disabled="comments.isFetchingNextPage.value"
              @click="comments.fetchNextPage()"
            >
              {{ comments.isFetchingNextPage.value ? 'Loading' : 'Show more comments' }}
            </button>
            <GroupCommentItem
              v-for="comment in freshList"
              :key="comment.id"
              :comment="comment"
              :group-id="id"
              :post-author-id="post.data.value.account.id"
              :can-interact="canComment"
              :can-moderate="canModerate"
              :reply-target="replyTo"
              @reply="replyTo = $event"
              @clear-reply="replyTo = null"
            />
          </div>
        </template>

        <GroupCommentComposer
          v-if="canComment"
          :group-id="id"
          :post-id="postId"
          class="sticky bottom-24 z-[1] bg-bg py-2 rail:bottom-0 dock:after:absolute dock:after:inset-x-0 dock:after:top-full dock:after:h-24 dock:after:bg-bg"
          @posted="onPosted"
        />
        <p
          v-else-if="post.data.value.comments_disabled"
          class="flex items-center gap-2.5 rounded-2xl bg-tile px-4 py-3.5 text-[14px] text-ink-soft"
          data-group-comments-off-notice
        >
          <AppIcon name="lock-closed-outline" :size="18" class="shrink-0" />
          Comments are turned off. Existing comments stay.
        </p>
        <p v-else-if="!self" class="text-small text-mute">
          <a :href="loginUrl(route.fullPath)" class="font-semibold text-accent">Log in</a>
          {{ group.data.value?.open_interactions ? 'to comment.' : 'and join the group to comment.' }}
        </p>
        <p v-else-if="!canInteract" class="text-small text-mute">
          <RouterLink :to="groupRoute(id)" class="font-semibold text-accent">Join the group</RouterLink>
          to comment.
        </p>
      </section>
    </template>
  </div>
</template>
