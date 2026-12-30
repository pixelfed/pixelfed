<script setup lang="ts">
import { computed, ref } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import AvatarPair from '@/components/AvatarPair.vue'
import CollectionNotificationActions from '@/components/CollectionNotificationActions.vue'
import EmojiText from '@/components/EmojiText.vue'
import FollowButton from '@/components/FollowButton.vue'
import NotificationCircleCard from '@/components/NotificationCircleCard.vue'
import NotificationHover from '@/components/NotificationHover.vue'
import NotificationPostCard from '@/components/NotificationPostCard.vue'
import PostLink from '@/components/PostLink.vue'
import StarterKitNotificationActions from '@/components/StarterKitNotificationActions.vue'
import { useCircleDialogs } from '@/composables/useCircles'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { CustomEmoji } from '@/types/pixelfed'
import { formatCount, timeAgo } from '@/utils/format'
import { isVideo } from '@/utils/media'
import type { NotificationEntry } from '@/utils/notifications'
import { kitRoute } from '@/utils/starterKits'

const props = withDefaults(
  defineProps<{
    entry: NotificationEntry
    variant?: 'rail' | 'dock'
    unread?: boolean
  }>(),
  {
    variant: 'rail',
    unread: false,
  },
)

const removed = ref(false)
const { openSheet } = useCircleDialogs()
const circle = computed(() =>
  props.entry.type === 'circle_added' || props.entry.type === 'circle_left' ? props.entry.circle : undefined,
)

function openCircle() {
  if (circle.value) {
    openSheet({
      id: circle.value.id,
      name: circle.value.name,
      owner: props.entry.type === 'circle_added' ? first.value : null,
    })
  }
}
const first = computed(() => props.entry.accounts[0])
const second = computed(() => props.entry.accounts[1])
const others = computed(() => props.entry.total - Math.min(2, props.entry.accounts.length))
const subject = computed(() =>
  props.entry.type === 'quote' ? props.entry.status?.quote?.quoted_status : props.entry.status,
)
const media = computed(() => subject.value?.media_attachments?.[0])
const thumb = computed(() => (media.value ? cropSrc(media.value) || null : null))
const noun = computed(() => {
  if (subject.value?.in_reply_to_id && !['comment_request', 'comment_approved'].includes(props.entry.type)) {
    return 'comment'
  }
  if (!media.value) {
    return 'post'
  }
  return isVideo(media.value) ? 'video' : 'photo'
})
const liveShare = computed(() =>
  props.entry.type === 'story_share' && props.entry.storyShare?.live ? props.entry.storyShare : null,
)
const cardLabel = computed(() => {
  const status = props.entry.status
  return status ? `${status.in_reply_to_id ? 'Comment' : 'Post'} by ${status.account.acct}` : ''
})
const excerpt = computed(() => (props.entry.status?.content_text ?? '').trim())
const staff = computed(() => (props.entry.type === 'starter_kit_staff' ? props.entry.starterKitStaff : undefined))
const staffText = computed(() => {
  const value = staff.value
  if (!value) {
    return ''
  }
  const team = `the ${value.server} team`
  if (value.action === 'hidden') {
    return value.current
      ? `was hidden by ${team}. Only you can see it now.`
      : `was hidden by ${team}. It can be seen again now.`
  }
  if (value.action === 'sensitive') {
    return value.current
      ? `was marked sensitive by ${team}.`
      : `was marked sensitive by ${team}. The mark has since been removed.`
  }
  if (value.action === 'picked') {
    return value.current
      ? `was picked by ${team} to show to new people when they sign up.`
      : `was picked by ${team} to show to new people. It is no longer shown.`
  }
  return `was removed by ${team}.`
})

