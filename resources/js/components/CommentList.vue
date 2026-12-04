<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { CommentSort } from '@/api/statuses'
import AppIcon from '@/components/AppIcon.vue'
import CommentItem from '@/components/CommentItem.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import { provideCommentPostOwner } from '@/composables/useCommentPostOwner'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useComments } from '@/composables/useStatus'
import type { Status } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    status: Status
    canInteract?: boolean
    sortable?: boolean
    noun?: 'comments' | 'replies'
    scrollRoot?: HTMLElement | null
  }>(),
  {
    canInteract: false,
    sortable: true,
    noun: 'comments',
    scrollRoot: null,
  },
)

const emit = defineEmits<{
  reply: [comment: Status]
}>()

provideCommentPostOwner(() => (props.status.in_reply_to_id ? null : props.status.account.id))

const SORTS: { value: CommentSort; label: string }[] = [
  { value: 'oldest', label: 'Oldest first' },
  { value: 'newest', label: 'Newest first' },
  { value: 'popular', label: 'Popular' },
]

const WORDS = {
  comments: {
    one: 'comment',
    many: 'comments',
    label: 'Comments',
    error: "Comments didn't load.",
    empty: 'No comments yet.',
  },
  replies: { one: 'reply', many: 'replies', label: 'Replies', error: "Replies didn't load.", empty: 'No replies yet.' },
}

const sort = ref<CommentSort>('oldest')
const comments = useComments(() => props.status.id, sort)
const sentinel = ref<HTMLElement | null>(null)

const words = computed(() => WORDS[props.noun])
const total = computed(() => Math.max(props.status.reply_count ?? 0, comments.items.value.length))
const sortLabel = computed(() => SORTS.find((option) => option.value === sort.value)?.label ?? '')
const pageCount = computed(() => comments.query.data.value?.pages.length ?? 0)
const commentsOff = computed(() => !!props.status.comments_disabled)

useInfiniteScroll(
  sentinel,
  () => {
    if (comments.query.hasNextPage.value && !comments.query.isFetchingNextPage.value) {
      comments.query.fetchNextPage()
    }
  },
  '400px',
  computed(() => props.scrollRoot),
)

watch(
  () => props.status.id,
  () => {
    sort.value = 'oldest'
  },
)
</script>

<template>
  <section :aria-label="words.label" data-comment-thread class="flex flex-col gap-[18px]">
    <div v-if="total > 0" class="flex items-center justify-between">
      <h2 class="text-label">{{ pluralize(total, words.one, words.many) }}</h2>
      <DropdownMenu v-if="sortable" :label="`Sort ${words.many}`" mode="menu" :width="200">
        <template #trigger="{ toggle, expanded }">
          <button
            type="button"
            class="-my-3 flex min-h-touch items-center gap-1 text-small font-semibold text-mute hover:text-ink"
            aria-haspopup="menu"
            :aria-expanded="expanded"
            @click="toggle"
          >
            {{ sortLabel }}
            <AppIcon name="chevron-down" :size="14" />
          </button>
        </template>
        <DropdownItem
          v-for="option in SORTS"
          :key="option.value"
          :icon="sort === option.value ? 'checkmark' : null"
          @select="sort = option.value"
        >
          {{ option.label }}
        </DropdownItem>
      </DropdownMenu>
    </div>

    <div
      v-if="comments.query.isPending.value"
      role="status"
      :aria-label="`Loading ${words.many}`"
      class="flex flex-col gap-[18px]"
    >
      <div v-for="row in 3" :key="row" aria-hidden="true" class="flex items-start gap-3">
        <span class="size-8 shrink-0 rounded-full bg-tile" />
        <span class="flex flex-1 flex-col gap-2 pt-1">
          <span class="h-2.5 w-4/5 rounded-full bg-tile" />
          <span class="h-2.5 w-2/5 rounded-full bg-tile" />
        </span>
      </div>
    </div>

    <div v-else-if="comments.query.isError.value" class="flex flex-col items-center gap-1.5 py-6 text-center">
      <span class="text-mute"><AppIcon name="alert-circle-outline" :size="28" /></span>
      <p class="font-semibold">{{ words.error }}</p>
      <button
        type="button"
        class="min-h-touch px-2 text-small font-semibold text-accent"
        @click="comments.query.refetch()"
      >
        Try again
      </button>
    </div>

    <div v-else-if="!comments.items.value.length" class="flex flex-col items-center gap-1.5 py-6 text-center">
      <span class="text-mute"><AppIcon name="chatbubble-outline" :size="28" /></span>
      <p class="font-semibold">{{ words.empty }}</p>
      <p v-if="canInteract && !commentsOff" class="text-small text-mute">Start the conversation.</p>
    </div>

    <template v-else>
      <CommentItem
        v-for="comment in comments.items.value"
        :key="comment.id"
        :comment="comment"
        :can-interact="canInteract"
        @reply="emit('reply', $event)"
      />
      <div
        v-if="comments.query.isFetchingNextPage.value"
        role="status"
        :aria-label="`Loading more ${words.many}`"
        class="flex items-start gap-3"
      >
        <span aria-hidden="true" class="size-8 shrink-0 rounded-full bg-tile" />
        <span aria-hidden="true" class="flex flex-1 flex-col gap-2 pt-1">
          <span class="h-2.5 w-4/5 rounded-full bg-tile" />
          <span class="h-2.5 w-2/5 rounded-full bg-tile" />
        </span>
      </div>
      <div v-if="comments.query.hasNextPage.value" :key="pageCount" ref="sentinel" class="h-px" />
    </template>
  </section>
</template>
