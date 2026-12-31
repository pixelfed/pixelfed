<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import PostLink from '@/components/PostLink.vue'
import PostTextTile from '@/components/PostTextTile.vue'
import { useArchiveActions } from '@/composables/useArchive'
import { cropSrc, focusPosition, hasFocus } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { timeAgo } from '@/utils/format'
import { isVideo, markLoaded, postIcon } from '@/utils/media'
import { contentWarning, plainText } from '@/utils/statuses'

const props = defineProps<{
  statuses: Status[]
}>()

const { unarchive } = useArchiveActions()

const tiles = computed(() =>
  props.statuses.map((status) => {
    const media = status.media_attachments?.[0] ?? null
    const thumb = media ? cropSrc(media) : (status.video?.thumbnail?.url ?? '')
    const hidden = !!status.sensitive || !!status.spoiler_text?.trim()
    return {
      status,
      src: thumb,
      position: media && hasFocus(media) ? focusPosition(media) : undefined,
      alt: media?.description ?? '',
      cover: hidden && media ? blurhashUrl(media.blurhash, 1) : null,
      hidden,
      album: (status.media_attachments?.length ?? 0) > 1,
      video: (!!media && isVideo(media)) || !!status.video,
      text: thumb ? '' : plainText(status),
      archived: status.archived_at ? `Archived ${timeAgo(status.archived_at)}` : 'Archived',
    }
  }),
)
</script>

<template>
  <div class="grid grid-cols-3 gap-1">
    <div
      v-for="tile in tiles"
      :key="tile.status.id"
      class="group relative aspect-square overflow-hidden bg-tile"
      data-archive-tile
    >
      <PostLink :status="tile.status" :siblings="statuses" class="absolute inset-0 block">
        <PostTextTile
          v-if="!tile.src"
          :text="tile.text"
          :warning="contentWarning(tile.status)"
          :account="tile.status.account"
          :emojis="tile.status.emojis"
        />
        <template v-else-if="!tile.hidden">
          <img
            :src="tile.src"
            :alt="tile.alt"
            loading="lazy"
            class="absolute inset-0 size-full object-cover"
            :style="tile.position ? { objectPosition: tile.position } : undefined"
            @load="markLoaded"
          />
        </template>
        <template v-else>
          <img v-if="tile.cover" :src="tile.cover" alt="" class="absolute inset-0 size-full object-cover" />
          <span
            class="absolute inset-0 flex items-center justify-center"
            :class="tile.cover ? 'bg-black/25 text-white' : 'text-mute'"
          >
            <AppIcon name="eye-off-outline" :size="24" />
            <span class="sr-only">Sensitive content</span>
          </span>
        </template>
        <span
          v-if="tile.album || tile.video"
          class="absolute top-2.5 right-2.5 flex items-center text-white drop-shadow"
        >
          <AppIcon :name="postIcon(tile.status.media_attachments, tile.video)" :size="20" />
        </span>
      </PostLink>
      <div
        class="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 motion-reduce:transition-none [@media(hover:none)]:hidden"
      >
        <button
          type="button"
          class="pointer-events-auto flex h-10 items-center gap-1.5 rounded-full bg-white px-4 text-small font-semibold text-black disabled:opacity-60"
          :disabled="unarchive.isPending.value"
          @click="unarchive.mutate(tile.status)"
        >
          <AppIcon name="unarchive-outline" :size="18" />
          Unarchive
        </button>
        <span class="absolute bottom-2.5 left-3 text-caption font-semibold text-white">{{ tile.archived }}</span>
      </div>
    </div>
  </div>
</template>
