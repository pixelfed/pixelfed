<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import GroupReportModal from '@/components/groups/GroupReportModal.vue'
import RichText from '@/components/RichText.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useDeleteGroupComment, useGroupCommentLike, useGroupComments } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { getErrorMessage } from '@/lib/http'
import type { GroupComment } from '@/types/groups'
import { pluralize, timeAgo } from '@/utils/format'
import { groupTopicRoute } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    comment: GroupComment
    groupId: string
    canInteract?: boolean
    canModerate?: boolean
  }>(),
  {
    canInteract: false,
    canModerate: false,
  },
)

const emit = defineEmits<{
  reply: [comment: GroupComment]
}>()

const { user } = useSession()
const like = useGroupCommentLike(() => props.groupId)
const remove = useDeleteGroupComment(() => props.groupId)

const expanded = ref(false)
const confirming = ref(false)
const reporting = ref(false)

const isRoot = computed(() => !props.comment.in_reply_to_id)
const replies = useGroupComments(
  () => props.groupId,
  () => props.comment.post_id,
  () => props.comment.id,
  () => expanded.value && isRoot.value,
)
const replyList = computed(() => replies.data.value?.pages.flatMap((page) => page.data) ?? [])
const profileRoute = computed(() => ({ name: 'profile', params: { username: props.comment.account.acct } }))
const canDelete = computed(
  () => user.value?.id === props.comment.account.id || props.canModerate || !!user.value?.is_admin,
)
const tagRoute = (name: string) => groupTopicRoute(props.groupId, name)

function onDelete() {
  remove.mutate(props.comment, {
    onSuccess: () => {
      confirming.value = false
    },
  })
}

function reply() {
  emit('reply', props.comment)
  if (isRoot.value) {
    expanded.value = true
  }
}
</script>

<template>
  <div class="flex items-start gap-2.5">
    <RouterLink :to="profileRoute" :aria-label="comment.account.acct" class="shrink-0">
      <Avatar :src="comment.account.avatar" :name="comment.account.username" :size="isRoot ? 32 : 28" />
    </RouterLink>

    <div class="flex min-w-0 flex-1 flex-col gap-1">
      <div class="flex items-start gap-1">
        <div class="min-w-0 rounded-[4px_18px_18px_18px] bg-tile px-3.5 py-2">
          <RouterLink :to="profileRoute" class="text-body font-semibold hover:underline">
            {{ comment.account.acct }}
          </RouterLink>
          <RichText
            :text="comment.content_text"
            :tag-route="tagRoute"
            :max-lines="8"
            class="text-body leading-[1.45]"
          />
        </div>
        <button
          v-if="canInteract"
          type="button"
          :aria-label="comment.favourited ? 'Unlike comment' : 'Like comment'"
          :aria-pressed="comment.favourited"
          class="-mt-1 ml-auto flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
          :class="comment.favourited ? 'text-like' : 'text-mute'"
          @click="like.mutate(comment)"
        >
          <AppIcon :name="comment.favourited ? 'heart' : 'heart-outline'" :size="16" />
        </button>
      </div>

      <div class="flex flex-wrap items-center gap-x-3.5 px-3.5 text-caption text-mute">
        <time :datetime="comment.created_at">{{ timeAgo(comment.created_at, 'short') }}</time>
        <span v-if="comment.favourites_count > 0">{{ pluralize(comment.favourites_count, 'like', 'likes') }}</span>
        <button v-if="canInteract" type="button" class="min-h-7 font-semibold" @click="reply">Reply</button>
        <button v-if="canDelete" type="button" class="min-h-7 font-semibold" @click="confirming = true">Delete</button>
        <button
          v-else-if="canInteract && user?.id !== comment.account.id"
          type="button"
          class="min-h-7 font-semibold"
          @click="reporting = true"
        >
          Report
        </button>
      </div>

      <button
        v-if="isRoot && comment.reply_count > 0"
        type="button"
        class="flex min-h-8 items-center gap-2.5 px-3.5 text-caption font-semibold text-mute"
        :aria-expanded="expanded"
        @click="expanded = !expanded"
      >
        <span class="h-px w-6 bg-edge" />
        {{ expanded ? 'Hide replies' : `View ${pluralize(comment.reply_count, 'reply', 'replies')}` }}
      </button>

      <div v-if="expanded && isRoot" class="flex flex-col gap-3 pt-1">
        <p v-if="replies.isPending.value" class="px-3.5 text-caption text-mute">Loading replies</p>
        <GroupCommentItem
          v-for="item in replyList"
          :key="item.id"
          :comment="item"
          :group-id="groupId"
          :can-interact="canInteract"
          :can-moderate="canModerate"
          @reply="emit('reply', $event)"
        />
        <button
          v-if="replies.hasNextPage.value"
          type="button"
          class="self-start px-3.5 text-caption font-semibold text-accent"
          :disabled="replies.isFetchingNextPage.value"
          @click="replies.fetchNextPage()"
        >
          More replies
        </button>
      </div>
    </div>
  </div>

  <GroupReportModal
    v-if="reporting"
    :group-id="groupId"
    item-type="comment"
    :item-id="comment.id"
    @close="reporting = false"
  />

  <ConfirmModal
    v-if="confirming"
    title="Delete comment"
    :body="
      isRoot && comment.reply_count ? 'This comment and its replies will be removed.' : 'This comment will be removed.'
    "
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirming = false"
  />
</template>
