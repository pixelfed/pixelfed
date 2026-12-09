<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import type { CommentSort } from '@/api/statuses'
import AppIcon from '@/components/AppIcon.vue'
import CommentItem from '@/components/CommentItem.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import { focusFromQuery, provideCommentFocus, withoutFocus } from '@/composables/useCommentFocus'
import { useLinkedComment } from '@/composables/useCommentLink'
import { provideCommentPostOwner } from '@/composables/useCommentPostOwner'
import { useCommentThreads } from '@/composables/useCommentThreads'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { motionReduced } from '@/composables/useMotion'
import { useReplyBackfill } from '@/composables/useReplyBackfill'
import { useComments } from '@/composables/useStatus'
import type { Status } from '@/types/pixelfed'
import { pluralize, timeAgo } from '@/utils/format'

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

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()
const threads = useCommentThreads()
const focus = provideCommentFocus()
const linked = computed(() =>
  route.name === 'post' && route.params.id === props.status.id ? focusFromQuery(route.query) : null,
)
const thread = useLinkedComment(() => props.status.id, linked)
const threadRoot = computed(() => thread.data.value?.pages[0]?.data[0] ?? null)
const threadMode = computed(
  () => !!linked.value && !thread.isError.value && (thread.isPending.value || !!threadRoot.value),
)
const threadGone = computed(() => !!linked.value && thread.isSuccess.value && !threadRoot.value)
const section = ref<HTMLElement | null>(null)
const opening = ref(false)

const sort = ref<CommentSort>('oldest')
const comments = useComments(
  () => props.status.id,
  sort,
  () => !threadMode.value,
)
const sentinel = ref<HTMLElement | null>(null)

const words = computed(() => WORDS[props.noun])
const total = computed(() => Math.max(props.status.reply_count ?? 0, comments.items.value.length))
const sortLabel = computed(() => SORTS.find((option) => option.value === sort.value)?.label ?? '')
const pageCount = computed(() => comments.query.data.value?.pages.length ?? 0)
const commentsOff = computed(() => !!props.status.comments_disabled)
const fresh = ref(new Set<string>())
let freshTimer: ReturnType<typeof setTimeout> | undefined

const backfill = useReplyBackfill(
  () => props.status.id,
  () => comments.query.data.value?.pages[0]?.meta.backfill ?? null,
  showFound,
)
const checking = computed(() => backfill.state.value?.state === 'checking')
const backfillLine = computed(() => {
  const state = backfill.state.value
  if (!state || !state.host) {
    return ''
  }
  if (state.state === 'checking') {
    return comments.items.value.length
      ? `Checking ${state.host} for more ${words.value.many}`
      : `Checking ${state.host} for ${words.value.many}`
  }
  return state.checked_at ? `Up to date with ${state.host} · ${timeAgo(state.checked_at)}` : ''
})

async function showFound() {
  const before = new Set(comments.items.value.map((item) => item.id))
  await comments.query.refetch().catch(() => null)
  queryClient.invalidateQueries({ queryKey: keys.status(props.status.id) })
  const added = comments.items.value.filter((item) => !before.has(item.id)).map((item) => item.id)
  if (!added.length) {
    return
  }
  clearTimeout(freshTimer)
  fresh.value = new Set(added)
  freshTimer = setTimeout(() => {
    fresh.value = new Set()
  }, 4000)
}

onBeforeUnmount(() => clearTimeout(freshTimer))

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

watch(
  () => [threadRoot.value?.id, linked.value?.comment] as const,
  async ([rootId, commentId]) => {
    const path = thread.data.value?.path ?? []
    if (!rootId || !commentId || !path.length) {
      focus.stop()
      return
    }
    focus.setPath(path)
    path.slice(0, -1).forEach((id) => threads.open(id))
    await nextTick()
    const row = section.value?.querySelector(`[data-comment-id="${commentId}"]`)
    if (!row) {
      return
    }
    focus.start(commentId)
    row.scrollIntoView({ block: 'center', behavior: motionReduced() ? 'auto' : 'smooth' })
  },
  { flush: 'post' },
)

watch(
  () => threads.rootReplies.value,
  () => {
    if (threadMode.value) {
      viewAll()
    }
  },
)

async function viewAll() {
  opening.value = true
  await comments.query.refetch().catch(() => null)
  opening.value = false
  focus.stop()
  await router.replace({ query: withoutFocus(route.query) })
  await nextTick()
  section.value?.scrollIntoView({ block: 'start', behavior: motionReduced() ? 'auto' : 'smooth' })
}
</script>

<template>
  <section
    ref="section"
    :aria-label="threadMode ? 'Comment thread' : words.label"
    data-comment-thread
    :data-comment-linked="threadMode ? '' : undefined"
    class="flex scroll-mt-20 flex-col gap-[18px]"
  >
    <template v-if="threadMode">
      <div
        v-if="thread.isPending.value"
        role="status"
        aria-label="Loading the comment"
        class="flex flex-col gap-[18px]"
      >
        <div v-for="row in 2" :key="row" aria-hidden="true" class="flex items-start gap-3">
          <span class="size-8 shrink-0 rounded-full bg-tile" />
          <span class="flex flex-1 flex-col gap-2 pt-1">
            <span class="h-2.5 w-4/5 rounded-full bg-tile" />
            <span class="h-2.5 w-2/5 rounded-full bg-tile" />
          </span>
        </div>
      </div>
      <CommentItem
        v-else-if="threadRoot"
        :key="`${threadRoot.id}:${linked?.comment}`"
        :comment="threadRoot"
        :can-interact="canInteract"
        @reply="emit('reply', $event)"
      />
      <button
        type="button"
        class="flex min-h-11 items-center justify-center rounded-full bg-tile px-4 text-[14.5px] font-semibold hover:bg-hover"
        data-comment-view-all
        :disabled="opening"
        @click="viewAll"
      >
        {{
          opening
            ? 'Loading'
            : total > 0
              ? `View all ${pluralize(total, words.one, words.many)}`
              : `View all ${words.many}`
        }}
      </button>
    </template>

    <template v-else>
      <p
        v-if="threadGone"
        class="flex items-center gap-2.5 rounded-2xl bg-tile px-4 py-3.5 text-[14px] text-ink-soft"
        data-comment-gone
      >
        <AppIcon name="trash-outline" :size="18" class="shrink-0 text-mute" />
        That comment was deleted, or you can't see it anymore. Here are the rest.
      </p>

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

      <p
        v-if="backfillLine && !comments.query.isPending.value && !comments.query.isError.value"
        role="status"
        class="-mt-1.5 flex min-w-0 items-center gap-2 text-caption text-mute"
        data-reply-backfill
        :data-state="backfill.state.value?.state"
      >
        <span
          v-if="checking"
          aria-hidden="true"
          class="size-3 shrink-0 rounded-full border-2 border-line border-t-ink-soft motion-safe:animate-spin"
        />
        <AppIcon v-else name="checkmark" :size="13" class="shrink-0" />
        <span class="min-w-0 truncate">{{ backfillLine }}</span>
      </p>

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

      <div
        v-else-if="!comments.items.value.length && !checking"
        class="flex flex-col items-center gap-1.5 py-6 text-center"
      >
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
          :fresh="fresh.has(comment.id)"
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
    </template>
  </section>
</template>
