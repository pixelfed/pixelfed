<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import GifLoop from '@/components/GifLoop.vue'
import PostLink from '@/components/PostLink.vue'
import VisibilityLabel from '@/components/VisibilityLabel.vue'
import { cornerClass, useFeedSettings, type FeedCorners } from '@/composables/useFeedSettings'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { formatCount, formatDate } from '@/utils/format'
import { feedAspect, isGif, isVideo, postIcon } from '@/utils/media'
import { posterMedia, videoAspect } from '@/utils/remoteVideo'
import { contentWarning, plainText } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    statuses: Status[]
    pinned?: string[]
    corners?: FeedCorners
    showText?: boolean
  }>(),
  {
    pinned: () => [],
    corners: 'light',
    showText: false,
  },
)

const { settings } = useFeedSettings()
const hovered = ref<string | null>(null)

const rows = computed(() =>
  props.statuses.flatMap((item) => {
    const status = item.reblog ?? item
    const video = status.media_attachments?.length ? null : (status.video ?? null)
    const media = status.media_attachments?.[0] ?? (video ? posterMedia(status, video) : null)
    const text = plainText(status)
    if (!media && (!props.showText || !text)) {
      return []
    }
    const aspect = video ? videoAspect(video) : media ? feedAspect(media) : 1
    return [
      {
        key: item.id,
        item,
        media,
        aspect,
        text,
        emojis: status.emojis,
        warning: contentWarning(status),
        hidden: !!status.sensitive && (settings.value.blurSensitive || !!status.spoiler_text?.trim()),
        cover: media && status.sensitive ? blurhashUrl(media.blurhash, aspect) : null,
        album: (status.media_attachments?.length ?? 0) > 1,
        video: !!video || (!!media && isVideo(media) && !isGif(media)),
        gif: media && isGif(media) ? media.url : null,
        pinned: props.pinned.includes(item.id),
        date: formatDate(status.created_at),
        likes: status.favourites_count ?? 0,
      },
    ]
  }),
)
</script>

<template>
  <div data-profile-rows class="mx-auto flex w-full max-w-[600px] flex-col gap-10 pt-4">
    <article v-for="row in rows" :key="row.key" class="flex flex-col gap-2.5">
      <p v-if="row.pinned" data-pinned-label class="flex items-center gap-1.5 text-caption font-semibold text-mute">
        <AppIcon name="pin" :size="13" />
        Pinned
      </p>
      <PostLink
        v-if="row.media"
        :status="row.item"
        :siblings="statuses"
        :data-hero="`post:${(row.item.reblog ?? row.item).id}`"
        class="relative block overflow-hidden bg-tile"
        :class="cornerClass('rail', corners)"
        :style="{ aspectRatio: String(row.aspect) }"
        @pointerenter="hovered = $event.pointerType === 'mouse' ? row.key : null"
        @pointerleave="hovered = null"
      >
        <template v-if="!row.hidden">
          <img
            :src="cropSrc(row.media)"
            :alt="row.media.description ?? ''"
            loading="lazy"
            class="absolute inset-0 size-full object-cover"
            :style="cropStyle(row.media)"
          />
          <GifLoop
            v-if="row.gif"
            :src="row.gif"
            :hovered="hovered === row.key"
            :chip="!row.album"
            chip-class="top-3 right-3"
          />
        </template>
        <template v-else>
          <img v-if="row.cover" :src="row.cover" alt="" class="absolute inset-0 size-full object-cover" />
          <span
            class="absolute inset-0 flex flex-col items-center justify-center gap-2 px-6 text-center"
            :class="row.cover ? 'bg-black/25 text-white' : 'text-mute'"
          >
            <AppIcon name="eye-off-outline" :size="26" />
            <span class="text-small font-semibold">
              <EmojiText v-if="row.warning" :text="row.warning" :emojis="row.emojis" />
              <template v-else>Sensitive content</template>
            </span>
          </span>
        </template>
        <span v-if="row.album || row.video" class="absolute top-3 right-3 text-white drop-shadow">
          <AppIcon :name="postIcon((row.item.reblog ?? row.item).media_attachments, row.video)" :size="20" />
        </span>
      </PostLink>
      <PostLink
        v-else
        :status="row.item"
        :siblings="statuses"
        class="block rounded-2xl bg-tile px-5 py-4 text-body-lg text-pretty"
      >
        <span class="line-clamp-6 whitespace-pre-line">
          <EmojiText :text="row.warning || row.text" :emojis="row.emojis" />
        </span>
      </PostLink>
      <p v-if="row.media && row.text && !row.hidden" class="line-clamp-3 text-pretty whitespace-pre-line">
        <EmojiText :text="row.text" :emojis="row.emojis" />
      </p>
      <p class="flex gap-2 text-caption tracking-[0.02em] text-mute uppercase">
        <span>{{ row.date }}</span>
        <span aria-hidden="true">·</span>
        <span>{{ formatCount(row.likes) }} {{ row.likes === 1 ? 'like' : 'likes' }}</span>
        <VisibilityLabel :status="row.item.reblog ?? row.item" />
      </p>
    </article>
  </div>
</template>
