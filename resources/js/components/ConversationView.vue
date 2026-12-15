<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CommentComposer from '@/components/CommentComposer.vue'
import CommentList from '@/components/CommentList.vue'
import CommentMedia from '@/components/CommentMedia.vue'
import ContentWarning from '@/components/ContentWarning.vue'
import EditedLabel from '@/components/EditedLabel.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import PostLink from '@/components/PostLink.vue'
import PostMenu from '@/components/PostMenu.vue'
import QuoteCard from '@/components/QuoteCard.vue'
import RichText from '@/components/RichText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import VisibilityLabel from '@/components/VisibilityLabel.vue'
import { provideCommentThreads } from '@/composables/useCommentThreads'
import { useComposeModal } from '@/composables/useCompose'
import { useReactionsModal } from '@/composables/useReactions'
import { useReplyForm } from '@/composables/useReplyForm'
import { useSession } from '@/composables/useSession'
import { useStatus } from '@/composables/useStatus'
import { useFavourite, useShareToggle } from '@/composables/useStatusActions'
import { useToast } from '@/composables/useToast'
import { useStatusTranslation } from '@/composables/useTranslation'
import { loginHereUrl, requireSignIn } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { pluralize, timeAgo } from '@/utils/format'
import { contentWarning } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    status: Status
    scrollRoot?: HTMLElement | null
  }>(),
  {
    scrollRoot: null,
  },
)

const { user } = useSession()
const toast = useToast()
const like = useFavourite()
const toggleShare = useShareToggle()
const composer = useComposeModal()
const reactions = useReactionsModal()
const threads = provideCommentThreads()
const tr = useStatusTranslation(() => props.status)
const commentsOff = computed(() => !!props.status.comments_disabled)
const shareable = computed(() => (props.status.visibility ?? 'public') === 'public')
const quotable = computed(
  () => !props.status.in_reply_to_id && ['public', 'unlisted'].includes(props.status.visibility ?? 'public'),
)

function quote() {
  if (requireSignIn()) {
    composer.openQuote(props.status)
  }
}
const noun = computed(() => (props.status.in_reply_to_id ? 'comment' : 'post'))
const reply = useReplyForm(
  () => props.status.id,
  threads,
  commentsOff,
  () => props.status.visibility,
  () => props.status,
)
const focus = reply.focus

const parentId = computed(() => props.status.in_reply_to_id ?? '')
const parent = useStatus(parentId, () => !!parentId.value)

const original = computed(() => (parent.data.value ? (parent.data.value.reblog ?? parent.data.value) : null))
const originalMedia = computed(() => original.value?.media_attachments?.[0])
const originalThumb = computed(() => cropSrc(originalMedia.value))
const originalText = computed(() => {
  const value = original.value
  if (!value) {
    return ''
  }
  const warning = contentWarning(value)
  if (warning) {
    return `Content warning: ${warning}`
  }
  if (value.content_text) {
    return value.content_text.split('\n')[0]
  }
  return new DOMParser().parseFromString(value.content ?? '', 'text/html').body.textContent?.trim() ?? ''
})

const profile = computed(() => ({ name: 'profile', params: { username: props.status.account.acct } }))
const originalProfile = computed(() =>
  original.value ? { name: 'profile', params: { username: original.value.account.acct } } : null,
)

async function copyLink() {
  try {
    await navigator.clipboard.writeText(props.status.url || window.location.href)
    toast.show({ message: 'Link copied', icon: 'link-outline' })
  } catch {
    toast.show({ message: 'Link not copied. Try again.' })
  }
}
</script>

