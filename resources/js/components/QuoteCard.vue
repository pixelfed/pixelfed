<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import PostLink from '@/components/PostLink.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Quote, Status } from '@/types/pixelfed'
import { timeAgo } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'
import { isGif, isMixed, isVideo } from '@/utils/media'
import { plainText } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    quote: Quote
    variant?: 'big' | 'compact'
    link?: boolean
  }>(),
  {
    variant: 'big',
    link: true,
  },
)

const revealed = ref(false)
const unmuted = ref(false)

const post = computed<Status | null>(() => props.quote.quoted_status ?? null)
const target = computed<Status | null>(() => (post.value ? { ...post.value, quote: undefined } : null))
const media = computed(() => post.value?.media_attachments?.[0] ?? null)
const count = computed(() => post.value?.media_attachments?.length ?? 0)
const text = computed(() => (post.value ? plainText(post.value) : ''))
const warning = computed(() => {
  if (!post.value) {
    return null
  }
  const spoiler = post.value.spoiler_text?.trim()
  return spoiler || (post.value.sensitive ? 'Sensitive content' : null)
})
const hidden = computed(() => !!warning.value && !revealed.value)
const host = computed(() => {
  try {
    return new URL(props.quote.quoted_url ?? '').host
  } catch {
    return ''
  }
})
const state = computed(() => props.quote.state)
const pending = computed(() => state.value === 'pending')
const showCard = computed(
  () =>
    !!post.value && (state.value === 'accepted' || pending.value || (state.value === 'muted_account' && unmuted.value)),
)
const nested = computed(() => post.value?.quote ?? null)
const nestedRoute = computed(() => {
  const value = nested.value
  if (!value?.quoted_status_id) {
    return null
  }
  return { name: 'post', params: { username: value.quoted_account?.acct ?? '_', id: value.quoted_status_id } }
})
const chip = computed<{ icon: IconName | null; label: string } | null>(() => {
  const item = media.value
  if (!item) {
    return null
  }
  if (isGif(item)) {
    return { icon: null, label: 'GIF' }
  }
  if (isMixed(post.value?.media_attachments)) {
    return { icon: 'albums-play', label: `1/${count.value}` }
  }
  if (isVideo(item)) {
    return { icon: 'play', label: 'Video' }
  }
  return count.value > 1 ? { icon: 'albums-outline', label: `1/${count.value}` } : null
})
const waiting = computed(() => (host.value ? `Waiting for ${host.value} to approve` : 'Waiting for approval'))
const line = computed<{ icon: IconName; text: string; action?: boolean } | null>(() => {
  switch (state.value) {
    case 'deleted':
      return { icon: 'trash-outline', text: 'This post was deleted' }
    case 'revoked':
      return { icon: 'ban-outline', text: 'The author removed this quote' }
    case 'rejected':
      return { icon: 'ban-outline', text: host.value ? `${host.value} declined this quote` : 'This quote was declined' }
    case 'blocked_account':
      return { icon: 'ban-outline', text: 'Post by someone you blocked' }
    case 'blocked_domain':
      return { icon: 'ban-outline', text: 'Post from a server you blocked' }
    case 'unauthorized':
      return { icon: 'lock-closed-outline', text: 'This post is not available' }
    case 'muted_account':
      return unmuted.value ? null : { icon: 'volume-mute-outline', text: 'Post by someone you muted', action: true }
    case 'pending':
      return post.value ? null : { icon: 'time-outline', text: waiting.value }
    default:
      return null
  }
})
const big = computed(() => props.variant === 'big')
const label = computed(() => (post.value ? `Quoted post by ${post.value.account.acct}` : 'Quoted post'))
</script>

