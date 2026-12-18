<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FollowButton from '@/components/FollowButton.vue'
import ProfileMutuals from '@/components/profile/ProfileMutuals.vue'
import RichText from '@/components/RichText.vue'
import { useSession } from '@/composables/useSession'
import type { ProfileCard } from '@/types/pixelfed'
import { softwareLabel } from '@/utils/admin'
import { formatCount, formatMonthYear } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    card: ProfileCard
    sheet?: boolean
  }>(),
  {
    sheet: false,
  },
)

const { user } = useSession()

const account = computed(() => props.card.account)
const profileRoute = computed(() => ({ name: 'profile', params: { username: account.value.acct } }))
const name = computed(() => account.value.display_name?.trim() || account.value.username)
const pronouns = computed(() => (account.value.pronouns ?? []).join(', '))
const host = computed(() => account.value.acct.split('@')[1] ?? '')
const remote = computed(() => host.value !== '')
const canFollow = computed(() => user.value?.id !== account.value.id && !account.value.moved)

const since = computed(() => {
  const date = formatMonthYear(account.value.created_at)
  if (!date) {
    return ''
  }
  return remote.value ? `First seen here ${date}` : `Joined ${date}`
})

const server = computed(() =>
  remote.value
    ? [props.card.software ? softwareLabel(props.card.software) : null, host.value].filter(Boolean).join(' · ')
    : '',
)

const stats = computed(() => {
  const value = account.value
  const hidden = props.card.stats
  return [
    { key: 'posts', count: value.statuses_count, label: value.statuses_count === 1 ? 'post' : 'posts' },
    hidden?.followers.hidden
      ? null
      : {
          key: 'followers',
          count: value.followers_count,
          label: value.followers_count === 1 ? 'follower' : 'followers',
        },
    hidden?.following.hidden ? null : { key: 'following', count: value.following_count, label: 'following' },
  ].filter((stat) => stat !== null)
})
</script>

<template>
  <div
    class="flex flex-col gap-3 text-left text-ink normal-case"
    :class="sheet ? 'w-full' : 'w-[320px] rounded-[20px] border border-line bg-surface p-4 shadow-dock'"
    data-account-card
  >
    <div v-if="account.moved" class="flex flex-col gap-2.5 rounded-[14px] bg-tile p-3" data-account-card-moved>
      <p class="flex items-center gap-2 text-small">
        <AppIcon name="swap-horizontal-outline" :size="16" class="shrink-0" />
        <span class="min-w-0 wrap-anywhere">
          This account moved to
          <b class="font-semibold">@{{ account.moved.acct }}</b>
        </span>
      </p>
      <RouterLink
        :to="{ name: 'profile', params: { username: account.moved.acct } }"
        class="inline-flex h-[34px] items-center justify-center rounded-full bg-ink text-small font-semibold text-bg"
      >
        Go to new account
      </RouterLink>
    </div>

    <div class="flex flex-col gap-3" :class="account.moved ? 'opacity-50' : ''">
      <div class="flex items-start justify-between gap-3">
        <RouterLink :to="profileRoute" class="shrink-0 rounded-full" :aria-label="`View ${account.acct}`">
          <Avatar :src="account.avatar" :name="account.username" :size="56" />
        </RouterLink>
        <FollowButton v-if="canFollow && !sheet" :account="account" variant="small" />
      </div>

      <div class="flex min-w-0 flex-col gap-0.5">
        <RouterLink :to="profileRoute" class="flex max-w-full min-w-0 items-center gap-1.5 self-start hover:underline">
          <b class="truncate text-[17px] font-semibold tracking-[-0.01em]">
            <EmojiText :text="name" :emojis="account.emojis" />
          </b>
          <AppIcon v-if="account.locked" name="lock-closed-outline" :size="15" class="shrink-0 text-mute" />
          <span v-if="account.locked" class="sr-only">Private account</span>
        </RouterLink>
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-small text-mute">
          <span class="wrap-anywhere">
            @{{ account.acct }}
            <template v-if="pronouns">· {{ pronouns }}</template>
          </span>
          <span
            v-if="card.relationship?.followed_by"
            class="inline-flex h-5 items-center rounded-md bg-tile px-1.5 text-caption font-semibold text-ink-soft"
          >
            Follows you
          </span>
        </p>
      </div>

      <RichText
        v-if="account.note"
        :html="account.note"
        :emojis="account.emojis"
        :hover-cards="false"
        class="line-clamp-3 text-[14px] leading-[1.45]"
      />

      <p class="flex flex-wrap gap-x-3.5 gap-y-1 text-small" data-account-card-stats>
        <span v-for="stat in stats" :key="stat.key" :data-stat="stat.key">
          <b class="font-semibold">{{ formatCount(stat.count) }}</b>
          {{ ' ' }}
          <span class="text-mute">{{ stat.label }}</span>
        </span>
      </p>

      <div v-if="since || server" class="flex flex-col gap-1.5 text-small text-mute">
        <span v-if="since" class="flex items-center gap-1.5" data-account-card-since>
          <AppIcon name="calendar-outline" :size="14" />
          {{ since }}
        </span>
        <span v-if="server" class="flex items-center gap-1.5" data-account-card-server>
          <AppIcon name="globe-outline" :size="14" />
          {{ server }}
        </span>
      </div>

      <ProfileMutuals :account="account" :mutuals="card.mutuals" ring="surface" plain />

      <div v-if="sheet" class="flex gap-2 pt-1">
        <FollowButton v-if="canFollow" :account="account" variant="pill" class="flex-1" />
        <RouterLink
          :to="profileRoute"
          class="inline-flex h-touch flex-1 items-center justify-center rounded-full bg-tile text-[15px] font-semibold"
        >
          View profile
        </RouterLink>
      </div>
    </div>
  </div>
</template>
