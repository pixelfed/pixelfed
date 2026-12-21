<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupCommentComposer from '@/components/groups/GroupCommentComposer.vue'
import GroupCommentItem from '@/components/groups/GroupCommentItem.vue'
import { useFreshGroupComments, useGroupFeedComments } from '@/composables/useGroups'
import type { GroupComment, GroupPost } from '@/types/groups'
import { formatCount } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    post: GroupPost
    canInteract?: boolean
    canComment?: boolean
    canModerate?: boolean
  }>(),
  {
    canInteract: false,
    canComment: false,
    canModerate: false,
  },
)

const { t } = useI18n()
const open = ref(false)
const replyTo = ref<GroupComment | null>(null)
const feed = useGroupFeedComments(
  () => props.post.group_id,
  () => props.post.id,
  open,
)
const fresh = useFreshGroupComments(
  () => props.post.group_id,
  () => props.post.id,
)

const freshList = computed(() => fresh.data.value.pages.flatMap((page) => page.data))
const freshIds = computed(() => new Set(freshList.value.map((comment) => comment.id)))
const list = computed(() => {
  const pages = open.value ? feed.data.value?.pages : undefined
  if (!pages) {
    const top = props.post.top_comment
    return top && !freshIds.value.has(top.id) ? [top] : []
  }
  const seen = new Set<string>()
  const out: GroupComment[] = []
  for (const comment of pages.flatMap((page) => page.data)) {
    if (!seen.has(comment.id) && !freshIds.value.has(comment.id)) {
      seen.add(comment.id)
      out.push(comment)
    }
  }
  return out
})
const remaining = computed(() => Math.max(0, props.post.top_level_count - list.value.length - freshList.value.length))
const loading = computed(() => (open.value && feed.isPending.value) || feed.isFetchingNextPage.value)
const hasMore = computed(() => {
  if (!open.value || !feed.data.value) {
    return remaining.value > 0
  }
  return feed.hasNextPage.value
})
const moreLabel = computed(() => {
  if (loading.value) {
    return t('webui.common.loading')
  }
  const count = remaining.value
  return count > 0
    ? t('webui.groups.group_feed_comments.view_more_count', { count: formatCount(count) }, count)
    : t('webui.groups.group_feed_comments.view_more')
})
const showComposer = computed(() => props.canComment && !props.post.comments_disabled)

function more() {
  if (loading.value) {
    return
  }
  if (!open.value) {
    open.value = true
  } else if (feed.isError.value && !feed.data.value) {
    void feed.refetch()
  } else {
    void feed.fetchNextPage()
  }
}
</script>

<template>
  <div v-if="list.length || freshList.length || hasMore" class="flex flex-col gap-4" data-feed-comments>
    <GroupCommentItem
      v-for="comment in list"
      :key="comment.id"
      :comment="comment"
      :group-id="post.group_id"
      :post-author-id="post.account.id"
      :can-interact="canInteract && canComment"
      :can-moderate="canModerate"
      :reply-target="replyTo"
      @reply="replyTo = $event"
      @clear-reply="replyTo = null"
    />

    <p v-if="feed.isError.value" role="alert" class="text-small text-mute">
      {{ t('webui.groups.group_feed_comments.load_failed') }}
    </p>

    <button
      v-if="hasMore || feed.isError.value"
      type="button"
      class="-my-1 flex min-h-touch items-center gap-2 self-start text-[14px] font-semibold text-mute hover:text-ink disabled:opacity-60"
      :disabled="loading"
      :aria-busy="loading"
      @click="more"
    >
      <AppIcon v-if="feed.isError.value" name="refresh-outline" :size="16" />
      {{ feed.isError.value ? t('webui.common.try_again') : moreLabel }}
    </button>

    <GroupCommentItem
      v-for="comment in freshList"
      :key="comment.id"
      :comment="comment"
      :group-id="post.group_id"
      :post-author-id="post.account.id"
      :can-interact="canInteract && canComment"
      :can-moderate="canModerate"
      :reply-target="replyTo"
      @reply="replyTo = $event"
      @clear-reply="replyTo = null"
    />
  </div>

  <GroupCommentComposer v-if="showComposer" :group-id="post.group_id" :post-id="post.id" placement="below" />
</template>
