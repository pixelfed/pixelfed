<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { FollowListKind } from '@/api/follows'
import AppIcon from '@/components/AppIcon.vue'
import FollowListModal from '@/components/FollowListModal.vue'
import { appConfig } from '@/lib/config'
import type { Account, ProfileStatsVisibility } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

interface Stat {
  label: string
  value: number
  list: FollowListKind | null
  mine: boolean
}

const props = withDefaults(
  defineProps<{
    account: Account
    visibility?: ProfileStatsVisibility | null
    mode?: 'inline' | 'columns' | 'divided' | 'stacked'
    small?: boolean
    videos?: boolean
  }>(),
  {
    visibility: null,
    mode: 'inline',
    small: false,
    videos: false,
  },
)

const { t } = useI18n()
const list = ref<FollowListKind | null>(null)

function followStat(kind: FollowListKind, fallback: number, label: (value: number) => string): Stat[] {
  const state = props.visibility?.[kind]
  if (state?.hidden && state.count === null) {
    return []
  }
  const value = state?.hidden && state.count !== null ? state.count : fallback
  return [{ label: label(value), value, list: appConfig.guest ? null : kind, mine: !!state?.hidden }]
}

const stats = computed<Stat[]>(() => [
  {
    label: t(props.videos ? 'webui.profile.stat_videos' : 'webui.profile.stat_posts', props.account.statuses_count),
    value: props.account.statuses_count,
    list: null,
    mine: false,
  },
  ...followStat('followers', props.account.followers_count, (value) => t('webui.profile.stat_followers', value)),
  ...followStat('following', props.account.following_count, () => t('webui.profile.stat_following')),
])
const hasMine = computed(() => stats.value.some((stat) => stat.mine))

function open(kind: FollowListKind | null) {
  if (kind) {
    list.value = kind
  }
}
</script>

<template>
  <div v-if="mode === 'inline'" class="flex flex-col gap-1.5">
    <div class="flex flex-wrap items-center gap-x-7 gap-y-1" :class="small ? 'text-[14px]' : 'text-[15px]'">
      <component
        :is="stat.list ? 'button' : 'span'"
        v-for="stat in stats"
        :key="stat.list ?? stat.label"
        :type="stat.list ? 'button' : undefined"
        :data-stat="stat.list ?? 'posts'"
        class="inline-flex items-center gap-1.5"
        :class="stat.list ? 'group' : ''"
        @click="open(stat.list)"
      >
        <span :class="stat.list ? 'group-hover:underline' : ''">
          <strong class="font-semibold">{{ formatCount(stat.value) }}</strong>
          {{ stat.label }}
        </span>
        <span v-if="stat.mine" class="text-mute" :title="t('webui.profile.stats.only_you')" data-stat-private>
          <AppIcon name="eye-off-outline" :size="15" />
          <span class="sr-only">{{ t('webui.profile.stats.hidden_suffix') }}</span>
        </span>
      </component>
    </div>
    <p v-if="hasMine" class="inline-flex items-center gap-1.5 text-caption text-mute">
      <AppIcon name="eye-off-outline" :size="14" />
      {{ t('webui.profile.stats.hidden_from_others') }}
    </p>
    <FollowListModal v-if="list" :account="account" :initial="list" @close="list = null" />
  </div>

  <div v-else class="flex" :class="mode === 'stacked' ? 'gap-1' : ''">
    <component
      :is="stat.list ? 'button' : 'div'"
      v-for="(stat, index) in stats"
      :key="stat.list ?? stat.label"
      :type="stat.list ? 'button' : undefined"
      :data-stat="stat.list ?? 'posts'"
      class="relative flex flex-col items-center gap-0.5"
      :class="[mode === 'stacked' ? 'min-w-16 px-1' : 'flex-1', stat.list ? 'group' : '']"
      @click="open(stat.list)"
    >
      <span
        v-if="mode === 'divided' && index > 0"
        aria-hidden="true"
        class="absolute inset-y-1.5 left-0 w-px bg-line"
      />
      <strong
        class="leading-[1.1] group-hover:underline"
        :class="
          mode === 'stacked'
            ? 'text-[17px] font-bold'
            : ['font-display font-bold tracking-[-0.03em]', small ? 'text-[19px]' : 'text-[24px]']
        "
      >
        {{ formatCount(stat.value) }}
        <span
          v-if="stat.mine"
          class="ml-0.5 inline-flex align-middle text-mute"
          :title="t('webui.profile.stats.only_you')"
          data-stat-private
        >
          <AppIcon name="eye-off-outline" :size="mode === 'stacked' ? 13 : 14" />
          <span class="sr-only">{{ t('webui.profile.stats.hidden_suffix') }}</span>
        </span>
      </strong>
      <span class="text-mute" :class="mode === 'stacked' ? 'text-caption' : 'text-small'">{{ stat.label }}</span>
    </component>
    <FollowListModal v-if="list" :account="account" :initial="list" @close="list = null" />
  </div>
</template>
