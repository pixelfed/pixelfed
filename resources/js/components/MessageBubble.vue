<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import GifPlayer from '@/components/GifPlayer.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { DirectMessage } from '@/types/direct'
import { storyContext } from '@/utils/direct'
import { feedAspect, isGif, isVideo } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    message: DirectMessage
    surface?: 'tile' | 'bg'
  }>(),
  {
    surface: 'tile',
  },
)

const story = computed(() => storyContext(props.message))
const storyGone = ref(false)
const storyLive = computed(() => !!story.value && !story.value.expired && !storyGone.value)
const text = computed(() => (story.value?.kind === 'reaction' ? '' : (props.message.text?.trim() ?? '')))
</script>

<template>
  <div
    class="flex max-w-[min(440px,78%)] flex-col gap-1"
    :class="message.is_author ? 'items-end self-end' : 'items-start self-start'"
  >
    <template v-if="story">
      <span class="mt-1.5 text-caption text-mute" data-story-label>{{ story.label }}</span>
      <span class="relative" :class="story.reaction ? 'mb-2' : ''">
        <RouterLink
          v-if="storyLive && story.profileId"
          :to="{ name: 'remoteStories', params: { id: story.profileId } }"
          :aria-label="message.is_author ? 'Open their story' : 'Open your story'"
          class="block"
        >
          <video
            v-if="story.video"
            :src="`${story.mediaUrl}#t=0.1`"
            muted
            playsinline
            preload="metadata"
            class="block h-[185px] w-[104px] rounded-[14px] bg-tile object-cover"
            @error="storyGone = true"
          />
          <img
            v-else
            :src="story.mediaUrl ?? ''"
            alt=""
            class="block h-[185px] w-[104px] rounded-[14px] bg-tile object-cover"
            @error="storyGone = true"
          />
        </RouterLink>
        <span
          v-else-if="storyLive"
          class="block h-[185px] w-[104px] overflow-hidden rounded-[14px] bg-tile"
          aria-hidden="true"
        >
          <video
            v-if="story.video"
            :src="`${story.mediaUrl}#t=0.1`"
            muted
            playsinline
            preload="metadata"
            class="size-full object-cover"
            @error="storyGone = true"
          />
          <img v-else :src="story.mediaUrl ?? ''" alt="" class="size-full object-cover" @error="storyGone = true" />
        </span>
        <span
          v-else
          class="flex h-[185px] w-[104px] flex-col items-center justify-center gap-1.5 rounded-[14px] bg-tile p-2.5 text-center text-mute"
          data-story-gone
        >
          <AppIcon name="eye-off-outline" :size="20" />
          <span class="text-caption leading-tight">Story no longer available</span>
        </span>
        <span
          v-if="story.reaction"
          class="absolute -bottom-2.5 text-[30px] leading-none"
          :class="message.is_author ? '-right-2' : '-left-2'"
          :aria-label="`Reacted ${story.reaction}`"
          role="img"
        >
          {{ story.reaction }}
        </span>
      </span>
    </template>
    <template v-for="item in message.media" :key="item.id">
      <div
        v-if="isGif(item)"
        class="relative w-60 max-w-full overflow-hidden rounded-[20px] bg-tile"
        :style="{ aspectRatio: String(feedAspect(item)) }"
      >
        <GifPlayer :media="item" fit="cover" />
      </div>
      <video
        v-else-if="isVideo(item)"
        :src="item.url"
        :poster="item.preview_url"
        controls
        playsinline
        class="block w-60 max-w-full rounded-[20px] bg-black"
        :style="{ aspectRatio: String(feedAspect(item)) }"
      />
      <a v-else :href="item.url" target="_blank" rel="noopener" aria-label="Open photo">
        <img
          :src="cropSrc(item)"
          :alt="item.description ?? ''"
          class="block w-60 max-w-full rounded-[20px] bg-tile object-cover"
          :style="{ aspectRatio: String(feedAspect(item)), ...cropStyle(item) }"
        />
      </a>
    </template>

    <p
      v-if="text"
      class="rounded-[20px] px-3.5 py-2.5 text-[15px] leading-[1.4] text-pretty wrap-anywhere whitespace-pre-line"
      :class="message.is_author ? 'bg-ink text-bg' : surface === 'bg' ? 'bg-bg' : 'bg-tile'"
    >
      <EmojiText :text="text" :emojis="message.emojis" />
    </p>
  </div>
</template>