const message = computed(() => {
  switch (props.entry.type) {
    case 'favourite':
      return `liked your ${noun.value}.`
    case 'share':
    case 'reblog':
      return `shared your ${noun.value}.`
    case 'comment':
      return excerpt.value ? `commented: ${excerpt.value}` : 'commented on your post.'
    case 'mention':
      return excerpt.value ? `mentioned you: ${excerpt.value}` : 'mentioned you.'
    case 'follow':
      return 'started following you.'
    case 'follow_request':
      return 'asked to follow you.'
    case 'direct':
      return 'sent you a message.'
    case 'direct_like':
      if (props.entry.directText) {
        return `liked your message: ${props.entry.directText}`
      }
      return props.entry.directMedia ? 'liked your photo.' : 'liked your message.'
    case 'tagged':
      return 'tagged you in a post.'
    case 'story:react':
      return 'reacted to your story.'
    case 'story:comment':
      return 'replied to your story.'
    case 'newsroom':
      return props.entry.newsroom ? `posted an announcement: ${props.entry.newsroom.title}` : 'posted an announcement.'
    case 'collection':
      return `added your ${noun.value} to`
    case 'starter_kit':
      return props.entry.starterKit?.remote ? 'added you to their starter kit' : 'added you to the starter kit'
    case 'story_share':
      return `shared your ${noun.value} to ${props.entry.total > 1 ? 'their stories' : 'their story'}.`
    case 'comment_request':
      return `asked to comment on your ${noun.value}.`
    case 'comment_approved':
      return `let your comment in on their ${noun.value}.`
    case 'circle_added':
      return 'added you to their circle'
    case 'circle_left':
      return 'left your circle'
    case 'quote':
      return props.entry.total === 1 && excerpt.value
        ? `quoted your ${noun.value}: ${excerpt.value}`
        : `quoted your ${noun.value}.`
    default:
      return 'sent you a notification.'
  }
})

function profile(acct: string) {
  return { name: 'profile', params: { username: acct } }
}

interface Part {
  text: string
  to?: RouteLocationRaw
  isolate?: boolean
  emojis?: CustomEmoji[]
}

const parts = computed<Part[]>(() => {
  const out: Part[] = [{ text: first.value.acct, to: profile(first.value.acct) }]

  if (second.value) {
    out.push({ text: others.value > 0 ? ', ' : ' and ' })
    out.push({ text: second.value.acct, to: profile(second.value.acct) })
  }

  if (others.value > 0) {
    out.push({ text: ` and ${formatCount(others.value)} ${others.value === 1 ? 'other' : 'others'}` })
  }

  out.push({ text: ` ${message.value} `, emojis: props.entry.status?.emojis })

  const collection = props.entry.type === 'collection' ? props.entry.collection : undefined

  if (collection) {
    out.push({
      text: collection.title?.trim() || 'Untitled',
      to: { name: 'collection', params: { id: collection.id } },
    })
    out.push({ text: '. ' })
  }

  if (circle.value) {
    out.push({
      text: circle.value.name,
      to: { name: 'home', query: { feed: 'circles', circle: circle.value.id } },
      isolate: true,
    })
    out.push({ text: '. ' })
  }

  const kit = props.entry.type === 'starter_kit' ? props.entry.starterKit : undefined

  if (kit) {
    out.push({
      text: kit.name?.trim() || 'Untitled',
      to: kitRoute(kit) ?? undefined,
      isolate: true,
    })
    out.push({ text: '. ' })
  }

  return out
})
</script>

