<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import RichText from '@/components/RichText.vue'
import { useCommentThreads } from '@/composables/useCommentThreads'
import { useLikesModal } from '@/composables/useLikes'
import { useComments } from '@/composables/useStatus'
import { useFavourite } from '@/composables/useStatusActions'
import type { Status } from '@/types/pixelfed'
import { pluralize, timeAgo } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    comment: Status
    depth?: number
    canInteract?: boolean
  }>(),
  {
    depth: 0,
    canInteract: true,
  },
)

const emit = defineEmits<{
  reply: [comment: Status]
}>()

const like = useFavourite()
const likes = useLikesModal()
const threads = useCommentThreads()

const open = computed(() => threads.isOpen(props.comment.id))
const replies = useComments(() => props.comment.id, 'oldest', open)

const total = computed(() => props.comment.reply_count ?? 0)
const loaded = computed(() => replies.items.value.length)
const remaining = computed(() => Math.max(0, total.value - loaded.value))
const loading = computed(() => open.value && (replies.query.isPending.value || replies.query.isFetchingNextPage.value))
const failed = computed(() => open.value && replies.query.isError.value)
const profile = computed(() => ({ name: 'profile', params: { username: props.comment.account.acct } }))

const threadLabel = computed(() => {
  if (!open.value) {
    return total.value > 0 ? `View ${pluralize(total.value, 'reply', 'replies')}` : ''
  }
  if (loading.value || failed.value) {
    return ''
  }
  if (replies.query.hasNextPage.value) {
    return remaining.value > 0
      ? `View ${pluralize(remaining.value, 'more reply', 'more replies')}`
      : 'View more replies'
  }
  return loaded.value > 0 ? 'Hide replies' : ''
})

function onThread() {
  if (!open.value) {
    threads.open(props.comment.id)
    return
  }
  if (replies.query.hasNextPage.value) {
    replies.query.fetchNextPage()
    return
  }
  threads.close(props.comment.id)
}
</script>

<template>
  <div class="flex items-start gap-3">
    <RouterLink :to="profile" :aria-label="comment.account.acct">
      <Avatar :src="comment.account.avatar" :name="comment.account.username" :size="depth > 0 ? 24 : 32" />
    </RouterLink>

    <div class="flex min-w-0 flex-1 flex-col gap-1">
      <RichText
        :html="comment.content"
        :text="comment.content_text"
        :mentions="comment.mentions"
        :tags="comment.tags"
        :max-lines="6"
        less-label="less"
        class="leading-[1.45]"
      >
        <template #prefix>
          <RouterLink :to="profile" class="font-semibold">{{ comment.account.acct }}</RouterLink>
        </template>
      </RichText>
      <div class="flex gap-3.5 text-caption text-mute">
        <time :datetime="comment.created_at">{{ timeAgo(comment.created_at, 'short') }}</time>
        <button
          v-if="comment.favourites_count > 0"
          type="button"
          class="font-semibold underline-offset-2 hover:underline"
          @click="likes.open(comment, 'comment')"
        >
          {{ pluralize(comment.favourites_count, 'like', 'likes') }}
        </button>
        <button v-if="canInteract" type="button" class="font-semibold" @click="emit('reply', comment)">Reply</button>
      </div>

      <div
        v-if="open && loaded > 0"
        class="flex flex-col gap-3.5 pt-2"
        :class="depth === 0 ? '-ml-7 border-l-2 border-line pl-[26px]' : ''"
      >
        <CommentItem
          v-for="reply in replies.items.value"
          :key="reply.id"
          :comment="reply"
          :depth="depth + 1"
          :can-interact="canInteract"
          @reply="emit('reply', $event)"
        />
      </div>

      <p v-if="loading" role="status" class="flex min-h-7 items-center gap-2.5 text-caption font-semibold text-mute">
        <span class="h-px w-6 bg-edge" />
        <span
          aria-hidden="true"
          class="size-3 rounded-full border-2 border-line border-t-mute motion-safe:animate-spin"
        />
        Loading replies
      </p>

      <p v-else-if="failed" class="flex min-h-7 items-center gap-2.5 text-caption font-semibold text-mute">
        <span class="h-px w-6 bg-edge" />
        Replies didn't load.
        <button type="button" class="-my-2 min-h-touch text-accent" @click="replies.query.refetch()">Try again</button>
      </p>

      <button
        v-else-if="threadLabel"
        type="button"
        class="-my-2 flex min-h-touch items-center gap-2.5 self-start text-caption font-semibold text-mute hover:text-ink"
        :aria-expanded="open"
        @click="onThread"
      >
        <span class="h-px w-6 bg-edge" />
        {{ threadLabel }}
      </button>
    </div>

    <button
      v-if="canInteract"
      type="button"
      :aria-label="comment.favourited ? 'Unlike comment' : 'Like comment'"
      :aria-pressed="comment.favourited"
      class="-mt-2.5 -mr-3 flex size-touch shrink-0 items-center justify-center"
      :class="comment.favourited ? 'text-like' : ''"
      @click="like.mutate(comment)"
    >
      <AppIcon :name="comment.favourited ? 'heart' : 'heart-outline'" :size="16" />
    </button>
  </div>
</template>
