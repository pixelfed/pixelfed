<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { fetchQuoteApproval } from '@/api/statuses'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import PostMenu from '@/components/PostMenu.vue'
import { useComposeModal } from '@/composables/useCompose'
import { isProtected } from '@/composables/useProtectedComments'
import { useReactionsModal } from '@/composables/useReactions'
import { useBookmark, useFavourite, useShareToggle } from '@/composables/useStatusActions'
import { requireSignIn } from '@/lib/auth'
import type { Status } from '@/types/pixelfed'
import { formatCount, pluralize } from '@/utils/format'
import { quoteHint } from '@/utils/quotes'

const props = withDefaults(
  defineProps<{
    status: Status
    variant?: 'rail' | 'dock'
    counts?: boolean
    detail?: boolean
  }>(),
  {
    variant: 'rail',
    counts: true,
    detail: false,
  },
)

const emit = defineEmits<{
  comment: []
}>()

const like = useFavourite()
const toggleShare = useShareToggle()
const save = useBookmark()
const reactions = useReactionsModal()
const composer = useComposeModal()
const shareOpen = ref(false)

const approval = useQuery({
  queryKey: computed(() => keys.quoteApproval(props.status.id)),
  queryFn: () => fetchQuoteApproval(props.status.id),
  enabled: shareOpen,
  staleTime: 60_000,
})

const quoteDenied = computed(() => approval.data.value?.current_user === 'denied')
const quoteText = computed(() => quoteHint(approval.data.value, props.status.account.acct))

function quote() {
  if (!requireSignIn()) {
    return
  }
  composer.openQuote(props.status)
}

const rail = computed(() => props.variant === 'rail')
const size = computed(() =>
  rail.value
    ? { heart: 27, comment: 25, share: 27, bookmark: 25 }
    : { heart: 24, comment: 22, share: 24, bookmark: 22 },
)
const likes = computed(() => (props.counts ? Math.max(0, props.status.favourites_count ?? 0) : 0))
const comments = computed(() => Math.max(0, props.status.reply_count ?? 0))
const shares = computed(() => (props.counts ? Math.max(0, props.status.reblogs_count ?? 0) : 0))
const quotes = computed(() => (props.counts ? Math.max(0, props.status.quotes_count ?? 0) : 0))
const shareTotal = computed(() => shares.value + quotes.value)
const shareable = computed(() => (props.status.visibility ?? 'public') === 'public' && !isProtected(props.status))
const showComments = computed(() => props.counts && (comments.value > 0 || !rail.value))
const commentsOff = computed(() => !!props.status.comments_disabled)
const likeLocked = computed(() => props.status.circle?.can_interact === false)
const commentInert = computed(() => commentsOff.value && props.detail)
const commentLabel = computed(() => {
  const count = showComments.value ? `, ${pluralize(comments.value, 'comment', 'comments')}` : ''
  return commentsOff.value ? `Comments are turned off${count}` : `Comment${count}`
})

function comment() {
  if (!commentInert.value) {
    emit('comment')
  }
}

const pill = 'flex h-[34px] items-center rounded-full group-has-[:focus-visible]:bg-hover group-hover:bg-hover'
const part = 'flex h-touch shrink-0 items-center focus-visible:outline-none'
const focus = 'group-focus-visible/part:ring-2 group-focus-visible/part:ring-accent'
const half = `flex h-[34px] items-center group-hover/part:bg-hover-strong group-focus-visible/part:bg-hover-strong ${focus}`
const solo = `flex h-[34px] items-center rounded-full group-hover/part:bg-hover group-focus-visible/part:bg-hover ${focus}`
const still = `flex h-[34px] items-center rounded-full ${focus}`
</script>

