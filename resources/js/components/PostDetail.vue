<script setup lang="ts">
import { computed, ref } from 'vue'
import AccountHover from '@/components/AccountHover.vue'
import ActionBar from '@/components/ActionBar.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CameraInline from '@/components/camera/CameraInline.vue'
import CommentComposer from '@/components/CommentComposer.vue'
import CommentList from '@/components/CommentList.vue'
import EditedLabel from '@/components/EditedLabel.vue'
import FollowButton from '@/components/FollowButton.vue'
import LikesLine from '@/components/LikesLine.vue'
import PostMedia from '@/components/PostMedia.vue'
import PostMenu from '@/components/PostMenu.vue'
import QuoteCard from '@/components/QuoteCard.vue'
import RemoteVideoPlayer from '@/components/RemoteVideoPlayer.vue'
import RichText from '@/components/RichText.vue'
import StoryAvatar from '@/components/StoryAvatar.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import VisibilityLabel from '@/components/VisibilityLabel.vue'
import { useArchiveActions } from '@/composables/useArchive'
import { useInlineCamera } from '@/composables/useCameraView'
import { provideCommentThreads } from '@/composables/useCommentThreads'
import { useReplyForm } from '@/composables/useReplyForm'
import { useSession } from '@/composables/useSession'
import { useStatusTranslation } from '@/composables/useTranslation'
import { loginHereUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import type { Status } from '@/types/pixelfed'
import { timeAgo } from '@/utils/format'
import { channelLabel, durationLabel, viewsLabel } from '@/utils/remoteVideo'
import { isArchived, placeRoute } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    status: Status
    variant?: 'split' | 'stack'
  }>(),
  {
    variant: 'split',
  },
)

const { user } = useSession()
const threads = provideCommentThreads()
const video = computed(() => props.status.video ?? null)
const commentsOff = computed(() => !!props.status.comments_disabled || video.value?.comments === 'off')
const channel = computed(() => channelLabel(video.value))
const channelLink = computed(() =>
  video.value?.channel?.acct ? { name: 'profile', params: { username: video.value.channel.acct } } : null,
)
const videoMeta = computed(() => {
  if (!video.value) {
    return null
  }
  return [video.value.live ? 'Live' : durationLabel(video.value.duration), viewsLabel(video.value.views)]
    .filter(Boolean)
    .join(' · ')
})
const reply = useReplyForm(
  () => props.status.id,
  threads,
  commentsOff,
  () => props.status.visibility,
  () => props.status,
)
const focusComposer = reply.focus

const scroller = ref<HTMLElement | null>(null)

const profile = computed(() => ({ name: 'profile', params: { username: props.status.account.acct } }))
const place = computed(() =>
  props.status.place ? [props.status.place.name, props.status.place.country].filter(Boolean).join(', ') : '',
)
const placeLink = computed(() => placeRoute(props.status.place))
const isSelf = computed(() => user.value?.id === props.status.account.id)
const archived = computed(() => isSelf.value && isArchived(props.status))
const { unarchive } = useArchiveActions()
const { photo, camera } = useInlineCamera(() => props.status)
const tr = useStatusTranslation(() => props.status)

defineExpose({ focusComposer })
</script>

