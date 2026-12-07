<script setup lang="ts">
import { computed, ref } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import AvatarPair from '@/components/AvatarPair.vue'
import CollectionNotificationActions from '@/components/CollectionNotificationActions.vue'
import FollowButton from '@/components/FollowButton.vue'
import PostLink from '@/components/PostLink.vue'
import StarterKitNotificationActions from '@/components/StarterKitNotificationActions.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import { formatCount, timeAgo } from '@/utils/format'
import { isVideo } from '@/utils/media'
import type { NotificationEntry } from '@/utils/notifications'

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
const first = computed(() => props.entry.accounts[0])
const second = computed(() => props.entry.accounts[1])
const others = computed(() => props.entry.total - Math.min(2, props.entry.accounts.length))
const media = computed(() => props.entry.status?.media_attachments?.[0])
const thumb = computed(() => (media.value ? cropSrc(media.value) || null : null))
const noun = computed(() => {
  if (!media.value) {
    return 'post'
  }
  return isVideo(media.value) ? 'video' : 'photo'
})
const excerpt = computed(() => (props.entry.status?.content_text ?? '').trim())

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
      return 'added you to the starter kit'
    case 'story_share':
      return `shared your ${noun.value} to ${props.entry.total > 1 ? 'their stories' : 'their story'}.`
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

  out.push({ text: ` ${message.value} ` })

  const collection = props.entry.type === 'collection' ? props.entry.collection : undefined

  if (collection) {
    out.push({
      text: collection.title?.trim() || 'Untitled',
      to: { name: 'collection', params: { id: collection.id } },
    })
    out.push({ text: '. ' })
  }

  const kit = props.entry.type === 'starter_kit' ? props.entry.starterKit : undefined

  if (kit) {
    out.push({
      text: kit.name?.trim() || 'Untitled',
      to: { name: 'starterKit', params: { id: kit.id } },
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
    <RouterLink :to="profile(first.acct)" :aria-label="first.acct">
      <AvatarPair :accounts="entry.accounts" :size="variant === 'dock' ? 52 : 44" />
    </RouterLink>

    <p class="line-clamp-3 min-w-0 flex-1 text-pretty wrap-anywhere" :class="variant === 'dock' ? 'text-[15px]' : ''">
      <span v-if="unread" class="sr-only">New:</span>
      <template v-for="(part, index) in parts" :key="index">
        <RouterLink v-if="part.to" :to="part.to" class="font-semibold">
          <bdi v-if="part.isolate">{{ part.text }}</bdi>
          <template v-else>{{ part.text }}</template>
        </RouterLink>
        <template v-else>{{ part.text }}</template>
      </template>
      <span class="whitespace-nowrap text-mute">{{ timeAgo(entry.createdAt, 'short') }}</span>
    </p>

    <FollowButton v-if="entry.type === 'follow'" :account="first" variant="text" class="shrink-0 pl-2" />

    <RouterLink
      v-else-if="entry.type === 'direct'"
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

    <a
      v-else-if="entry.type === 'newsroom' && entry.newsroom"
      :href="entry.newsroom.url"
      class="flex min-h-touch shrink-0 items-center pl-2 text-small font-semibold text-accent"
    >
      Read
    </a>

    <RouterLink
      v-else-if="entry.type === 'story_share' && entry.storyShare?.live"
      :to="{
        name: 'remoteStories',
        params: { id: entry.storyShare.story_profile_id },
        query: { share: entry.storyShare.id },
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
  </div>
</template>