<template>
  <div
    v-if="!removed"
    class="relative flex items-center gap-3.5 py-1.5"
    :class="variant === 'dock' ? 'min-h-[72px]' : 'min-h-[60px]'"
  >
    <span
      v-if="unread"
      aria-hidden="true"
      data-unread-dot
      class="absolute top-1/2 size-2 -translate-y-1/2 rounded-full bg-accent"
      :class="variant === 'dock' ? '-left-[11px]' : '-left-3.5'"
    />
    <span
      v-if="staff"
      aria-hidden="true"
      class="flex shrink-0 items-center justify-center rounded-full bg-tile text-ink-soft"
      :class="variant === 'dock' ? 'size-[52px]' : 'size-11'"
    >
      <AppIcon
        :name="staff.action === 'picked' ? 'sparkles-outline' : 'shield-checkmark-outline'"
        :size="variant === 'dock' ? 24 : 22"
      />
    </span>
    <RouterLink v-else :to="profile(first.acct)" :aria-label="first.acct">
      <AvatarPair :accounts="entry.accounts" :size="variant === 'dock' ? 52 : 44" />
    </RouterLink>

    <p
      v-if="staff"
      class="line-clamp-3 min-w-0 flex-1 text-pretty wrap-anywhere"
      :class="variant === 'dock' ? 'text-[15px]' : ''"
      data-kit-staff-notification
    >
      <span v-if="unread" class="sr-only">New:</span>
      Your starter kit
      <RouterLink v-if="staff.id" :to="{ name: 'starterKit', params: { id: staff.id } }" class="font-semibold">
        <bdi>{{ staff.name }}</bdi>
      </RouterLink>
      <bdi v-else class="font-semibold">{{ staff.name }}</bdi>
      {{ staffText }}
      <span class="whitespace-nowrap text-mute">{{ timeAgo(entry.createdAt, 'short') }}</span>
    </p>

    <p
      v-else
      class="line-clamp-3 min-w-0 flex-1 text-pretty wrap-anywhere"
      :class="variant === 'dock' ? 'text-[15px]' : ''"
    >
      <span v-if="unread" class="sr-only">New:</span>
      <template v-for="(part, index) in parts" :key="index">
        <RouterLink v-if="part.to" :to="part.to" class="font-semibold">
          <bdi v-if="part.isolate">{{ part.text }}</bdi>
          <template v-else>{{ part.text }}</template>
        </RouterLink>
        <EmojiText v-else :text="part.text" :emojis="part.emojis" />
      </template>
      <span class="whitespace-nowrap text-mute">{{ timeAgo(entry.createdAt, 'short') }}</span>
    </p>

    <FollowButton v-if="entry.type === 'follow'" :account="first" variant="text" class="shrink-0 pl-2" />

    <RouterLink
      v-else-if="(entry.type === 'direct' || entry.type === 'direct_like') && entry.conversationId"
      :to="{ name: 'messages', params: { id: entry.conversationId } }"
      class="flex min-h-touch shrink-0 items-center pl-2 text-small font-semibold text-accent"
    >
      Open
    </RouterLink>

    <CollectionNotificationActions
      v-else-if="entry.type === 'collection' && entry.collection && entry.status"
      :collection="entry.collection"
      :status-id="entry.status.id"
      :variant="variant"
      @removed="removed = true"
    />

    <StarterKitNotificationActions
      v-else-if="entry.type === 'starter_kit' && entry.starterKit"
      :kit="entry.starterKit"
      :curator="first.acct"
      :variant="variant"
      @removed="removed = true"
    />

    <NotificationHover v-else-if="circle" :label="circle.name">
      <button
        type="button"
        class="flex min-h-touch shrink-0 items-center pl-2 text-small font-semibold text-accent"
        :aria-label="`About ${circle.name}`"
        data-circle-notification
        @click="openCircle"
      >
        View
      </button>
      <template #card>
        <NotificationCircleCard
          :id="circle.id"
          :name="circle.name"
          :owner="entry.type === 'circle_added' ? first : null"
        />
      </template>
    </NotificationHover>

    <a
      v-else-if="entry.type === 'newsroom' && entry.newsroom"
      :href="entry.newsroom.url"
      class="flex min-h-touch shrink-0 items-center pl-2 text-small font-semibold text-accent"
    >
      Read
    </a>

    <NotificationHover v-else-if="liveShare || entry.status" :label="cardLabel">
      <RouterLink
        v-if="liveShare"
        :to="{
          name: 'remoteStories',
          params: { id: liveShare.story_profile_id },
          query: { share: liveShare.id },
        }"
        class="shrink-0 rounded-[10px] p-[2px] [background:linear-gradient(45deg,#e3a27c,#b07b62,#7a6a8f)]"
        aria-label="Open the story"
        data-story-share
      >
        <img
          v-if="thumb"
          :src="thumb"
          alt=""
          loading="lazy"
          class="block border-2 border-bg bg-tile object-cover"
          :class="variant === 'dock' ? 'size-[52px] rounded-[8px]' : 'size-10 rounded-[7px]'"
          :style="media ? cropStyle(media) : undefined"
        />
        <span v-else class="block rounded-[7px] bg-bg px-2.5 py-2 text-small font-semibold text-accent">View</span>
      </RouterLink>

      <PostLink
        v-else-if="entry.status"
        :status="entry.status"
        thread
        class="shrink-0"
        :class="thumb ? '' : 'flex min-h-touch items-center pl-2 text-small font-semibold text-accent'"
        :aria-label="thumb ? 'Open post' : undefined"
      >
        <img
          v-if="thumb"
          :src="thumb"
          alt=""
          loading="lazy"
          class="block bg-tile object-cover"
          :class="variant === 'dock' ? 'size-14 rounded-sm' : 'size-11 rounded-md'"
          :style="cropStyle(media)"
        />
        <template v-else>View</template>
      </PostLink>
      <template #card>
        <NotificationPostCard v-if="entry.status" :status="entry.status" />
      </template>
    </NotificationHover>
  </div>
</template>