<template>
  <div
    class="flex bg-surface"
    :class="
      variant === 'split'
        ? 'size-full flex-row'
        : '-mx-4 flex-col px-4 pt-4 pb-1 sm:mx-0 sm:rounded-2xl sm:px-5 sm:pt-5'
    "
  >
    <div :class="variant === 'split' ? 'relative min-w-0 flex-1' : ''">
      <RemoteVideoPlayer
        v-if="video"
        :status="status"
        :fill="variant === 'split'"
        :rounded="variant === 'split' ? '' : 'rounded-md'"
        data-hero-detail
      />
      <PostMedia
        v-else
        :status="status"
        :fill="variant === 'split'"
        :rounded="variant === 'split' ? '' : 'rounded-md'"
        data-hero-detail
        @index="photo = $event"
      />
    </div>

    <div class="flex min-w-0 flex-col" :class="variant === 'split' ? 'w-[420px] shrink-0 border-l border-line' : ''">
      <header
        class="flex h-16 shrink-0 items-center gap-2.5 border-b border-line"
        :class="variant === 'split' ? 'pr-2 pl-4' : ''"
      >
        <StoryAvatar
          :account-id="status.account.id"
          :avatar="status.account.avatar"
          :name="status.account.username"
          :label="status.account.acct"
          :size="32"
          :to="profile"
        />
        <div class="flex min-w-0 flex-1 flex-col">
          <AccountHover
            :to="profile"
            :acct="status.account.acct"
            :account="status.account"
            :text="status.account.acct"
            :long-press="false"
            link-class="truncate leading-[18px] font-semibold"
          />
          <span v-if="video" class="truncate text-caption text-mute" data-remote-video-source>
            <template v-if="channel">
              on
              <RouterLink v-if="channelLink" :to="channelLink" class="hover:text-ink">{{ channel }}</RouterLink>
              <template v-else>{{ channel }}</template>
              <template v-if="video.host">·</template>
            </template>
            {{ video.host }}
          </span>
          <RouterLink
            v-else-if="place && placeLink"
            :to="placeLink"
            class="truncate text-caption text-mute hover:text-ink"
          >
            {{ place }}
          </RouterLink>
          <span v-else-if="place" class="truncate text-caption text-mute">{{ place }}</span>
        </div>
        <FollowButton v-if="!isSelf" :account="status.account" variant="text" class="px-2" />
        <PostMenu :status="status" />
      </header>

      <div
        v-if="archived"
        class="flex shrink-0 items-center gap-3 rounded-2xl bg-tile py-3 pr-3 pl-3.5"
        :class="variant === 'split' ? 'mx-3 mt-3' : 'mt-3'"
        data-archived-banner
      >
        <AppIcon name="archive-outline" :size="22" class="shrink-0" />
        <span class="flex min-w-0 flex-1 flex-col leading-snug">
          <span class="text-small font-semibold">Archived</span>
          <span class="text-caption text-mute">Only you can see this post.</span>
        </span>
        <button
          type="button"
          class="h-9 shrink-0 rounded-full bg-ink px-3.5 text-small font-semibold text-bg disabled:opacity-60"
          :disabled="unarchive.isPending.value"
          @click="unarchive.mutate(status)"
        >
          Unarchive
        </button>
      </div>

      <div
        ref="scroller"
        class="flex min-h-0 flex-1 flex-col gap-5 py-4"
        :class="variant === 'split' ? 'overflow-x-hidden overflow-y-auto px-4' : ''"
      >
        <div v-if="video" class="flex flex-col gap-1" data-remote-video-heading>
          <h2 class="text-[17px] leading-snug font-semibold text-ink">{{ video.title }}</h2>
          <p class="text-caption text-mute">
            <template v-if="videoMeta">{{ videoMeta }} on&nbsp;</template>
            <a
              :href="video.watch_url"
              target="_blank"
              rel="noopener noreferrer nofollow"
              class="font-semibold text-ink-soft underline-offset-2 hover:underline"
            >
              {{ video.host }}
            </a>
          </p>
        </div>

        <div v-if="status.content || status.content_text || status.quote" class="flex items-start gap-3">
          <RouterLink :to="profile" tabindex="-1" aria-hidden="true" class="shrink-0 rounded-full" data-account-avatar>
            <Avatar :src="status.account.avatar" :name="status.account.username" :size="32" />
          </RouterLink>
          <div class="flex min-w-0 flex-1 flex-col gap-1">
            <RichText
              :html="tr.html.value ?? status.content"
              :text="tr.text.value ?? status.content_text"
              :mentions="status.mentions"
              :tags="status.tags"
              :emojis="status.emojis"
              class="leading-[1.45]"
            >
              <template #prefix>
                <AccountHover
                  :to="profile"
                  :acct="status.account.acct"
                  :account="status.account"
                  :text="status.account.acct"
                  :long-press="false"
                  link-class="font-semibold"
                />
              </template>
            </RichText>
            <TranslateLine :t="tr" size="sm" />
            <QuoteCard v-if="status.quote" :quote="status.quote" variant="compact" class="my-1.5" />
            <time :datetime="status.created_at" class="text-caption text-mute">
              {{ timeAgo(status.created_at, 'short') }}
            </time>
          </div>
        </div>

        <CommentList
          :status="status"
          :can-interact="!!user && !archived"
          :scroll-root="variant === 'split' ? scroller : null"
          @reply="focusComposer"
        />
      </div>

      <div class="flex shrink-0 flex-col border-t border-line pt-1 pb-3" :class="variant === 'split' ? 'px-4' : ''">
        <ActionBar v-if="!archived" :status="status" variant="rail" detail @comment="focusComposer()" />
        <LikesLine :status="status" />
        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-micro text-mute uppercase">
          <time :datetime="status.created_at">{{ timeAgo(status.created_at, 'long') }}</time>
          <EditedLabel :status="status" />
          <VisibilityLabel :status="status" />
        </p>
        <CameraInline v-if="camera" :camera="camera" class="mt-2.5" />
      </div>

      <p
        v-if="archived"
        class="flex h-[60px] shrink-0 items-center border-t border-line text-[15px] text-mute"
        :class="variant === 'split' ? 'px-4' : ''"
        data-archived-comments
      >
        Unarchive this post to add comments.
      </p>

      <p
        v-else-if="commentsOff"
        class="flex h-[60px] shrink-0 items-center border-t border-line text-[15px] text-mute"
        :class="variant === 'split' ? 'px-4' : ''"
      >
        Comments are turned off.
      </p>

      <div v-else-if="user" class="shrink-0 border-t border-line" :class="variant === 'split' ? 'pr-2 pl-4' : ''">
        <p
          v-if="video?.comments === 'approval'"
          class="flex items-center gap-1.5 pt-2.5 text-caption text-mute"
          data-comment-approval-note
        >
          <AppIcon name="hourglass-outline" :size="14" class="shrink-0" />
          The uploader on {{ video.host }} approves comments before they show there.
        </p>
        <CommentComposer :form="reply" />
      </div>

      <p
        v-else
        class="flex h-[60px] shrink-0 items-center border-t border-line text-[15px] text-mute"
        :class="variant === 'split' ? 'px-4' : ''"
      >
        <a :href="loginHereUrl()" class="mr-1 font-semibold text-accent">Log in</a>
        <template v-if="appConfig.intents">
          or
          <button type="button" class="mx-1 font-semibold text-accent" data-remote-reply @click="focusComposer()">
            use your own server
          </button>
        </template>
        to like or comment.
      </p>
    </div>
  </div>
</template>
