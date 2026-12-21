<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AccountHover from '@/components/AccountHover.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CommentEditor from '@/components/CommentEditor.vue'
import CommentMedia from '@/components/CommentMedia.vue'
import CommentMenu from '@/components/CommentMenu.vue'
import ContentWarning from '@/components/ContentWarning.vue'
import EditedLabel from '@/components/EditedLabel.vue'
import PostLink from '@/components/PostLink.vue'
import RichText from '@/components/RichText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import VisibilityLabel from '@/components/VisibilityLabel.vue'
import { useCommentFocus } from '@/composables/useCommentFocus'
import { useCommentProtection } from '@/composables/useCommentPostOwner'
import { useCommentThreads } from '@/composables/useCommentThreads'
import { motionReduced } from '@/composables/useMotion'
import { usePostModal } from '@/composables/usePostModal'
import { useReactionsModal } from '@/composables/useReactions'
import { useComments } from '@/composables/useStatus'
import { useFavourite } from '@/composables/useStatusActions'
import { useStatusTranslation } from '@/composables/useTranslation'
import type { Status } from '@/types/pixelfed'
import { pluralize, timeAgo } from '@/utils/format'
import { commentStateLabel } from '@/utils/protectedComments'
import { contentWarning } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    comment: Status
    depth?: number
    canInteract?: boolean
    parent?: Status | null
    fresh?: boolean
  }>(),
  {
    depth: 0,
    canInteract: true,
    parent: null,
    fresh: false,
  },
)

const emit = defineEmits<{
  reply: [comment: Status]
}>()

const router = useRouter()
const { open: openPost } = usePostModal()
const like = useFavourite()
const reactions = useReactionsModal()
const threads = useCommentThreads()
const { dimmed, focused, earlier: foldedBefore, showEarlier } = useCommentFocus(() => props.comment.id)

const open = computed(() => threads.isOpen(props.comment.id))
const replies = useComments(() => props.comment.id, 'oldest', open)
const earlier = computed(() => foldedBefore(replies.items.value))
const shownReplies = computed(() => replies.items.value.slice(earlier.value))

const total = computed(() => props.comment.reply_count ?? 0)
const loaded = computed(() => replies.items.value.length)
const remaining = computed(() => Math.max(0, total.value - loaded.value))
const loading = computed(() => open.value && (replies.query.isPending.value || replies.query.isFetchingNextPage.value))
const failed = computed(() => open.value && replies.query.isError.value)
const profile = computed(() => ({ name: 'profile', params: { username: props.comment.account.acct } }))
const tr = useStatusTranslation(() => props.comment, 'comment')
const protection = useCommentProtection()
const stateLabel = computed(() =>
  commentStateLabel(props.comment.comment_state, protection.value?.owner ?? 'the author'),
)
const nested = computed(() => props.depth > 0)
const shown = ref(false)
const editing = ref(false)
const hidden = computed(() => !!contentWarning(props.comment) && !shown.value)
const flashing = computed(() => threads.flashing.value === props.comment.id)
const parentHref = computed(() =>
  props.parent
    ? router.resolve({ name: 'post', params: { username: props.parent.account.acct, id: props.parent.id } }).href
    : '',
)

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

function jumpToParent(event: MouseEvent) {
  const parent = props.parent
  if (!parent || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
    return
  }
  event.preventDefault()
  const root = event.currentTarget instanceof HTMLElement ? event.currentTarget.closest('[data-comment-thread]') : null
  const target = root?.querySelector<HTMLElement>(`[data-comment-id="${parent.id}"]`)
  if (!target) {
    openPost(parent)
    return
  }
  const reduced = motionReduced()
  target.scrollIntoView({ block: 'center', behavior: reduced ? 'auto' : 'smooth' })
  threads.flash(parent.id)
}
</script>