<template>
  <article class="mx-auto flex w-full max-w-[600px] flex-col">
    <template v-if="status.in_reply_to_id">
      <PostLink
        v-if="original"
        :status="original"
        class="flex items-center gap-3 rounded-2xl border border-line py-2.5 pr-3 pl-2.5 hover:bg-tile"
      >
        <span v-if="originalThumb" class="size-14 shrink-0 overflow-hidden rounded-md bg-tile">
          <img
            :src="originalThumb"
            alt=""
            loading="lazy"
            class="size-full object-cover"
            :class="original.sensitive ? 'scale-110 blur-md' : ''"
            :style="cropStyle(originalMedia)"
          />
        </span>
        <span v-else class="flex size-14 shrink-0 items-center justify-center">
          <Avatar :src="original.account.avatar" :name="original.account.username" :size="40" />
        </span>
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate font-semibold">{{ original.account.acct }}</span>
          <span v-if="originalText" class="truncate text-mute">
            <EmojiText :text="originalText" :emojis="original.emojis" />
          </span>
        </span>
        <span class="text-mute"><AppIcon name="chevron-forward" :size="16" /></span>
      </PostLink>
      <div v-else-if="parent.isPending.value" aria-hidden="true" class="h-[78px] rounded-2xl bg-tile" />
      <p v-else class="rounded-2xl border border-line px-4 py-5 text-small text-mute">
        The post this replies to is not available.
      </p>
      <span aria-hidden="true" class="ml-[30px] block h-6 w-0.5 bg-line" />
    </template>

    <header class="flex items-center gap-3">
      <RouterLink :to="profile" :aria-label="status.account.acct">
        <Avatar :src="status.account.avatar" :name="status.account.username" :size="40" />
      </RouterLink>
      <div class="flex min-w-0 flex-1 flex-col">
        <RouterLink :to="profile" class="truncate leading-[18px] font-semibold">{{ status.account.acct }}</RouterLink>
        <span v-if="original && originalProfile" class="truncate text-caption text-mute">
          Replying to
          <RouterLink :to="originalProfile" class="text-accent hover:underline">
            @{{ original.account.acct }}
          </RouterLink>
        </span>
      </div>
      <div class="-mr-3 flex">
        <PostMenu :status="status" />
      </div>
    </header>

    <div class="mt-3 flex flex-col gap-1.5">
      <ContentWarning :status="status">
        <RichText
          :html="tr.html.value ?? status.content"
          :text="tr.text.value ?? status.content_text"
          :mentions="status.mentions"
          :tags="status.tags"
          :emojis="status.emojis"
          class="text-body-lg"
        />
        <TranslateLine :t="tr" />
        <CommentMedia :status="status" :height="300" />
        <QuoteCard v-if="status.quote" :quote="status.quote" variant="big" class="mt-1.5" />
      </ContentWarning>
    </div>

    <p class="mt-3 flex flex-wrap items-center gap-1.5 text-micro text-mute uppercase">
      <time :datetime="status.created_at">{{ timeAgo(status.created_at, 'long') }}</time>
      <template v-if="status.favourites_count > 0">
        <span aria-hidden="true">·</span>
        <button type="button" class="uppercase hover:text-ink" @click="reactions.open(status, 'likes', noun)">
          {{ pluralize(status.favourites_count, 'like', 'likes') }}
        </button>
      </template>
      <template v-if="status.reblogs_count > 0">
        <span aria-hidden="true">·</span>
        <button type="button" class="uppercase hover:text-ink" @click="reactions.open(status, 'shares', noun)">
          {{ pluralize(status.reblogs_count, 'share', 'shares') }}
        </button>
      </template>
      <EditedLabel :status="status" />
      <VisibilityLabel :status="status" />
    </p>

    <div class="mt-3 border-y border-line">
      <div class="-mx-[9px] flex h-12 items-center gap-0.5">
        <IconButton
          :icon="status.favourited ? 'heart' : 'heart-outline'"
          :label="status.favourited ? 'Unlike' : 'Like'"
          :pressed="status.favourited"
          :tone="status.favourited ? 'like' : 'default'"
          :size="25"
          @click="like.mutate(status)"
        />
        <IconButton
          icon="chatbubble-outline"
          :label="commentsOff ? 'Replies are turned off' : 'Reply'"
          :size="23"
          :tone="commentsOff ? 'off' : 'default'"
          :inert="commentsOff"
          :title="commentsOff ? 'Replies are turned off' : undefined"
          :data-comments-off="commentsOff ? '' : undefined"
          @click="!commentsOff && focus()"
        />
        <IconButton
          v-if="shareable"
          icon="sync"
          :label="status.reblogged ? 'Undo share' : 'Share'"
          :pressed="!!status.reblogged"
          :tone="status.reblogged ? 'accent' : 'default'"
          :size="24"
          data-conversation-share
          @click="toggleShare(status)"
        />
        <IconButton v-if="quotable" icon="quote" label="Quote" :size="22" data-conversation-quote @click="quote" />
        <IconButton icon="link-outline" label="Copy link" :size="24" @click="copyLink" />
      </div>
    </div>

    <p v-if="commentsOff" class="flex h-14 items-center border-b border-line text-[15px] text-mute">
      Replies are turned off.
    </p>

    <div v-else-if="user" class="border-b border-line">
      <CommentComposer :form="reply" :placeholder="`Reply to ${status.account.acct}`" />
    </div>

    <p v-else class="flex h-14 items-center border-b border-line text-[15px] text-mute">
      <a :href="loginHereUrl()" class="mr-1 font-semibold text-accent">Log in</a>
      <template v-if="appConfig.intents">
        or
        <button type="button" class="mx-1 font-semibold text-accent" data-remote-reply @click="focus()">
          use your own server
        </button>
      </template>
      to like or reply.
    </p>

    <CommentList
      :status="status"
      noun="replies"
      :sortable="false"
      :can-interact="!!user"
      :scroll-root="scrollRoot"
      class="mt-5"
      @reply="focus"
    />
  </article>
</template>