<template>
  <div class="flex items-center" :class="rail ? '-mx-[9px] h-12 gap-0.5' : '-mr-2.5 max-w-full flex-wrap'">
    <span class="group flex h-touch items-center">
      <span :class="pill">
        <button
          type="button"
          :aria-label="likeLocked ? 'Only people in the circle can like this' : status.favourited ? 'Unlike' : 'Like'"
          :aria-pressed="status.favourited"
          :aria-disabled="likeLocked || undefined"
          :title="likeLocked ? 'Only people in the circle can like this' : undefined"
          class="group/part"
          :class="[part, status.favourited ? 'text-like' : '', likeLocked ? 'cursor-default text-off' : '']"
          @click="!likeLocked && like.mutate(status)"
        >
          <span :class="likes > 0 || (!rail && counts) ? [half, 'rounded-l-full pr-1 pl-2'] : [solo, 'px-2']">
            <AppIcon :name="status.favourited ? 'heart' : 'heart-outline'" :size="size.heart" />
          </span>
        </button>
        <button
          v-if="likes > 0"
          type="button"
          :aria-label="`See who liked this, ${pluralize(likes, 'like', 'likes')}`"
          class="group/part"
          :class="part"
          @click="reactions.open(status, 'likes')"
        >
          <span :class="half" class="min-w-7 rounded-r-full pr-2.5 pl-1 text-label">{{ formatCount(likes) }}</span>
        </button>
        <span v-else-if="!rail && counts" aria-hidden="true" class="pr-2.5 pl-1 text-label text-mute">0</span>
      </span>
    </span>

    <button
      type="button"
      :aria-label="commentLabel"
      :aria-disabled="commentInert || undefined"
      :title="commentsOff ? 'Comments are turned off' : undefined"
      class="group/part"
      :class="[part, commentsOff ? 'text-off' : '', commentInert ? 'cursor-default' : '']"
      :data-comments-off="commentsOff ? '' : undefined"
      @click="comment"
    >
      <span :class="[commentInert ? still : solo, showComments ? 'gap-1.5 pr-2.5 pl-2 text-label' : 'px-2']">
        <AppIcon name="chatbubble-outline" :size="size.comment" />
        <template v-if="showComments">{{ formatCount(comments) }}</template>
      </span>
    </button>

    <span v-if="shareable" class="group flex h-touch items-center">
      <span :class="pill">
        <DropdownMenu
          label="Share options"
          align="start"
          :width="280"
          :title="`Post by ${status.account.acct}`"
          @open="shareOpen = true"
          @close="shareOpen = false"
        >
          <template #trigger="{ toggle, expanded }">
            <button
              type="button"
              :aria-label="status.reblogged ? 'Shared, share options' : 'Share'"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              data-share-menu
              class="group/part"
              :class="[part, status.reblogged ? 'text-accent' : '']"
              @click="toggle"
            >
              <span :class="shareTotal > 0 ? [half, 'rounded-l-full pr-1 pl-2'] : [solo, 'px-2']">
                <AppIcon name="sync" :size="size.share" />
              </span>
            </button>
          </template>
          <DropdownItem
            icon="sync"
            :sub="status.reblogged ? 'Take it off your followers’ feeds' : 'Show it to your followers'"
            @select="toggleShare(status)"
          >
            {{ status.reblogged ? 'Undo share' : 'Share' }}
          </DropdownItem>
          <DropdownItem icon="quote" :disabled="quoteDenied" :sub="quoteText" @select="quote">Quote</DropdownItem>
        </DropdownMenu>
        <button
          v-if="shareTotal > 0"
          type="button"
          :aria-label="
            quotes > 0
              ? `See who shared or quoted this, ${pluralize(shares, 'share', 'shares')}, ${pluralize(quotes, 'quote', 'quotes')}`
              : `See who shared this, ${pluralize(shares, 'share', 'shares')}`
          "
          class="group/part"
          :class="part"
          @click="reactions.open(status, 'shares')"
        >
          <span :class="half" class="min-w-7 rounded-r-full pr-2.5 pl-1 text-label">{{ formatCount(shareTotal) }}</span>
        </button>
      </span>
    </span>

    <span v-if="rail" class="flex-1" />
    <IconButton
      v-if="!status.circle"
      :icon="status.bookmarked ? 'bookmark' : 'bookmark-outline'"
      :label="status.bookmarked ? 'Remove bookmark' : 'Bookmark'"
      :pressed="!!status.bookmarked"
      :size="size.bookmark"
      @click="save.mutate(status)"
    />
    <PostMenu v-if="!rail" :status="status" />
  </div>
</template>
