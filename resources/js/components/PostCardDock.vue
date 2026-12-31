<script setup lang="ts">
import { computed } from 'vue'
import AccountHover from '@/components/AccountHover.vue'
import ActionBar from '@/components/ActionBar.vue'
import CameraInline from '@/components/camera/CameraInline.vue'
import ContentWarning from '@/components/ContentWarning.vue'
import EditedLabel from '@/components/EditedLabel.vue'
import PostLink from '@/components/PostLink.vue'
import PostMedia from '@/components/PostMedia.vue'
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
import { timeAgo } from '@/utils/format'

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
const video = computed(() => post.value.video ?? null)
const textOnly = computed(() => !post.value.media_attachments?.length && !video.value)
const { photo, camera } = useInlineCamera(post)
const tr = useStatusTranslation(() => post.value)
</script>

<template>
  <article class="flex flex-col" :class="compact ? 'gap-2' : 'gap-3'">
    <SharedBy v-if="status.reblog" :status="status" variant="dock" />
    <RemoteVideoPlayer
      v-if="video"
      :status="post"
      :rounded="corner('dock')"
      :min-aspect="compact ? 1 : undefined"
      :filter-label="filterBlur"
    />
    <div v-else-if="!textOnly">
      <PostMedia
        :status="post"
        :rounded="corner('dock')"
        :min-aspect="compact ? 1 : undefined"
        :filter-label="filterBlur"
        @index="photo = $event"
      />
    </div>

    <div class="flex flex-wrap items-center justify-between gap-x-4">
      <div class="flex min-h-touch min-w-0 items-center gap-2.5">
        <StoryAvatar
          :account-id="post.account.id"
          :avatar="post.account.avatar"
          :name="post.account.username"
          :label="post.account.acct"
          :size="compact ? 24 : 32"
          :to="profile"
        />
        <AccountHover
          :to="profile"
          :acct="post.account.acct"
          :account="post.account"
          :text="post.account.acct"
          :long-press="false"
          :link-class="compact ? 'truncate font-semibold' : 'truncate font-display text-title-sm'"
        />
        <PostLink :status="status" :siblings="siblings" class="shrink-0 text-small text-mute">
          <time :datetime="post.created_at">{{ timeAgo(post.created_at, 'short') }}</time>
        </PostLink>
        <EditedLabel :status="post" class="-ml-1 shrink-0 text-small text-mute" />
        <VisibilityLabel :status="post" variant="inline" class="-ml-1 shrink-0 text-small text-mute" />
      </div>
      <ActionBar :status="post" variant="dock" :counts="settings.counts" @comment="open(status, siblings)" />
    </div>

    <div v-if="textOnly" class="flex flex-col gap-2">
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
        <QuoteCard v-if="post.quote" :quote="post.quote" :variant="compact ? 'compact' : 'big'" class="mt-1" />
      </ContentWarning>
    </div>
    <p
      v-if="video"
      class="-mb-1.5 leading-snug font-semibold text-ink"
      :class="compact ? '' : 'text-body-lg'"
      data-remote-video-title
    >
      {{ video.title }}
    </p>
    <template v-if="!textOnly && (post.content || post.content_text)">
      <RichText
        :html="tr.html.value ?? post.content"
        :text="tr.text.value ?? post.content_text"
        :mentions="post.mentions"
        :tags="post.tags"
        :emojis="post.emojis"
        :max-lines="compact ? 1 : 3"
        less-label="less"
        :class="compact ? 'text-ink-soft' : 'text-body-lg text-ink-soft'"
      />
      <TranslateLine :t="tr" class="-mt-1" />
    </template>
    <QuoteCard v-if="!textOnly && post.quote" :quote="post.quote" variant="compact" />
    <CameraInline v-if="camera && !compact" :camera="camera" />
  </article>
</template>
