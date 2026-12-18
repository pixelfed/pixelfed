<script setup lang="ts">
import { computed } from 'vue'
import AccountHover from '@/components/AccountHover.vue'
import FollowButton from '@/components/FollowButton.vue'
import PostMenu from '@/components/PostMenu.vue'
import StoryAvatar from '@/components/StoryAvatar.vue'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'
import { channelLabel } from '@/utils/remoteVideo'
import { placeRoute } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    status: Status
    split?: boolean
  }>(),
  {
    split: false,
  },
)

const { user } = useSession()
const video = computed(() => props.status.video ?? null)
const channel = computed(() => channelLabel(video.value))
const channelLink = computed(() =>
  video.value?.channel?.acct ? { name: 'profile', params: { username: video.value.channel.acct } } : null,
)
const profile = computed(() => ({ name: 'profile', params: { username: props.status.account.acct } }))
const place = computed(() =>
  props.status.place ? [props.status.place.name, props.status.place.country].filter(Boolean).join(', ') : '',
)
const placeLink = computed(() => placeRoute(props.status.place))
const isSelf = computed(() => user.value?.id === props.status.account.id)
</script>

<template>
  <header
    class="flex shrink-0 items-center gap-2.5"
    :class="split ? 'h-16 border-b border-line pr-2 pl-4' : 'h-14'"
    data-post-header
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
      <RouterLink v-else-if="place && placeLink" :to="placeLink" class="truncate text-caption text-mute hover:text-ink">
        {{ place }}
      </RouterLink>
      <span v-else-if="place" class="truncate text-caption text-mute">{{ place }}</span>
    </div>
    <FollowButton v-if="!isSelf" :account="status.account" variant="text" class="px-2" />
    <PostMenu :status="status" />
  </header>
</template>
