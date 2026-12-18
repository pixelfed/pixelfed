<script setup lang="ts">
import { computed } from 'vue'
import AccountHover from '@/components/AccountHover.vue'
import ActionBar from '@/components/ActionBar.vue'
import CameraInline from '@/components/camera/CameraInline.vue'
import ContentWarning from '@/components/ContentWarning.vue'
import EditedLabel from '@/components/EditedLabel.vue'
import LikesLine from '@/components/LikesLine.vue'
import PostLink from '@/components/PostLink.vue'
import PostMedia from '@/components/PostMedia.vue'
import PostMenu from '@/components/PostMenu.vue'
import QuoteCard from '@/components/QuoteCard.vue'
import RemoteVideoPlayer from '@/components/RemoteVideoPlayer.vue'
import RichText from '@/components/RichText.vue'
import SharedBy from '@/components/SharedBy.vue'
import StoryAvatar from '@/components/StoryAvatar.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import VisibilityLabel from '@/components/VisibilityLabel.vue'
import { useInlineCamera } from '@/composables/useCameraView'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { usePostModal } from '@/composables/usePostModal'
import { useStatusTranslation } from '@/composables/useTranslation'
import type { Status } from '@/types/pixelfed'
import { pluralize, timeAgo } from '@/utils/format'
import { channelLabel } from '@/utils/remoteVideo'
import { placeRoute } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    status: Status
    siblings?: Status[]
    compact?: boolean
    filterBlur?: string | null
  }>(),
  {
    siblings: () => [],
    compact: false,
    filterBlur: null,
  },
)

const { open } = usePostModal()
const { settings, corner } = useFeedSettings()

const post = computed(() => props.status.reblog ?? props.status)
const profile = computed(() => ({ name: 'profile', params: { username: post.value.account.acct } }))
const place = computed(() =>
  post.value.place ? [post.value.place.name, post.value.place.country].filter(Boolean).join(', ') : '',
)
const placeLink = computed(() => placeRoute(post.value.place))
const replies = computed(() => post.value.reply_count ?? 0)
const video = computed(() => post.value.video ?? null)
const channel = computed(() => channelLabel(video.value))
const channelLink = computed(() =>
  video.value?.channel?.acct ? { name: 'profile', params: { username: video.value.channel.acct } } : null,
)
const textOnly = computed(() => !post.value.media_attachments?.length && !video.value)
const { photo, camera } = useInlineCamera(post)
const tr = useStatusTranslation(() => post.value)
</script>

<template>
  <article class="flex flex-col border-b border-line" :class="compact ? 'pt-2 pb-3' : 'pt-3 pb-5'">
    <SharedBy v-if="status.reblog" :status="status" class="pt-1" />

    <header class="flex items-center gap-2.5" :class="compact ? 'h-11' : 'h-14'">
      <StoryAvatar
        :account-id="post.account.id"
        :avatar="post.account.avatar"
        :name="post.account.username"
        :label="post.account.acct"
        :size="compact ? 24 : 32"
        :to="profile"
      />
      <div class="flex min-w-0 flex-1 flex-col justify-center">
        <AccountHover
          :to="profile"
          :acct="post.account.acct"
          :account="post.account"
          :text="post.account.acct"
          :long-press="false"
          link-class="truncate leading-[18px] font-semibold"
        />
        <span v-if="video && !compact" class="truncate text-caption text-mute" data-remote-video-source>
          <template v-if="channel">
            on
            <RouterLink v-if="channelLink" :to="channelLink" class="hover:text-ink">{{ channel }}</RouterLink>
            <template v-else>{{ channel }}</template>
            <template v-if="video.host">·</template>
          </template>
          {{ video.host }}
        </span>
        <RouterLink
          v-else-if="place && placeLink && !compact"
          :to="placeLink"
          class="truncate text-caption text-mute hover:text-ink"
        >
          {{ place }}
        </RouterLink>
        <span v-else-if="place && !compact" class="truncate text-caption text-mute">{{ place }}</span>
      </div>
      <div class="-mr-3 flex">
        <PostMenu :status="status" />
      </div>
    </header>

    <div v-if="textOnly" class="flex flex-col gap-2 pb-1">
      <ContentWarning :status="post">
        <RichText
          :html="tr.html.value ?? post.content"
          :text="tr.text.value ?? post.content_text"
          :mentions="post.mentions"
          :tags="post.tags"
          :emojis="post.emojis"
          :max-lines="compact ? 3 : 8"
          less-label="less"
          class="text-body-lg"
        />
        <TranslateLine :t="tr" class="mt-1.5" />
        <QuoteCard v-if="post.quote" :quote="post.quote" :variant="compact ? 'compact' : 'big'" class="mt-3" />
      </ContentWarning>
    </div>
    <RemoteVideoPlayer
      v-else-if="video"
      :status="post"
      :rounded="corner('rail')"
      :min-aspect="compact ? 1 : undefined"
      :filter-label="filterBlur"
    />
    <PostMedia
      v-else
      :status="post"
      :rounded="corner('rail')"
      :min-aspect="compact ? 1 : undefined"
      :filter-label="filterBlur"
      @index="photo = $event"
    />

    <ActionBar :status="post" variant="rail" :counts="settings.counts" @comment="open(status, siblings)" />

    <LikesLine v-if="settings.likedBy" :status="post" />

    <p v-if="video" class="mt-1 leading-snug font-semibold text-ink" data-remote-video-title>{{ video.title }}</p>

    <RichText
      v-if="!textOnly && (post.content || post.content_text)"
      :html="tr.html.value ?? post.content"
      :text="tr.text.value ?? post.content_text"
      :mentions="post.mentions"
      :tags="post.tags"
      :emojis="post.emojis"
      :max-lines="compact ? 1 : 2"
      less-label="less"
      class="mt-1"
    >
      <template v-if="!video" #prefix>
        <AccountHover
          :to="profile"
          :acct="post.account.acct"
          :account="post.account"
          :text="post.account.acct"
          :long-press="false"
          link-class="font-semibold"
        />
      </template>
    </RichText>
    <TranslateLine v-if="!textOnly && (post.content || post.content_text)" :t="tr" class="mt-1" />

    <QuoteCard v-if="!textOnly && post.quote" :quote="post.quote" variant="compact" class="mt-2.5" />

    <PostLink v-if="replies > 0 && !compact" :status="status" :siblings="siblings" class="mt-1 text-mute">
      {{ replies === 1 ? 'View 1 comment' : `View all ${pluralize(replies, 'comment', 'comments')}` }}
    </PostLink>

    <CameraInline v-if="camera && !compact" :camera="camera" class="mt-2" />

    <p class="mt-1.5 flex flex-wrap items-center gap-1.5 text-micro text-mute uppercase">
      <PostLink :status="status" :siblings="siblings">
        <time :datetime="post.created_at">{{ timeAgo(post.created_at, 'long') }}</time>
      </PostLink>
      <EditedLabel :status="post" />
      <VisibilityLabel :status="post" />
    </p>
  </article>
</template>
