<script setup lang="ts">
import { computed, ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import ContentWarning from '@/components/ContentWarning.vue'
import EmojiText from '@/components/EmojiText.vue'
import NotificationCardMedia from '@/components/NotificationCardMedia.vue'
import PostLink from '@/components/PostLink.vue'
import QuoteCard from '@/components/QuoteCard.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useStatus } from '@/composables/useStatus'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { timeAgo } from '@/utils/format'
import { contentWarning, plainText } from '@/utils/statuses'

const props = defineProps<{
  status: Status
}>()

const { settings } = useFeedSettings()
const shown = ref(false)

const post = computed(() => props.status.reblog ?? props.status)
const parentId = computed(() => post.value.in_reply_to_id ?? '')
const reply = computed(() => !!parentId.value)
const profile = computed(() => ({ name: 'profile', params: { username: post.value.account.acct } }))
const text = computed(() => plainText(post.value).trim())
const spoiler = computed(() => !!post.value.spoiler_text?.trim())
const visual = computed(() => !!post.value.media_attachments?.length || !!post.value.video?.thumbnail)
const hidden = computed(
  () => visual.value && !shown.value && !!post.value.sensitive && (settings.value.blurSensitive || spoiler.value),
)

const parentQuery = useStatus(parentId, reply)
const parent = computed(() => parentQuery.data.value?.reblog ?? parentQuery.data.value ?? null)
const parentMedia = computed(() => parent.value?.media_attachments?.[0])
const parentThumb = computed(() => cropSrc(parentMedia.value) || parent.value?.video?.thumbnail?.url || '')
const parentText = computed(() => {
  if (!parent.value) {
    return ''
  }
  const warning = contentWarning(parent.value)
  return warning ? `Content warning: ${warning}` : plainText(parent.value).trim().split('\n')[0]
})
</script>

<template>
  <div
    class="flex w-[320px] flex-col overflow-hidden rounded-[20px] border border-line bg-surface text-left text-body text-ink shadow-dock"
    data-notification-card="post"
  >
    <NotificationCardMedia v-if="visual && !reply" :status="post" :hidden="hidden" @show="shown = true" />

    <template v-if="reply">
      <PostLink
        v-if="parent"
        :status="parent"
        thread
        class="flex items-center gap-3 px-3.5 pt-3.5"
        data-notification-card-parent
      >
        <span v-if="parentThumb" class="size-14 shrink-0 overflow-hidden rounded-lg bg-tile">
          <img
            :src="parentThumb"
            alt=""
            class="size-full object-cover"
            :class="parent.sensitive && settings.blurSensitive ? 'scale-110 blur-md' : ''"
            :style="cropStyle(parentMedia)"
          />
        </span>
        <span v-else class="flex w-14 shrink-0 justify-center">
          <Avatar :src="parent.account.avatar" :name="parent.account.username" :size="32" />
        </span>
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate font-semibold">{{ parent.account.acct }}</span>
          <span v-if="parentText" class="truncate text-mute">
            <EmojiText :text="parentText" :emojis="parent.emojis" />
          </span>
        </span>
      </PostLink>
      <div
        v-else-if="parentQuery.isPending.value"
        class="flex items-center gap-3 px-3.5 pt-3.5"
        aria-busy="true"
        aria-label="Loading post"
      >
        <span class="size-14 shrink-0 rounded-lg bg-tile" />
        <span class="flex flex-1 flex-col gap-2.5">
          <span class="h-3.5 w-24 rounded-full bg-tile" />
          <span class="h-3 w-40 rounded-full bg-tile" />
        </span>
      </div>
      <p v-else class="px-3.5 pt-3.5 text-small text-mute">The post this replies to is not available.</p>
      <span aria-hidden="true" class="my-1 ml-[41px] block h-4 w-0.5 rounded-full bg-edge" />
    </template>

    <div class="flex gap-3" :class="reply ? 'px-3.5 pb-4' : 'px-4 pt-3.5 pb-4'">
      <RouterLink
        v-if="reply"
        :to="profile"
        tabindex="-1"
        aria-hidden="true"
        class="flex w-14 shrink-0 justify-center self-start"
      >
        <Avatar :src="post.account.avatar" :name="post.account.username" :size="32" />
      </RouterLink>
      <div class="flex min-w-0 flex-1 flex-col" :class="reply ? 'gap-1 pt-1.5' : 'gap-2'">
        <div class="flex min-w-0 items-center gap-2">
          <RouterLink v-if="!reply" :to="profile" tabindex="-1" aria-hidden="true" class="shrink-0">
            <Avatar :src="post.account.avatar" :name="post.account.username" :size="28" />
          </RouterLink>
          <RouterLink :to="profile" class="truncate font-semibold">{{ post.account.acct }}</RouterLink>
          <time class="shrink-0 text-mute" :datetime="post.created_at">{{ timeAgo(post.created_at, 'short') }}</time>
        </div>
        <ContentWarning v-if="text && !(hidden && spoiler)" v-model:shown="shown" :status="post">
          <PostLink :status="post" thread class="line-clamp-5 text-pretty wrap-anywhere whitespace-pre-line">
            <EmojiText :text="text" :emojis="post.emojis" />
          </PostLink>
        </ContentWarning>
        <NotificationCardMedia
          v-if="visual && reply"
          :status="post"
          :hidden="hidden"
          class="mt-1 rounded-xl"
          @show="shown = true"
        />
        <QuoteCard v-if="post.quote" :quote="post.quote" :variant="visual ? 'compact' : 'big'" />
      </div>
    </div>
  </div>
</template>