<template>
  <div
    v-if="state === 'loading'"
    class="flex flex-col overflow-hidden rounded-2xl border border-edge"
    aria-busy="true"
    aria-label="Loading quoted post"
    data-quote-card="loading"
  >
    <span v-if="big" class="aspect-[3/2] w-full bg-tile motion-safe:animate-pulse" />
    <span class="flex flex-col gap-2.5 p-3.5">
      <span class="flex items-center gap-2">
        <span class="size-5 rounded-full bg-tile" />
        <span class="h-3 w-28 rounded-full bg-tile" />
      </span>
      <span class="h-3 w-2/3 rounded-full bg-tile" />
    </span>
  </div>

  <div
    v-else-if="line"
    class="flex min-h-13 items-center gap-2.5 rounded-2xl border border-edge px-3.5 text-mute"
    :data-quote-card="state"
  >
    <AppIcon :name="line.icon" :size="18" />
    <span class="min-w-0 flex-1 text-[14px]">{{ line.text }}</span>
    <button
      v-if="line.action"
      type="button"
      class="min-h-touch px-1 text-small font-semibold text-ink"
      @click="unmuted = true"
    >
      Show
    </button>
  </div>

  <div
    v-else-if="showCard && post && target"
    class="flex flex-col overflow-hidden rounded-2xl border border-edge"
    :class="big ? '' : 'gap-2 p-3'"
    :data-quote-card="pending ? 'pending' : variant"
  >
    <template v-if="big">
      <div
        v-if="pending"
        class="flex h-30 items-center justify-center gap-2.5 bg-tile px-4 text-center text-[14px] text-mute"
        role="status"
      >
        <AppIcon name="time-outline" :size="18" />
        {{ waiting }}
      </div>
      <div v-else-if="hidden && media" class="relative aspect-[3/2] w-full overflow-hidden bg-black/70">
        <img
          :src="cropSrc(media)"
          alt=""
          class="absolute inset-0 size-full scale-110 object-cover opacity-60 blur-xl"
          loading="lazy"
        />
        <span class="absolute inset-0 flex flex-col items-center justify-center gap-2 px-4 text-center text-white">
          <span class="flex items-center gap-1.5 text-[14px] font-semibold">
            <AppIcon name="eye-off-outline" :size="18" />
            Content warning:
            <EmojiText :text="warning" :emojis="post?.emojis" />
          </span>
          <button
            type="button"
            class="h-8 rounded-full bg-white/90 px-3.5 text-small font-semibold text-black"
            @click="revealed = true"
          >
            Show
          </button>
        </span>
      </div>
      <component
        :is="link ? PostLink : 'div'"
        v-if="!pending && !(hidden && media) && media"
        v-bind="link ? { status: target, 'aria-label': label } : {}"
        class="relative block aspect-[3/2] w-full overflow-hidden bg-tile"
      >
        <img
          :src="cropSrc(media)"
          :alt="media.description ?? ''"
          class="absolute inset-0 size-full object-cover"
          :style="cropStyle(media)"
          loading="lazy"
        />
        <span
          v-if="chip"
          class="absolute top-2.5 right-2.5 flex h-6 items-center gap-1 rounded-full bg-black/60 px-2 text-[12px] font-semibold text-white"
        >
          <AppIcon v-if="chip.icon" :name="chip.icon" :size="12" />
          {{ chip.label }}
        </span>
      </component>
    </template>

    <component
      :is="link ? PostLink : 'div'"
      v-bind="link ? { status: target, 'aria-label': label } : {}"
      class="flex min-w-0 flex-col"
      :class="big ? 'gap-2 px-3.5 pt-3 pb-3.5' : 'gap-2'"
    >
      <span class="flex min-w-0 items-center gap-2 text-[14px]">
        <Avatar :src="post.account.avatar" :name="post.account.username" :size="20" />
        <span class="truncate font-semibold">{{ post.account.acct }}</span>
        <time class="shrink-0 text-mute" :datetime="post.created_at">{{ timeAgo(post.created_at, 'short') }}</time>
      </span>
      <span v-if="!big && pending" class="flex items-center gap-2 text-[14px] text-mute" role="status">
        <AppIcon name="time-outline" :size="16" />
        {{ waiting }}
      </span>
      <span v-else-if="hidden" class="flex items-center gap-2 text-[14px] text-mute">
        <AppIcon name="eye-off-outline" :size="16" />
        Content warning:
        <EmojiText :text="warning" :emojis="post?.emojis" />
      </span>
      <span v-else-if="!big" class="flex min-w-0 items-center gap-3">
        <img
          v-if="media"
          :src="cropSrc(media)"
          :alt="media.description ?? ''"
          class="size-14 shrink-0 rounded-lg object-cover"
          :style="cropStyle(media)"
          loading="lazy"
        />
        <span v-if="text" class="line-clamp-2 min-w-0 text-[14px] leading-[1.45]">
          <EmojiText :text="text" :emojis="post?.emojis" />
        </span>
      </span>
      <span
        v-else-if="!pending && text"
        class="text-[15px] leading-[1.45]"
        :class="media ? 'line-clamp-2' : 'line-clamp-6'"
      >
        <EmojiText :text="text" :emojis="post?.emojis" />
      </span>
    </component>

    <button
      v-if="hidden && !(big && media)"
      type="button"
      class="self-start text-small font-semibold text-ink"
      :class="big ? 'mx-3.5 -mt-1 mb-3.5' : ''"
      @click="revealed = true"
    >
      Show
    </button>

    <RouterLink
      v-if="nested && nestedRoute && !pending"
      :to="nestedRoute"
      class="flex h-8 items-center gap-1.5 rounded-lg bg-tile px-2.5 text-small text-mute hover:text-ink"
      :class="big ? 'mx-3.5 -mt-1 mb-3.5' : ''"
      data-quote-nested
    >
      <AppIcon name="quote" :size="14" />
      <span class="min-w-0 flex-1 truncate">
        Quotes a post by
        <span class="font-semibold text-ink">{{ nested.quoted_account?.acct ?? 'someone' }}</span>
      </span>
      <AppIcon name="chevron-forward" :size="14" />
    </RouterLink>
    <span
      v-else-if="nested && !pending"
      class="flex h-8 items-center gap-1.5 rounded-lg bg-tile px-2.5 text-small text-mute"
      :class="big ? 'mx-3.5 -mt-1 mb-3.5' : ''"
    >
      <AppIcon name="quote" :size="14" />
      Quotes another post
    </span>
  </div>
</template>
