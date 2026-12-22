<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FollowButton from '@/components/FollowButton.vue'
import ProfileMutuals from '@/components/profile/ProfileMutuals.vue'
import RichText from '@/components/RichText.vue'
import { useRelationship } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import type { ProfileCard } from '@/types/pixelfed'
import { formatMonthYear, formatShortCount } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    card: ProfileCard
    sheet?: boolean
    partial?: boolean
  }>(),
  {
    sheet: false,
    partial: false,
  },
)

const { t } = useI18n()
const { user, isAuthenticated } = useSession()

const account = computed(() => props.card.account)
const profileRoute = computed(() => ({ name: 'profile', params: { username: account.value.acct } }))
const name = computed(() => account.value.display_name?.trim() || account.value.username)
const pronouns = computed(() => (account.value.pronouns ?? []).join(', '))
const canFollow = computed(() => user.value?.id !== account.value.id && !account.value.moved)
const checks = computed(() => isAuthenticated.value && canFollow.value)

const relationship = useRelationship(() => account.value.id, checks)
const pending = computed(() => checks.value && relationship.data.value === undefined && !relationship.isError.value)

const since = computed(() => {
  const date = formatMonthYear(account.value.created_at)
  if (!date) {
    return ''
  }
  return account.value.acct.includes('@')
    ? t('webui.profile.card.first_seen', { date })
    : t('webui.profile.card.joined', { date })
})

function shown(hidden: boolean | undefined, count: number): boolean {
  return !hidden && !(props.partial && count === 0)
}

const stats = computed(() => {
  const value = account.value
  const hidden = props.card.stats
  return [
    { key: 'posts', count: value.statuses_count, label: t('webui.profile.stat_posts', value.statuses_count) },
    shown(hidden?.followers.hidden, value.followers_count)
      ? {
          key: 'followers',
          count: value.followers_count,
          label: t('webui.profile.stat_followers', value.followers_count),
        }
      : null,
    shown(hidden?.following.hidden, value.following_count)
      ? { key: 'following', count: value.following_count, label: t('webui.profile.stat_following') }
      : null,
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
        <I18nT keypath="webui.profile.card.moved_to" tag="span" scope="global" class="min-w-0 wrap-anywhere">
          <template #account>
            <b class="font-semibold">@{{ account.moved.acct }}</b>
          </template>
        </I18nT>
      </p>
      <RouterLink
        :to="{ name: 'profile', params: { username: account.moved.acct } }"
        class="inline-flex h-[34px] items-center justify-center rounded-full bg-ink text-small font-semibold text-bg"
      >
        {{ t('webui.profile.card.go_to_new_account') }}
      </RouterLink>
    </div>

    <div class="flex flex-col gap-3" :class="account.moved ? 'opacity-50' : ''">
      <div class="flex items-start justify-between gap-3">
        <RouterLink
          :to="profileRoute"
          class="shrink-0 rounded-full"
          :aria-label="t('webui.profile.card.view_account', { acct: account.acct })"
        >
          <Avatar :src="account.avatar" :name="account.username" :size="56" />
        </RouterLink>
        <template v-if="canFollow && !sheet">
          <span
            v-if="pending"
            class="h-[34px] w-[76px] shrink-0 rounded-full bg-tile"
            aria-busy="true"
            :aria-label="t('webui.profile.card.loading_follow_status')"
            data-follow-pending
          />
          <FollowButton v-else :account="account" variant="small" />
        </template>
      </div>

      <div class="flex min-w-0 flex-col gap-0.5">
        <RouterLink :to="profileRoute" class="flex max-w-full min-w-0 items-center gap-1.5 self-start hover:underline">
          <b class="truncate text-[17px] font-semibold tracking-[-0.01em]">
            <EmojiText :text="name" :emojis="account.emojis" />
          </b>
          <AppIcon v-if="account.locked" name="lock-closed-outline" :size="15" class="shrink-0 text-mute" />
          <span v-if="account.locked" class="sr-only">{{ t('webui.profile.private_account') }}</span>
        </RouterLink>
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-small text-mute">
          <span class="wrap-anywhere">
            @{{ account.acct }}
            <template v-if="pronouns">· {{ pronouns }}</template>
          </span>
          <span
            v-if="relationship.data.value?.followed_by"
            class="inline-flex h-5 items-center rounded-md bg-tile px-1.5 text-caption font-semibold text-ink-soft"
          >
            {{ t('webui.profile.follows_you') }}
          </span>
        </p>
      </div>

      <RichText
        v-if="account.note"
        :html="account.note"
        :emojis="account.emojis"
        :hover-cards="false"
        class="line-clamp-2 text-[14px] leading-[1.45]"
      />

      <p class="flex flex-wrap gap-x-3.5 gap-y-1 text-small" data-account-card-stats>
        <span v-for="stat in stats" :key="stat.key" :data-stat="stat.key">
          <b class="font-semibold">{{ formatShortCount(stat.count) }}</b>
          {{ ' ' }}
          <span class="text-mute">{{ stat.label }}</span>
        </span>
      </p>

      <span v-if="since" class="flex items-center gap-1.5 text-small text-mute" data-account-card-since>
        <AppIcon name="calendar-outline" :size="14" />
        {{ since }}
      </span>

      <ProfileMutuals :account="account" :mutuals="card.mutuals" ring="surface" plain />

      <div v-if="sheet" class="flex gap-2 pt-1">
        <template v-if="canFollow">
          <span
            v-if="pending"
            class="h-touch flex-1 rounded-full bg-tile"
            aria-busy="true"
            :aria-label="t('webui.profile.card.loading_follow_status')"
            data-follow-pending
          />
          <FollowButton v-else :account="account" variant="pill" class="flex-1" />
        </template>
        <RouterLink
          :to="profileRoute"
          class="inline-flex h-touch flex-1 items-center justify-center rounded-full bg-tile text-[15px] font-semibold"
        >
          {{ t('webui.common.view_profile') }}
        </RouterLink>
      </div>
    </div>
  </div>
</template>
