<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { useRelationship } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'
import { VISIBILITY, type LimitedVisibility } from '@/utils/visibility'

const props = withDefaults(
  defineProps<{
    status: Status
    kind: LimitedVisibility
    sheet?: boolean
  }>(),
  {
    sheet: false,
  },
)

const { user } = useSession()
const acct = computed(() => props.status.account.acct)
const own = computed(() => !!user.value && user.value.id === props.status.account.id)
const followersOnly = computed(() => props.status.visibility === 'private')
const relationship = useRelationship(
  () => props.status.account.id,
  () => followersOnly.value && !!user.value && !own.value,
)
const meta = computed(() => VISIBILITY[props.kind])
const domain = appConfig.domain

const who = computed(() => {
  if (props.kind === 'local') {
    if (followersOnly.value) {
      return own.value
        ? `Only your followers on ${domain} can see this post.`
        : `Only people on ${domain} who follow ${acct.value} can see this post.`
    }
    return `Only people signed in to ${domain} can see this post.`
  }
  if (props.kind === 'private') {
    return own.value
      ? 'Only you and your followers can see this post.'
      : `Only people who follow ${acct.value} can see this post.`
  }
  return own.value
    ? 'Anyone can see this post on your profile or with the link.'
    : `Anyone can see this post on ${acct.value}'s profile or with the link.`
})

const rows = computed<{ icon: IconName; text: string }[]>(() => {
  if (props.kind === 'local') {
    return [
      { icon: 'server-outline', text: 'Never sent to other servers' },
      { icon: 'chatbubble-outline', text: `Replies, quotes and shares stay on ${domain}` },
    ]
  }
  return [
    { icon: 'eye-off-outline', text: 'Not in public feeds, hashtags or Discover' },
    ...(props.kind === 'unlisted'
      ? [{ icon: 'people-outline' as const, text: 'Followers see it in their home feed' }]
      : []),
  ]
})

const footer = computed(() =>
  followersOnly.value && !own.value && relationship.data.value?.following
    ? `You can see it because you follow ${acct.value}.`
    : '',
)
</script>

<template>
  <div class="flex flex-col gap-2.5 text-ink" data-visibility-card :data-kind="kind">
    <span v-if="sheet" class="-mt-1 mb-1 h-[5px] w-10 self-center rounded-full bg-line" aria-hidden="true" />
    <span class="flex items-center gap-2.5">
      <span class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-tile">
        <AppIcon :name="meta.icon" :size="18" />
      </span>
      <span class="text-[15px] font-semibold">{{ meta.label }}</span>
    </span>
    <span class="text-[14px] leading-[1.45] text-pretty">{{ who }}</span>
    <span v-for="row in rows" :key="row.text" class="flex items-center gap-2.5 text-[13px] text-ink-soft">
      <AppIcon :name="row.icon" :size="16" class="shrink-0" />
      {{ row.text }}
    </span>
    <span v-if="footer" class="border-t border-line pt-2.5 text-caption text-mute">{{ footer }}</span>
  </div>
</template>