<template>
  <div class="flex flex-col" :class="nested ? 'gap-3.5' : ''">
    <div
      :data-comment-id="comment.id"
      :data-comment-focus="focused ? '' : undefined"
      class="-mx-2 -my-1.5 flex items-start rounded-xl px-2 py-1.5 transition-[background-color,box-shadow,opacity] duration-500"
      :class="[
        nested ? 'gap-2.5' : 'gap-3',
        flashing
          ? 'bg-tile ring-2 ring-accent ring-inset'
          : fresh
            ? 'bg-accent/8 motion-safe:animate-[pf-vt-drop-in_var(--pf-vt-reveal)_var(--pf-vt-ease)_both]'
            : '',
        dimmed ? 'opacity-45' : '',
      ]"
      :data-comment-fresh="fresh ? '' : undefined"
    >
      <RouterLink :to="profile" :aria-label="comment.account.acct" class="shrink-0">
        <Avatar :src="comment.account.avatar" :name="comment.account.username" :size="nested ? 24 : 32" />
      </RouterLink>

      <div class="group/comment flex min-w-0 flex-1 flex-col gap-1">
        <span v-if="depth > 1 && parent" class="flex min-w-0 items-center gap-1 text-caption text-mute">
          <AppIcon name="return-down-forward-outline" :size="13" />
          <span class="shrink-0">Replying to</span>
          <a
            :href="parentHref"
            :title="parent.account.acct"
            class="max-w-[200px] truncate font-semibold text-ink-soft underline-offset-2 hover:underline"
            @click="jumpToParent"
          >
            {{ parent.account.acct }}
          </a>
        </span>

        <template v-if="editing">
          <RouterLink :to="profile" class="self-start font-semibold">{{ comment.account.acct }}</RouterLink>
          <CommentEditor :comment="comment" @done="editing = false" />
        </template>
        <p v-else-if="hidden">
          <AccountHover
            :to="profile"
            :acct="comment.account.acct"
            :account="comment.account"
            :text="comment.account.acct"
            :long-press="false"
            link-class="font-semibold"
          />
        </p>
        <ContentWarning v-if="!editing" v-model:shown="shown" :status="comment">
          <RichText
            :html="tr.html.value ?? comment.content"
            :text="tr.text.value ?? comment.content_text"
            :mentions="comment.mentions"
            :tags="comment.tags"
            :emojis="comment.emojis"
            :max-lines="6"
            less-label="less"
            class="leading-[1.45]"
          >
            <template #prefix>
              <AccountHover
                :to="profile"
                :acct="comment.account.acct"
                :account="comment.account"
                :text="comment.account.acct"
                :long-press="false"
                link-class="font-semibold"
              />
            </template>
          </RichText>
          <TranslateLine :t="tr" size="sm" class="mt-0.5" />
          <CommentMedia :status="comment" :height="nested ? 140 : 180" :bleed="canInteract ? (nested ? 42 : 44) : 0" />
        </ContentWarning>

        <div v-if="!editing" class="flex flex-wrap items-center gap-x-3.5 text-caption text-mute">
          <PostLink :status="comment" class="underline-offset-2 hover:underline">
            <time :datetime="comment.created_at">{{ timeAgo(comment.created_at, 'short') }}</time>
          </PostLink>
          <span
            v-if="comment.approval === 'pending'"
            class="flex items-center gap-1 font-semibold text-ink-soft"
            data-awaiting-approval
          >
            <AppIcon name="hourglass-outline" :size="13" />
            Awaiting approval
          </span>
          <span
            v-if="stateLabel"
            class="flex items-center gap-1 font-semibold text-ink-soft"
            :data-comment-state="comment.comment_state"
          >
            <AppIcon :name="comment.comment_state === 'pending' ? 'hourglass-outline' : 'eye-off-outline'" :size="13" />
            {{ stateLabel }}
          </span>
          <VisibilityLabel :status="comment" variant="inline" :separator="false" />
          <EditedLabel :status="comment" :separator="false" />
          <button
            v-if="comment.favourites_count > 0"
            type="button"
            class="font-semibold underline-offset-2 hover:underline"
            @click="reactions.open(comment, 'likes', 'comment')"
          >
            {{ pluralize(comment.favourites_count, 'like', 'likes') }}
          </button>
          <button
            v-if="comment.reblogs_count > 0"
            type="button"
            class="font-semibold underline-offset-2 hover:underline"
            @click="reactions.open(comment, 'shares', 'comment')"
          >
            {{ pluralize(comment.reblogs_count, 'share', 'shares') }}
          </button>
          <button
            v-if="canInteract && !comment.comment_state"
            type="button"
            class="font-semibold"
            @click="emit('reply', comment)"
          >
            Reply
          </button>
          <CommentMenu :comment="comment" @edit="editing = true" />
        </div>

        <button
          v-if="!open && threadLabel"
          type="button"
          class="-my-2 flex min-h-touch items-center gap-2.5 self-start text-caption font-semibold text-mute hover:text-ink"
          :aria-expanded="false"
          @click="onThread"
        >
          <span class="h-px w-6 bg-edge" />
          {{ threadLabel }}
        </button>
      </div>

      <button
        v-if="canInteract && !comment.comment_state"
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

    <div
      v-if="open"
      class="flex flex-col gap-3.5"
      :class="nested ? '' : 'mt-3.5 ml-[15px] border-l-2 border-line pl-[27px]'"
    >
      <button
        v-if="earlier"
        type="button"
        class="-my-2 flex min-h-touch items-center gap-2.5 self-start text-caption font-semibold text-mute hover:text-ink"
        :class="nested ? 'ml-[34px]' : ''"
        @click="showEarlier"
      >
        <span class="h-px w-6 bg-edge" />
        Show {{ pluralize(earlier, 'earlier reply', 'earlier replies') }}
      </button>
      <CommentItem
        v-for="reply in shownReplies"
        :key="reply.id"
        :comment="reply"
        :depth="depth + 1"
        :parent="comment"
        :can-interact="canInteract"
        @reply="emit('reply', $event)"
      />

      <p
        v-if="loading"
        role="status"
        class="flex min-h-7 items-center gap-2.5 text-caption font-semibold text-mute"
        :class="nested ? 'pl-[34px]' : ''"
      >
        <span class="h-px w-6 bg-edge" />
        <span
          aria-hidden="true"
          class="size-3 rounded-full border-2 border-line border-t-mute motion-safe:animate-spin"
        />
        Loading replies
      </p>

      <p
        v-else-if="failed"
        class="flex min-h-7 items-center gap-2.5 text-caption font-semibold text-mute"
        :class="nested ? 'pl-[34px]' : ''"
      >
        <span class="h-px w-6 bg-edge" />
        Replies didn't load.
        <button type="button" class="-my-2 min-h-touch text-accent" @click="replies.query.refetch()">Try again</button>
      </p>

      <button
        v-else-if="threadLabel && (!nested || replies.query.hasNextPage.value)"
        type="button"
        class="-my-2 flex min-h-touch items-center gap-2.5 self-start text-caption font-semibold text-mute hover:text-ink"
        :class="nested ? 'ml-[34px]' : ''"
        :aria-expanded="true"
        @click="onThread"
      >
        <span class="h-px w-6 bg-edge" />
        {{ threadLabel }}
      </button>
    </div>
  </div>
</template>
